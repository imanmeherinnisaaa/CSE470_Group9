<?php

namespace Tests\Unit;

use App\Services\StandingsService;
use PHPUnit\Framework\TestCase;

class StandingsServiceTest extends TestCase
{
    private function entry(int $id, int $score, array $opponents = []): array
    {
        return [
            'id' => $id,
            'name' => "Player $id",
            'seed' => $id,
            'score' => $score,
            'opponents' => $opponents,
            'has_received_bye' => false,
        ];
    }

    private function matchResult(
        int $a,
        int $b,
        int $winner,
        int $score1,
        int $score2,
        bool $forfeit = false
    ): object {
        return (object) [
            'entry1_id' => $a,
            'entry2_id' => $b,
            'winner_entry_id' => $winner,
            'score1' => $score1,
            'score2' => $score2,
            'status' => 'completed',
            'is_bye' => false,
            'is_forfeit' => $forfeit,
        ];
    }

    public function test_points_take_priority(): void
    {
        $result = (new StandingsService)->rank([
            1 => $this->entry(1, 1),
            2 => $this->entry(2, 3),
        ], []);

        $this->assertSame(2, $result[0]['id']);
    }

    public function test_head_to_head_breaks_equal_points(): void
    {
        $result = (new StandingsService)->rank([
            1 => $this->entry(1, 2, [2]),
            2 => $this->entry(2, 2, [1]),
        ], [
            $this->matchResult(1, 2, 2, 1, 3),
        ]);

        $this->assertSame(2, $result[0]['id']);
        $this->assertSame(1, $result[0]['head_to_head']);
    }

    public function test_point_difference_breaks_remaining_tie(): void
    {
        $result = (new StandingsService)->rank([
            1 => $this->entry(1, 2, [3]),
            2 => $this->entry(2, 2, [4]),
            3 => $this->entry(3, 0, [1]),
            4 => $this->entry(4, 0, [2]),
        ], [
            $this->matchResult(1, 3, 1, 3, 2),
            $this->matchResult(2, 4, 2, 5, 0),
        ]);

        $this->assertSame(2, $result[0]['id']);
        $this->assertSame(5, $result[0]['point_difference']);
    }

    public function test_opponent_strength_breaks_remaining_tie(): void
    {
        $result = (new StandingsService)->rank([
            1 => $this->entry(1, 2, [3]),
            2 => $this->entry(2, 2, [4]),
            3 => $this->entry(3, 1),
            4 => $this->entry(4, 3),
        ], []);

        $this->assertSame(4, $result[0]['id']);
        $this->assertSame(2, $result[1]['id']);
        $this->assertSame(3, $result[1]['opponent_strength']);
    }

    public function test_forfeit_does_not_create_score_margin(): void
    {
        $result = (new StandingsService)->rank([
            1 => $this->entry(1, 1, [2]),
            2 => $this->entry(2, 0, [1]),
        ], [
            $this->matchResult(1, 2, 1, 3, 0, true),
        ]);

        $this->assertSame(0, $result[0]['point_difference']);
    }

    public function test_seed_is_final_fallback(): void
    {
        $result = (new StandingsService)->rank([
            2 => $this->entry(2, 0),
            1 => $this->entry(1, 0),
        ], []);

        $this->assertSame(1, $result[0]['id']);
    }
}