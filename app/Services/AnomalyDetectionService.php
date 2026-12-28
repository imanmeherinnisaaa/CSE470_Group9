<?php

namespace App\Services;

use App\Models\GameMatch;
use App\Models\SuspiciousFlag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * F15 – Suspicious Result Detection.
 *
 * Two rule-based checks, run after each confirmed solo result:
 *  - rating_jump: a player's rating changes by more than 150 points in one tournament.
 *    Only the match that takes them past the limit is flagged.
 *  - repeated_outcome: the same two players finish with the identical score
 *    three matches in a row.
 * Flags wait for a moderator. Nothing is changed automatically.
 */
class AnomalyDetectionService
{
    public const RATING_JUMP_LIMIT = 150;
    public const REPEAT_LIMIT = 3;

    public function checkMatch(GameMatch $match): void
    {
        $match->loadMissing(['entry1.user', 'entry2.user', 'tournament']);

        if ($match->status !== 'completed' || $match->is_bye) {
            return;
        }

        $this->checkRatingJumps($match);
        $this->checkRepeatedOutcomes($match);
    }

    private function checkRatingJumps(GameMatch $match): void
    {
        foreach ($this->soloUserIds($match) as $userId) {
            $total = $this->ratingChange($userId, $match->tournament_id);
            $thisMatch = $this->ratingChange($userId, $match->tournament_id, $match->id);
            $before = $total - $thisMatch;

            if (abs($before) <= self::RATING_JUMP_LIMIT && abs($total) > self::RATING_JUMP_LIMIT) {
                $this->raise(
                    $match,
                    $userId,
                    'rating_jump',
                    "Rating changed by {$total} points in {$match->tournament->name}. The limit is "
                        . self::RATING_JUMP_LIMIT . ' points.'
                );
            }
        }
    }

    private function checkRepeatedOutcomes(GameMatch $match): void
    {
        $ids = $this->soloUserIds($match);

        if (count($ids) !== 2) {
            return;
        }

        sort($ids);
        [$a, $b] = $ids;

        $recent = GameMatch::query()
            ->where('status', 'completed')
            ->where('is_bye', false)
            ->whereNotNull('winner_entry_id')
            ->where(fn ($q) => $q->where('is_forfeit', false)->orWhereNull('is_forfeit'))
            ->where(function ($q) use ($a, $b) {
                $q->where(function ($x) use ($a, $b) {
                    $x->whereHas('entry1', fn ($e) => $e->where('user_id', $a))
                        ->whereHas('entry2', fn ($e) => $e->where('user_id', $b));
                })->orWhere(function ($x) use ($a, $b) {
                    $x->whereHas('entry1', fn ($e) => $e->where('user_id', $b))
                        ->whereHas('entry2', fn ($e) => $e->where('user_id', $a));
                });
            })
            ->with(['entry1.user', 'entry2.user'])
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->limit(self::REPEAT_LIMIT)
            ->get();

        if ($recent->count() < self::REPEAT_LIMIT || (int) $recent->first()->id !== (int) $match->id) {
            return;
        }

        $scores = $recent->map(fn (GameMatch $m) => $this->scoreFor($m, $a))->unique();

        if ($scores->count() !== 1) {
            return;
        }

        $names = User::whereIn('id', [$a, $b])->pluck('name', 'id');

        $this->raise(
            $match,
            $a,
            'repeated_outcome',
            "{$names[$a]} and {$names[$b]} recorded the same score ({$scores->first()}, from {$names[$a]}'s side) "
                . 'in the last ' . self::REPEAT_LIMIT . ' matches.'
        );
    }

    /** Total rating change for a player in a tournament, optionally only for one match. */
    private function ratingChange(int $userId, int $tournamentId, ?int $onlyMatchId = null): int
    {
        $base = fn () => DB::table('match_rating_history as h')
            ->join('game_matches as m', 'm.id', '=', 'h.game_match_id')
            ->where('m.tournament_id', $tournamentId)
            ->when($onlyMatchId, fn ($q) => $q->where('h.game_match_id', $onlyMatchId));

        $asFirst = $base()->where('h.user1_id', $userId)->sum('h.change1');
        $asSecond = $base()->where('h.user2_id', $userId)->sum('h.change2');

        return (int) $asFirst + (int) $asSecond;
    }

    /** Score from one player's side, written as "mine-theirs", e.g. "2-1". */
    private function scoreFor(GameMatch $m, int $userId): string
    {
        $mine = (int) $m->entry1?->user_id === $userId;

        return $mine
            ? ((int) $m->score1) . '-' . ((int) $m->score2)
            : ((int) $m->score2) . '-' . ((int) $m->score1);
    }

    /** Ids of the solo players in this match. Team entries have no user_id, so they are skipped. */
    private function soloUserIds(GameMatch $match): array
    {
        return collect([$match->entry1?->user_id, $match->entry2?->user_id])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function raise(GameMatch $match, ?int $userId, string $reason, string $details): void
    {
        SuspiciousFlag::firstOrCreate(
            ['game_match_id' => $match->id, 'reason' => $reason, 'user_id' => $userId],
            ['details' => $details, 'status' => SuspiciousFlag::OPEN]
        );
    }
}