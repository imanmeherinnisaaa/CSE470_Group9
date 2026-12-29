<?php

namespace App\Services;

use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * F14 – Player Profiles and Head-to-Head Analytics.
 *
 * Counts solo matches only, because team statistics are not defined yet.
 * Byes are ignored. Forfeits count as normal results.
 */
class PlayerStatsService
{
    /** Wins, losses, streaks and the match list for one player. */
    public function summary(User $user): array
    {
        $results = $this->soloMatchesFor($user)->map(function (GameMatch $match) use ($user) {
            $myEntryId = $this->myEntryId($match, $user);

            return [
                'match' => $match,
                'won' => (int) $match->winner_entry_id === $myEntryId,
            ];
        });

        $wins = $results->where('won', true)->count();

        return [
            'played' => $results->count(),
            'wins' => $wins,
            'losses' => $results->count() - $wins,
            'current_streak' => $this->currentStreak($results),
            'longest_win_streak' => $this->longestWinStreak($results),
            'history' => $results->reverse()->values(), // newest first
        ];
    }

    /** Wins and losses between two players in finished solo matches. */
    public function headToHead(User $a, User $b): array
    {
        $matches = $this->matchesBetween($a, $b);

        $aWins = 0;
        $bWins = 0;

        foreach ($matches as $match) {
            if ((int) $match->winner_entry_id === $this->myEntryId($match, $a)) {
                $aWins++;
            } else {
                $bWins++;
            }
        }

        return [
            'played' => $matches->count(),
            'a_wins' => $aWins,
            'b_wins' => $bWins,
            'matches' => $matches,
        ];
    }

    /** Rating changes from F10 (match_rating_history), oldest first. */
    public function ratingHistory(User $user): Collection
    {
        return DB::table('match_rating_history as h')
            ->join('game_matches as m', 'm.id', '=', 'h.game_match_id')
            ->join('tournaments as t', 't.id', '=', 'm.tournament_id')
            ->where(function ($q) use ($user) {
                $q->where('h.user1_id', $user->id)
                    ->orWhere('h.user2_id', $user->id);
            })
            ->orderBy('h.created_at')
            ->orderBy('h.id')
            ->select('h.*', 't.name as tournament_name', 'm.completed_at')
            ->get()
            ->map(function ($row) use ($user) {
                $mine = (int) $row->user1_id === (int) $user->id;

                return (object) [
                    'tournament' => $row->tournament_name,
                    'when' => $row->completed_at ?? $row->created_at,
                    'before' => $mine ? $row->rating1_before : $row->rating2_before,
                    'after' => $mine ? $row->rating1_after : $row->rating2_after,
                    'change' => $mine ? $row->change1 : $row->change2,
                ];
            });
    }

    private function soloMatchesFor(User $user): Collection
    {
        return GameMatch::query()
            ->where('status', 'completed')
            ->where('is_bye', false)
            ->whereNotNull('winner_entry_id')
            ->where(function ($q) use ($user) {
                $q->whereHas('entry1', fn ($e) => $e->where('user_id', $user->id))
                    ->orWhereHas('entry2', fn ($e) => $e->where('user_id', $user->id));
            })
            ->with(['entry1.user', 'entry2.user', 'tournament'])
            ->orderBy('completed_at')
            ->orderBy('id')
            ->get();
    }

    private function matchesBetween(User $a, User $b): Collection
    {
        return GameMatch::query()
            ->where('status', 'completed')
            ->where('is_bye', false)
            ->whereNotNull('winner_entry_id')
            ->where(function ($q) use ($a, $b) {
                $q->where(function ($x) use ($a, $b) {
                    $x->whereHas('entry1', fn ($e) => $e->where('user_id', $a->id))
                        ->whereHas('entry2', fn ($e) => $e->where('user_id', $b->id));
                })->orWhere(function ($x) use ($a, $b) {
                    $x->whereHas('entry1', fn ($e) => $e->where('user_id', $b->id))
                        ->whereHas('entry2', fn ($e) => $e->where('user_id', $a->id));
                });
            })
            ->with(['entry1.user', 'entry2.user', 'tournament'])
            ->orderBy('completed_at')
            ->orderBy('id')
            ->get();
    }

    /** The entry id this player used in the match, or null if they did not play in it. */
    private function myEntryId(GameMatch $match, User $user): ?int
    {
        if ((int) $match->entry1?->user_id === (int) $user->id) {
            return (int) $match->entry1_id;
        }

        if ((int) $match->entry2?->user_id === (int) $user->id) {
            return (int) $match->entry2_id;
        }

        return null;
    }

    /** Text such as "2 wins" or "1 loss", based on the most recent matches. */
    private function currentStreak(Collection $results): string
    {
        if ($results->isEmpty()) {
            return 'No matches yet';
        }

        $lastWon = $results->last()['won'];
        $count = 0;

        foreach ($results->reverse() as $row) {
            if ($row['won'] !== $lastWon) {
                break;
            }
            $count++;
        }

        $word = $lastWon ? 'win' : 'loss';

        return $count . ' ' . $word . ($count === 1 ? '' : 's');
    }

    private function longestWinStreak(Collection $results): int
    {
        $best = 0;
        $run = 0;

        foreach ($results as $row) {
            $run = $row['won'] ? $run + 1 : 0;
            $best = max($best, $run);
        }

        return $best;
    }
}