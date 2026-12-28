<?php

namespace App\Services;

use App\Models\GameMatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class MatchRatingService
{
    public function __construct(private EloRatingService $elo)
    {
    }

    public function apply(GameMatch $match): void
    {
        DB::transaction(function () use ($match) {
            $m = GameMatch::with(['entry1', 'entry2'])
                ->lockForUpdate()
                ->findOrFail($match->id);

            if (
                $m->status !== 'completed' ||
                $m->is_bye ||
                $m->is_forfeit ||
                $m->score1 === null ||
                $m->score2 === null ||
                $m->score1 == $m->score2
            ) {
                return;
            }

            if (
                DB::table('match_rating_history')
                    ->where('game_match_id', $m->id)
                    ->exists()
            ) {
                return;
            }

            $user1Id = $m->entry1?->user_id;
            $user2Id = $m->entry2?->user_id;

            // Team rating policy is not defined yet.
            if (!$user1Id || !$user2Id || $user1Id == $user2Id) {
                return;
            }

            // Lock users in a consistent order.
            $users = User::whereIn('id', [$user1Id, $user2Id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $user1 = $users->get($user1Id);
            $user2 = $users->get($user2Id);

            if (!$user1 || !$user2) {
                return;
            }

            $score = $m->score1 > $m->score2 ? 1.0 : 0.0;

            $result = $this->elo->calculate(
                (int) $user1->rating,
                (int) $user2->rating,
                $score,
                32
            );

            $user1->rating = $result['rating1_after'];
            $user2->rating = $result['rating2_after'];

            $user1->save();
            $user2->save();

            DB::table('match_rating_history')->insert([
                'game_match_id' => $m->id,
                'user1_id' => $user1Id,
                'user2_id' => $user2Id,
                'rating1_before' => $result['rating1_before'],
                'rating2_before' => $result['rating2_before'],
                'rating1_after' => $result['rating1_after'],
                'rating2_after' => $result['rating2_after'],
                'change1' => $result['change1'],
                'change2' => $result['change2'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // F15: check this result for suspicious patterns.
            app(AnomalyDetectionService::class)->checkMatch($m);
        });
    }
}