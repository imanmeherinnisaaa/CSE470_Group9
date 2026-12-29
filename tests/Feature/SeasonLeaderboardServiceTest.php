<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\Tournament;
use App\Models\User;
use App\Services\BracketService;
use App\Services\SeasonLeaderboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeasonLeaderboardServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeTournament(): Tournament
    {
        $organizer = User::factory()->create();

        $t = Tournament::create([
            'name' => 'Leaderboard Test Cup',
            'game' => 'Chess',
            'format' => 'single_elimination',
            'min_participants' => 2,
            'max_participants' => 8,
            'best_of' => 1,
            'status' => 'draft',
            'organizer_id' => $organizer->id,
        ]);

        for ($i = 1; $i <= 2; $i++) {
            $user = User::factory()->create();

            Entry::create([
                'tournament_id' => $t->id,
                'user_id' => $user->id,
                'seed' => $i,
                'status' => Entry::CONFIRMED,
            ]);
        }

        app(BracketService::class)->generate($t);

        return $t->fresh();
    }

    public function test_placement_points(): void
    {
        $service = app(SeasonLeaderboardService::class);

        $this->assertSame(100, $service->placementPoints(1));
        $this->assertSame(70, $service->placementPoints(2));
        $this->assertSame(50, $service->placementPoints(3));
        $this->assertSame(30, $service->placementPoints(4));
        $this->assertSame(10, $service->placementPoints(5));
    }

    public function test_unfinished_tournament_is_excluded(): void
    {
        $this->makeTournament();

        $players = app(SeasonLeaderboardService::class)
            ->leaderboard(now()->year);

        $this->assertCount(0, $players);
    }

    public function test_completed_tournament_awards_placement_points(): void
    {
        $t = $this->makeTournament();
        $match = $t->matches()->where('status', 'ready')->firstOrFail();

        app(BracketService::class)->advanceWinner(
            $match,
            $match->entry1_id
        );

        $players = app(SeasonLeaderboardService::class)
            ->leaderboard(now()->year);

        $this->assertCount(2, $players);
        $this->assertSame(100, $players[0]['raw_points']);
        $this->assertSame(70, $players[1]['raw_points']);
        $this->assertSame(1, $players[0]['rank']);
        $this->assertSame(2, $players[1]['rank']);
    }

    public function test_other_seasons_are_excluded(): void
    {
        $t = $this->makeTournament();
        $match = $t->matches()->where('status', 'ready')->firstOrFail();

        app(BracketService::class)->advanceWinner(
            $match,
            $match->entry1_id
        );

        $players = app(SeasonLeaderboardService::class)
            ->leaderboard(now()->year - 1);

        $this->assertCount(0, $players);
    }

    public function test_inactivity_decay_is_applied(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-28 12:00:00'));

        $t = $this->makeTournament();
        $match = $t->matches()->where('status', 'ready')->firstOrFail();

        app(BracketService::class)->advanceWinner(
            $match,
            $match->entry1_id
        );

        $service = app(SeasonLeaderboardService::class);

        $cases = [
            [0, 0, 100],
            [29, 0, 100],
            [30, 10, 90],
            [60, 20, 80],
            [150, 50, 50],
            [180, 50, 50],
        ];

        foreach ($cases as [$days, $decay, $expected]) {
            $match->fresh()->update([
                'completed_at' => now()->subDays($days),
            ]);

            $players = $service->leaderboard(2026);

            $this->assertCount(2, $players);
            $this->assertSame($decay, $players[0]['decay_percent']);
            $this->assertSame($expected, $players[0]['points']);
        }

        $this->travelBack();
    }
}