<?php

namespace App\Services;

use App\Models\BracketRepair;
use App\Models\Dispute;
use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\MatchForfeit;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * F12: withdrawal, disqualification and bracket repair.
 *
 * Removing an entry after the bracket exists must not break the event:
 *  - a match with both players known is forfeited and the opponent advances (through F4's advanceWinner),
 *  - a match where the opponent has not arrived yet gets an empty slot, so the opponent gets a bye later,
 *  - finished matches stay as they are.
 * Standings are calculated from the matches, so they follow automatically.
 */
class RepairService
{
    /** Tournament statuses after which nothing may change any more. */
    private const FINISHED = ['completed', 'archived', 'cancelled'];

    /** Match statuses that are not decided yet. */
    private const OPEN_STATUSES = ['pending', 'ready', 'conflicting'];

    public function __construct(private BracketService $brackets, private EntryService $entries)
    {
    }

    /** The organizer of the tournament or any moderator may repair it. */
    public function mayManage(User $user, Tournament $tournament): bool
    {
        return (int) $tournament->organizer_id === (int) $user->id || $user->role === 'moderator';
    }

    public function withdraw(Entry $entry, User $by, ?string $reason = null): BracketRepair
    {
        return $this->remove($entry, $by, 'withdrawn', $reason);
    }

    public function disqualify(Entry $entry, User $by, string $reason): BracketRepair
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A reason is required to disqualify an entry.');
        }

        return $this->remove($entry, $by, 'disqualified', $reason);
    }

    // ------------------------------------------------------------------ internals

    private function remove(Entry $entry, User $by, string $action, ?string $reason): BracketRepair
    {
        if (! $this->mayManage($by, $entry->tournament)) {
            throw new InvalidArgumentException('Only the organizer or a moderator can do this.');
        }

        return DB::transaction(function () use ($entry, $by, $action, $reason) {
            // Lock the tournament and the entry, then re-check: a second click or a second admin cannot repeat the repair
            $tournament = Tournament::whereKey($entry->tournament_id)->lockForUpdate()->firstOrFail();
            $entry = Entry::whereKey($entry->id)->lockForUpdate()->firstOrFail();

            if (in_array($tournament->status, self::FINISHED, true)) {
                throw new InvalidArgumentException('This tournament is finished and can no longer be changed.');
            }
            if (! $entry->isActive()) {
                throw new InvalidArgumentException('This entry has already been removed.');
            }

            $wasConfirmed = $entry->status === Entry::CONFIRMED;
            $word = $action === 'withdrawn' ? 'Withdrawn' : 'Disqualified';
            $text = trim((string) $reason);

            $entry->update([
                'status' => $action === 'withdrawn' ? Entry::WITHDRAWN : Entry::DISQUALIFIED,
                'status_reason' => $text !== '' ? "{$word}: {$text}" : "{$word} by the organizer",
                'withdrawn_at' => now(),
            ]);

            $forfeited = 0;
            $vacated = 0;
            $lines = [];

            // A waitlisted entry was never in the bracket, so only a confirmed one needs repairs.
            if ($wasConfirmed) {
                $matchReason = $action === 'withdrawn' ? 'withdrawal' : 'disqualification';
                $guard = 0;

                // Keep going until no unfinished match contains the entry.
                // (In double elimination a forfeit drops the entry into the losers bracket, where it is removed again.)
                while ($guard++ < 200) {
                    $match = GameMatch::where('tournament_id', $tournament->id)
                        ->whereIn('status', self::OPEN_STATUSES)
                        ->where(function ($q) use ($entry) {
                            $q->where('entry1_id', $entry->id)->orWhere('entry2_id', $entry->id);
                        })
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->first();

                    if (! $match) {
                        break;
                    }

                    $slot = $match->slotOf((int) $entry->id);
                    $opponentId = $slot === 1 ? $match->entry2_id : $match->entry1_id;

                    if ($opponentId) {
                        $this->forfeit($match, (int) $entry->id, (int) $opponentId, $matchReason);
                        $forfeited++;
                        $name = Entry::find($opponentId)?->display_name ?? 'the opponent';
                        $lines[] = "Match #{$match->match_number}: forfeited, {$name} advances.";
                    } else {
                        $this->brackets->vacateSlot($match, (int) $slot);
                        $vacated++;
                        $lines[] = "Match #{$match->match_number}: slot emptied, the opponent will get a bye.";
                    }
                }

                // Before the bracket exists a freed place can go to the waitlist (does nothing once the bracket exists).
                if (! $tournament->isLocked()) {
                    $promoted = $this->entries->promoteFromWaitlist($tournament);
                    if ($promoted > 0) {
                        $lines[] = "{$promoted} waitlisted entrant(s) promoted.";
                    }
                }
            }

            $repair = BracketRepair::create([
                'tournament_id' => $tournament->id,
                'entry_id' => $entry->id,
                'action' => $action,
                'reason' => $text !== '' ? $text : null,
                'performed_by' => $by->id,
                'matches_forfeited' => $forfeited,
                'slots_vacated' => $vacated,
                'details' => $lines ? implode("\n", $lines) : null,
            ]);

            Log::info('Bracket repair', [
                'tournament_id' => $tournament->id,
                'entry_id' => $entry->id,
                'action' => $action,
                'forfeited' => $forfeited,
                'vacated' => $vacated,
                'by' => $by->id,
            ]);

            return $repair;
        });
    }

    /** The removed entry loses the match, the opponent advances, and the forfeit is logged (same log as F7). */
    private function forfeit(GameMatch $match, int $removedId, int $winnerId, string $reason): void
    {
        // A match waiting on a disputed result is overtaken: put it back to "ready" so it can be completed
        if ($match->status !== 'ready') {
            $match->update(['status' => 'ready']);
        }

        $this->brackets->advanceWinner($match, $winnerId);
        $match->refresh();
        $match->update(['is_forfeit' => true, 'forfeit_reason' => $reason]);

        MatchForfeit::create([
            'tournament_id' => $match->tournament_id,
            'game_match_id' => $match->id,
            'forfeiting_entry_id' => $removedId,
            'winner_entry_id' => $winnerId,
            'reason' => $reason,
            'triggered_by' => 'organizer',
            'processed_at' => now(),
        ]);

        // F9: an open dispute on this match no longer needs a moderator
        Dispute::where('game_match_id', $match->id)
            ->where('status', Dispute::OPEN)
            ->update([
                'status' => Dispute::RESOLVED,
                'winner_entry_id' => $winnerId,
                'ruling' => 'Closed automatically: an entrant was removed from the tournament.',
            ]);
    }
}