<?php

namespace App\Services;

use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\MatchForfeit;
use App\Models\Tournament;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CheckInService
{
    public function __construct(private BracketService $brackets)
    {
    }

    /** Organizer opens check-in on every ready match (optionally one round). Returns the match count. */
    public function openCheckIn(Tournament $tournament, Carbon $deadline, ?int $roundId = null): int
    {
        $query = $tournament->matches()->where('status', 'ready');
        if ($roundId) {
            $query->where('round_id', $roundId);
        }

        return $query->update(['check_in_deadline' => $deadline, 'forfeit_reason' => null]);
    }

    /** A player (or the team captain) checks in before the deadline. Safe to repeat. */
    public function checkIn(GameMatch $match, Entry $entry, User $user): void
    {
        DB::transaction(function () use ($match, $entry, $user) {
            $m = GameMatch::lockForUpdate()->findOrFail($match->id);

            if ($m->status !== 'ready') {
                throw new InvalidArgumentException('This match is not ready for check-in.');
            }
            if (! $m->check_in_deadline) {
                throw new InvalidArgumentException('Check-in has not been opened for this match.');
            }
            if (now()->gte($m->check_in_deadline)) {
                throw new InvalidArgumentException('The check-in deadline has passed.');
            }
            $slot = $m->slotOf($entry->id);
            if (! $slot) {
                throw new InvalidArgumentException('This entry is not playing in this match.');
            }
            if (! $this->userRepresents($user, $entry)) {
                throw new InvalidArgumentException('You cannot check in for this entry.');
            }
            if ($m->{"entry{$slot}_checked_in_at"}) {
                return; // already checked in
            }

            $m->update(["entry{$slot}_checked_in_at" => now()]);
        });
    }

    /** Solo entry: the player. Team entry: the team captain. */
    public function userRepresents(User $user, Entry $entry): bool
    {
        if ($entry->user_id !== null) {
            return (int) $entry->user_id === (int) $user->id;
        }

        return $entry->team !== null && (int) $entry->team->captain_id === (int) $user->id;
    }

    /**
     * Forfeits every match whose deadline has passed. Called by the scheduler every minute.
     * Idempotent: a handled match is never handled twice.
     */
    public function processExpired(?Tournament $tournament = null): int
    {
        $ids = GameMatch::query()
            ->when($tournament, fn ($q) => $q->where('tournament_id', $tournament->id))
            ->where('status', 'ready')
            ->whereNotNull('check_in_deadline')
            ->where('check_in_deadline', '<=', now())
            ->whereNull('forfeit_reason')
            ->where(fn ($q) => $q->whereNull('entry1_checked_in_at')->orWhereNull('entry2_checked_in_at'))
            ->pluck('id');

        $handled = 0;
        foreach ($ids as $id) {
            if ($this->resolveExpired($id)) {
                $handled++;
            }
        }

        return $handled;
    }

    /** Organizer ends check-in early: deadlines become "now" and forfeits run at once. */
    public function closeNow(Tournament $tournament, ?int $roundId = null): int
    {
        $query = $tournament->matches()
            ->where('status', 'ready')
            ->whereNotNull('check_in_deadline')
            ->where('check_in_deadline', '>', now());
        if ($roundId) {
            $query->where('round_id', $roundId);
        }
        $query->update(['check_in_deadline' => now()]);

        return $this->processExpired($tournament);
    }

    /** Organizer decides a forfeit by hand (for example after a double no-show). */
    public function organizerForfeit(GameMatch $match, int $forfeitingEntryId): void
    {
        DB::transaction(function () use ($match, $forfeitingEntryId) {
            $m = GameMatch::lockForUpdate()->findOrFail($match->id);

            if ($m->status !== 'ready') {
                throw new InvalidArgumentException('Only a ready match can be forfeited.');
            }
            $slot = $m->slotOf($forfeitingEntryId);
            if (! $slot) {
                throw new InvalidArgumentException('That entry is not playing in this match.');
            }

            $winnerId = $slot === 1 ? $m->entry2_id : $m->entry1_id;
            $this->applyForfeit($m, $forfeitingEntryId, $winnerId, 'organizer', 'organizer');
        });
    }

    // ------------------------------------------------------------------ internals

    private function resolveExpired(int $id): bool
    {
        return DB::transaction(function () use ($id) {
            $m = GameMatch::lockForUpdate()->find($id);

            // Re-check under the lock, so two scheduler runs cannot both act on the same match
            if (! $m || $m->status !== 'ready' || $m->forfeit_reason !== null) {
                return false;
            }
            if ($m->check_in_deadline === null || now()->lt($m->check_in_deadline)) {
                return false;
            }

            $in1 = $m->entry1_checked_in_at !== null;
            $in2 = $m->entry2_checked_in_at !== null;

            if ($in1 && $in2) {
                return false; // both present: the match is played normally
            }

            if (! $in1 && ! $in2) {
                // Nobody came: do not guess a winner. Flag it for the organizer.
                $m->update(['forfeit_reason' => 'double_no_show']);
                $this->log($m, null, null, 'double_no_show', 'system');

                return true;
            }

            $winnerId = $in1 ? $m->entry1_id : $m->entry2_id;
            $loserId = $in1 ? $m->entry2_id : $m->entry1_id;
            $this->applyForfeit($m, $loserId, $winnerId, 'no_show', 'system');

            return true;
        });
    }

    private function applyForfeit(GameMatch $m, int $forfeitingId, int $winnerId, string $reason, string $by): void
    {
        $this->brackets->advanceWinner($m, $winnerId); // F4: completes the match and moves the winner on
        $m->refresh();
        $m->update(['is_forfeit' => true, 'forfeit_reason' => $reason]);
        $this->log($m, $forfeitingId, $winnerId, $reason, $by);
    }

    private function log(GameMatch $m, ?int $forfeitingId, ?int $winnerId, string $reason, string $by): void
    {
        MatchForfeit::create([
            'tournament_id' => $m->tournament_id,
            'game_match_id' => $m->id,
            'forfeiting_entry_id' => $forfeitingId,
            'winner_entry_id' => $winnerId,
            'reason' => $reason,
            'triggered_by' => $by,
            'processed_at' => now(),
        ]);
    }
}