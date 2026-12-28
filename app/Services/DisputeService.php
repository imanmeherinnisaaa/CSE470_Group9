<?php

namespace App\Services;

use App\Models\Dispute;
use App\Models\Evidence;
use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * F9 – Dispute Resolution Workflow.
 *
 * A conflicting result opens one dispute. Both players may add evidence until the deadline.
 * A moderator then picks the winner, and the bracket and ratings update as for a normal result.
 */
class DisputeService
{
    /** Hours players have to send evidence after a dispute opens. */
    public const EVIDENCE_HOURS = 48;

    /** Called when two reports disagree. Creates one dispute per match. */
    public function open(GameMatch $match): Dispute
    {
        return Dispute::firstOrCreate(
            ['game_match_id' => $match->id],
            [
                'status' => Dispute::OPEN,
                'evidence_deadline' => now()->addHours(self::EVIDENCE_HOURS),
            ]
        );
    }

    /** True if the user is one of the two players (solo) or a starter on one of the two teams. */
    public function isParticipant(GameMatch $match, User $user): bool
    {
        $match->loadMissing(['entry1.team', 'entry2.team']);

        foreach ([$match->entry1, $match->entry2] as $entry) {
            if (! $entry) {
                continue;
            }

            if ($entry->user_id && (int) $entry->user_id === (int) $user->id) {
                return true;
            }

            if ($entry->team && $entry->team->starters()->where('player_id', $user->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function addEvidence(Dispute $dispute, User $user, string $description): Evidence
    {
        return DB::transaction(function () use ($dispute, $user, $description) {
            $dispute = Dispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail();
            $match = GameMatch::findOrFail($dispute->game_match_id);

            if (! $dispute->isOpen()) {
                $this->fail('description', 'This dispute is already resolved.');
            }

            if ($dispute->deadlinePassed()) {
                $this->fail('description', 'The evidence deadline has passed.');
            }

            if (! $this->isParticipant($match, $user)) {
                $this->fail('description', 'Only the two players in this match can add evidence.');
            }

            return Evidence::create([
                'dispute_id' => $dispute->id,
                'submitted_by' => $user->id,
                'description' => $description,
            ]);
        });
    }

    public function applyRuling(Dispute $dispute, User $moderator, int $winnerEntryId, string $ruling): void
    {
        if ($moderator->role !== 'moderator') {
            $this->fail('winner_entry_id', 'Only a moderator can give a ruling.');
        }

        DB::transaction(function () use ($dispute, $winnerEntryId, $ruling, $moderator) {
            $dispute = Dispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail();
            $match = GameMatch::whereKey($dispute->game_match_id)->lockForUpdate()->firstOrFail();

            if (! $dispute->isOpen()) {
                $this->fail('winner_entry_id', 'This dispute is already resolved.');
            }

            if ($match->status !== 'conflicting') {
                $this->fail('winner_entry_id', 'Only a conflicting match can be ruled on.');
            }

            if (! in_array($winnerEntryId, [$match->entry1_id, $match->entry2_id], true)) {
                $this->fail('winner_entry_id', 'The winner must be one of the two players in this match.');
            }

            // The bracket only moves a match forward from "ready", so set it back to ready first.
            $match->update(['status' => 'ready']);
            app(BracketService::class)->advanceWinner($match->fresh(), $winnerEntryId);

            // F10: the ruling counts as the confirmed result, so update ratings too.
            app(MatchRatingService::class)->apply($match->fresh());

            $dispute->update([
                'status' => Dispute::RESOLVED,
                'winner_entry_id' => $winnerEntryId,
                'ruled_by' => $moderator->id,
                'ruling' => $ruling,
            ]);
        });
    }

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}