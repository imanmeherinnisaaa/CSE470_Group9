<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\RescheduleProposal;
use App\Models\RescheduleSetting;
use App\Models\Tournament;
use App\Models\User;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * F19 Reschedule Negotiation. Requires F16 (NotificationService).
 *
 * CONTRACT with GameMatch (owned by F4/F6): columns tournament_id, entry_a_id, entry_b_id,
 * scheduled_at (datetime) and status. Players are resolved from the two entries, so team matches
 * are negotiated by the team captains (the same rule F16 uses for notifications).
 * Station / time-slot double-booking from F6 is not re-checked here (see INTEGRATION.md).
 */
class RescheduleService
{
    /** A player/team cannot have another match within this many minutes of the new time. */
    private const CONFLICT_MINUTES = 60;

    /** Matches in these states can no longer be rescheduled. */
    private const LOCKED_STATUSES = ['in_progress', 'completed', 'forfeited', 'cancelled', 'conflicting'];

    public function __construct(private NotificationService $notifications)
    {
    }

    // ------------------------------------------------------------------ queries

    /** @return Collection<int, User> the (up to two) negotiating users, keyed by user id */
    public function participants(GameMatch $match): Collection
    {
        return Entry::with('user', 'team.captain')
            ->whereIn('id', array_filter([$match->entry_a_id, $match->entry_b_id]))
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

    // ------------------------------------------------------------------ actions

    public function propose(GameMatch $match, User $proposer, Carbon $newTime): RescheduleProposal
    {
        return DB::transaction(function () use ($match, $proposer, $newTime) {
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
            $this->validateTime($match, $newTime);

            $opponent = $participants->except($proposer->id)->first();
            if (! $opponent) {
                throw new DomainException('This match does not have two players yet.');
            }

            return $this->createProposal($match, $proposer->id, $opponent->id, $newTime, null);
        });
    }

    public function counter(RescheduleProposal $proposal, User $responder, Carbon $newTime): RescheduleProposal
    {
        return DB::transaction(function () use ($proposal, $responder, $newTime) {
            [$proposal, $match] = $this->lockOpenProposal($proposal, $responder);

            $this->assertUnderLimit($match);
            $this->validateTime($match, $newTime);

            $proposal->update(['status' => RescheduleProposal::COUNTERED, 'responded_at' => now()]);

            // Roles flip: the responder now proposes back to the original proposer.
            return $this->createProposal($match, $responder->id, $proposal->proposed_by, $newTime, $proposal->id);
        });
    }

    public function accept(RescheduleProposal $proposal, User $responder): RescheduleProposal
    {
        return DB::transaction(function () use ($proposal, $responder) {
            [$proposal, $match] = $this->lockOpenProposal($proposal, $responder);

            // Re-check: the slot may have been taken since the proposal was made.
            if ($proposal->proposed_time->lte(now())) {
                throw new DomainException('That time has already passed.');
            }
            $this->assertNoConflict($match, $proposal->proposed_time);

            $match->update(['scheduled_at' => $proposal->proposed_time]);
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
                "Your proposed time for match #{$match->id} was declined. The original time stands: " . $this->fmt($match->scheduled_at) . '.');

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
            $proposal->update(['status' => RescheduleProposal::EXPIRED]);
            // Saved before throwing is lost on rollback; expireOverdue() will mark it, which is fine.
            throw new DomainException('This proposal has expired. The original time stands.');
        }
        $this->assertReschedulable($match);

        return [$proposal, $match];
    }

    private function createProposal(GameMatch $match, int $fromId, int $toId, Carbon $newTime, ?int $parentId): RescheduleProposal
    {
        $settings = $this->settingsFor($match);

        $proposal = RescheduleProposal::create([
            'match_id'      => $match->id,
            'parent_id'     => $parentId,
            'proposed_by'   => $fromId,
            'responder_id'  => $toId,
            'original_time' => $match->scheduled_at,
            'proposed_time' => $newTime,
            'status'        => RescheduleProposal::PENDING,
            'expires_at'    => now()->addHours($settings->response_hours),
        ]);

        $this->tell($toId, $match,
            "A new time was proposed for match #{$match->id}: " . $this->fmt($newTime) . '. Respond before ' . $this->fmt($proposal->expires_at) . '.');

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
        if (in_array($match->status, self::LOCKED_STATUSES, true)) {
            throw new DomainException('This match can no longer be rescheduled.');
        }
        if ($match->scheduled_at === null || $match->scheduled_at->lte(now())) {
            throw new DomainException('Only upcoming scheduled matches can be rescheduled.');
        }
    }

    private function assertUnderLimit(GameMatch $match): void
    {
        if ($this->remainingProposals($match) < 1) {
            throw new DomainException("The organizer's limit on proposals for this match has been reached.");
        }
    }

    private function validateTime(GameMatch $match, Carbon $newTime): void
    {
        $settings = $this->settingsFor($match);
        $tournament = Tournament::findOrFail($match->tournament_id);

        if ($newTime->lt(now()->addHours($settings->min_notice_hours))) {
            throw new DomainException("The new time must be at least {$settings->min_notice_hours} hour(s) from now.");
        }
        if ($newTime->equalTo($match->scheduled_at)) {
            throw new DomainException('The proposed time is the same as the current time.');
        }
        // F1 tournament dates define the schedule window when they are set.
        if ($tournament->starts_at && $newTime->lt($tournament->starts_at)) {
            throw new DomainException('The new time is before the tournament start.');
        }
        if ($tournament->ends_at && $newTime->gt($tournament->ends_at)) {
            throw new DomainException('The new time is after the tournament end.');
        }

        $this->assertNoConflict($match, $newTime);
    }

    private function assertNoConflict(GameMatch $match, Carbon $time): void
    {
        $entryIds = array_filter([$match->entry_a_id, $match->entry_b_id]);

        $clash = GameMatch::where('id', '!=', $match->id)
            ->whereBetween('scheduled_at', [
                $time->copy()->subMinutes(self::CONFLICT_MINUTES),
                $time->copy()->addMinutes(self::CONFLICT_MINUTES),
            ])
            ->where(fn ($q) => $q->whereIn('entry_a_id', $entryIds)->orWhereIn('entry_b_id', $entryIds))
            ->exists();

        if ($clash) {
            throw new DomainException('One of the players already has another match close to that time.');
        }
    }

    private function fmt(Carbon $time): string
    {
        return $time->format('M j, g:i A');
    }
}
