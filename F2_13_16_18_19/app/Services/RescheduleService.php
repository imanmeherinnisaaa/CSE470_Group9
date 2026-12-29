<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\RescheduleProposal;
use App\Models\RescheduleSetting;
use App\Models\TimeSlot;
use App\Models\Tournament;
use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * F19 Reschedule Negotiation. Uses F16 (NotificationService) and F6 (SchedulingService).
 *
 * A match's time is its F6 time slot, so players negotiate over the organizer's slots.
 * F6 decides whether a slot is usable (station free, players available, no overlap).
 * Team matches are negotiated by the team captains.
 */
class RescheduleService
{
    /** Only matches that have two entrants and no result yet can be moved. */
    private const OPEN_STATUSES = ['pending', 'ready'];

    public function __construct(
        private NotificationService $notifications,
        private SchedulingService $scheduling
    ) {
    }

    // ------------------------------------------------------------------ queries

    /** @return Collection<int, User> the (up to two) negotiating users, keyed by user id */
    public function participants(GameMatch $match): Collection
    {
        return Entry::with('user', 'team.captain')
            ->whereIn('id', array_filter([$match->entry1_id, $match->entry2_id]))
            ->get()
            ->map(fn (Entry $e) => $this->notifications->recipientForEntry($e))
            ->filter()
            ->keyBy('id');
    }

    public function isParticipant(GameMatch $match, User $user): bool
    {
        return $this->participants($match)->has($user->id);
    }

    public function settingsFor(GameMatch $match): RescheduleSetting
    {
        return RescheduleSetting::forTournament(Tournament::findOrFail($match->tournament_id));
    }

    public function remainingProposals(GameMatch $match): int
    {
        $used = RescheduleProposal::where('match_id', $match->id)->count();

        return max(0, $this->settingsFor($match)->max_proposals - $used);
    }

    public function activeProposal(GameMatch $match): ?RescheduleProposal
    {
        return RescheduleProposal::where('match_id', $match->id)
            ->pending()
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();
    }

    /** When the match starts, or null if F6 has not scheduled it. */
    public function startOf(GameMatch $match): ?Carbon
    {
        $slot = $match->time_slot_id ? TimeSlot::find($match->time_slot_id) : null;

        return $slot ? $this->slotStart($slot) : null;
    }

    public function slotStart(TimeSlot $slot): Carbon
    {
        return Carbon::parse($slot->slot_date)->setTimeFromTimeString($slot->start_time);
    }

    public function slotEnd(TimeSlot $slot): Carbon
    {
        return Carbon::parse($slot->slot_date)->setTimeFromTimeString($slot->end_time);
    }

    /** Reason the match cannot currently be rescheduled, or null if it can. */
    public function reschedulableProblem(GameMatch $match): ?string
    {
        if (! in_array($match->status, self::OPEN_STATUSES, true) || ! $match->entry1_id || ! $match->entry2_id) {
            return 'This match can no longer be rescheduled.';
        }
        if (! $this->startOf($match)?->isFuture()) {
            return 'Only upcoming scheduled matches can be rescheduled.';
        }

        return null;
    }

    /** @return Collection<int, TimeSlot> slots this match could be moved to right now */
    public function availableSlots(GameMatch $match): Collection
    {
        if ($this->reschedulableProblem($match) !== null) {
            return collect();
        }

        return TimeSlot::with('station')
            ->where('tournament_id', $match->tournament_id)
            ->orderBy('slot_date')
            ->orderBy('start_time')
            ->get()
            ->filter(fn (TimeSlot $slot) => $this->slotProblem($match, $slot) === null)
            ->values();
    }

    // ------------------------------------------------------------------ actions

    public function propose(GameMatch $match, User $proposer, TimeSlot $slot): RescheduleProposal
    {
        return DB::transaction(function () use ($match, $proposer, $slot) {
            $match = GameMatch::whereKey($match->id)->lockForUpdate()->firstOrFail();

            $participants = $this->participants($match);
            if (! $participants->has($proposer->id)) {
                throw new DomainException('Only the players in this match can negotiate its time.');
            }
            $this->assertReschedulable($match);

            // Overdue pending proposals no longer block a new one.
            RescheduleProposal::where('match_id', $match->id)->pending()
                ->where('expires_at', '<=', now())->update(['status' => RescheduleProposal::EXPIRED]);

            if ($this->activeProposal($match)) {
                throw new DomainException('There is already an open proposal for this match. Respond to it first.');
            }
            $this->assertUnderLimit($match);
            $this->assertSlotUsable($match, $slot);

            $opponent = $participants->except($proposer->id)->first();
            if (! $opponent) {
                throw new DomainException('This match does not have two players yet.');
            }

            return $this->createProposal($match, $proposer->id, $opponent->id, $slot, null);
        });
    }

    public function counter(RescheduleProposal $proposal, User $responder, TimeSlot $slot): RescheduleProposal
    {
        return DB::transaction(function () use ($proposal, $responder, $slot) {
            [$proposal, $match] = $this->lockOpenProposal($proposal, $responder);

            $this->assertUnderLimit($match);
            $this->assertSlotUsable($match, $slot);

            $proposal->update(['status' => RescheduleProposal::COUNTERED, 'responded_at' => now()]);

            // Roles flip: the responder now proposes back to the original proposer.
            return $this->createProposal($match, $responder->id, $proposal->proposed_by, $slot, $proposal->id);
        });
    }

    public function accept(RescheduleProposal $proposal, User $responder): RescheduleProposal
    {
        return DB::transaction(function () use ($proposal, $responder) {
            [$proposal, $match] = $this->lockOpenProposal($proposal, $responder);

            if ((int) $match->time_slot_id !== (int) $proposal->original_slot_id) {
                throw new DomainException('The organizer has moved this match since the proposal was made.');
            }
            if ($proposal->proposed_time->lte(now())) {
                throw new DomainException('That time has already passed.');
            }

            // Re-check: the slot may have been taken since the proposal was made.
            $slot = TimeSlot::find($proposal->proposed_slot_id);
            if (! $slot) {
                throw new DomainException('That time slot no longer exists.');
            }
            try {
                $this->scheduling->assignMatch($match, $slot);
            } catch (ValidationException $e) {
                throw new DomainException($e->validator->errors()->first());
            }

            // Check-in opened for the old time no longer applies.
            $match->refresh()->update([
                'check_in_deadline'    => null,
                'entry1_checked_in_at' => null,
                'entry2_checked_in_at' => null,
                'forfeit_reason'       => null,
            ]);

            $proposal->update(['status' => RescheduleProposal::ACCEPTED, 'responded_at' => now()]);

            Log::info('Reschedule accepted', ['proposal' => $proposal->id, 'match' => $match->id]);

            $this->tell($proposal->proposed_by, $match,
                "Your proposed time for match #{$match->id} was accepted: " . $this->fmt($proposal->proposed_time) . '.');

            return $proposal->fresh();
        });
    }

    public function decline(RescheduleProposal $proposal, User $responder): RescheduleProposal
    {
        return DB::transaction(function () use ($proposal, $responder) {
            [$proposal, $match] = $this->lockOpenProposal($proposal, $responder);

            $proposal->update(['status' => RescheduleProposal::DECLINED, 'responded_at' => now()]);

            $this->tell($proposal->proposed_by, $match,
                "Your proposed time for match #{$match->id} was declined. The original time stands: " . $this->fmt($this->startOf($match)) . '.');

            return $proposal->fresh();
        });
    }

    /**
     * Scheduler fallback: unanswered proposals expire and the original time stands.
     * Idempotent: only rows still 'pending' are touched, each under its own lock.
     */
    public function expireOverdue(): int
    {
        $expired = 0;

        RescheduleProposal::pending()
            ->where('expires_at', '<=', now())
            ->pluck('id')
            ->each(function (int $id) use (&$expired) {
                DB::transaction(function () use ($id, &$expired) {
                    $proposal = RescheduleProposal::whereKey($id)->lockForUpdate()->first();

                    if (! $proposal || ! $proposal->isPending()) {
                        return;
                    }

                    $proposal->update(['status' => RescheduleProposal::EXPIRED]);
                    $expired++;

                    Log::info('Reschedule proposal expired', ['proposal' => $proposal->id, 'match' => $proposal->match_id]);

                    $this->tell($proposal->proposed_by, GameMatch::find($proposal->match_id),
                        "Your reschedule proposal for match #{$proposal->match_id} got no response. The original time stands.",
                        $proposal->match_id);
                });
            });

        return $expired;
    }

    // ------------------------------------------------------------------ internals

    /** @return array{0: RescheduleProposal, 1: GameMatch} locked, validated, still open */
    private function lockOpenProposal(RescheduleProposal $proposal, User $responder): array
    {
        $proposal = RescheduleProposal::whereKey($proposal->id)->lockForUpdate()->firstOrFail();
        $match = GameMatch::whereKey($proposal->match_id)->lockForUpdate()->firstOrFail();

        if ($proposal->responder_id !== $responder->id) {
            throw new DomainException('Only the player who received this proposal can respond to it.');
        }
        if (! $proposal->isPending()) {
            throw new DomainException('This proposal has already been answered.');
        }
        if ($proposal->expires_at->lte(now())) {
            throw new DomainException('This proposal has expired. The original time stands.');
        }
        $this->assertReschedulable($match);

        return [$proposal, $match];
    }

    private function createProposal(GameMatch $match, int $fromId, int $toId, TimeSlot $slot, ?int $parentId): RescheduleProposal
    {
        $original = $this->startOf($match);
        $newTime = $this->slotStart($slot);

        // The opponent must answer before the original match starts.
        $expiresAt = now()->addHours($this->settingsFor($match)->response_hours)->min($original);

        $proposal = RescheduleProposal::create([
            'match_id'         => $match->id,
            'parent_id'        => $parentId,
            'proposed_by'      => $fromId,
            'responder_id'     => $toId,
            'original_slot_id' => $match->time_slot_id,
            'proposed_slot_id' => $slot->id,
            'original_time'    => $original,
            'proposed_time'    => $newTime,
            'status'           => RescheduleProposal::PENDING,
            'expires_at'       => $expiresAt,
        ]);

        $this->tell($toId, $match,
            "A new time was proposed for match #{$match->id}: " . $this->fmt($newTime) . '. Respond before ' . $this->fmt($expiresAt) . '.');

        return $proposal;
    }

    private function tell(int $userId, ?GameMatch $match, string $message, ?int $matchId = null): void
    {
        $this->notifications->notify(
            User::findOrFail($userId),
            AppNotification::RESCHEDULE_PROPOSED,
            $message,
            $match?->id ?? $matchId
        );
    }

    private function assertReschedulable(GameMatch $match): void
    {
        if ($problem = $this->reschedulableProblem($match)) {
            throw new DomainException($problem);
        }
    }

    private function assertUnderLimit(GameMatch $match): void
    {
        if ($this->remainingProposals($match) < 1) {
            throw new DomainException("The organizer's limit on proposals for this match has been reached.");
        }
    }

    private function assertSlotUsable(GameMatch $match, TimeSlot $slot): void
    {
        if ($problem = $this->slotProblem($match, $slot)) {
            throw new DomainException($problem);
        }
    }

    /** Why the match cannot move to this slot, or null if it can. */
    private function slotProblem(GameMatch $match, TimeSlot $slot): ?string
    {
        $settings = $this->settingsFor($match);
        $tournament = Tournament::findOrFail($match->tournament_id);
        $start = $this->slotStart($slot);
        $end = $this->slotEnd($slot);

        if ((int) $slot->id === (int) $match->time_slot_id) {
            return 'The match is already in that time slot.';
        }
        if ($start->lt(now()->addHours($settings->min_notice_hours))) {
            return "The new time must be at least {$settings->min_notice_hours} hour(s) from now.";
        }
        if ($tournament->starts_at && $start->lt($tournament->starts_at)) {
            return 'The new time is before the tournament start.';
        }
        if ($tournament->ends_at && ($start->gt($tournament->ends_at) || $end->gt($tournament->ends_at))) {
            return 'The new time is after the tournament end.';
        }

        // Dry run of F6's own checks: always rolled back, so nothing is saved.
        DB::beginTransaction();
        try {
            $this->scheduling->assignMatch($match, $slot);

            return null;
        } catch (ValidationException $e) {
            return $e->validator->errors()->first();
        } finally {
            DB::rollBack();
        }
    }

    private function fmt(Carbon $time): string
    {
        return $time->format('M j, g:i A');
    }
}
