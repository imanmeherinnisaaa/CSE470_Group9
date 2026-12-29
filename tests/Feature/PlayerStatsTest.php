<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\Round;
use App\Models\Tournament;
use App\Models\User;
use App\Services\PlayerStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlayerStatsTest extends TestCase
{
    use RefreshDatabase;

    private Tournament $tournament;
    private Round $round;

    protected function setUp(): void
    {
        parent::setUp();

        $organizer = User::factory()->create(['role' => 'organizer']);

        $this->tournament = Tournament::forceCreate([
            'name' => 'Test Cup',
            'game' => 'Chess',
            'format' => 'single_elimination',
            'min_participants' => 2,
            'max_participants' => 8,
            'best_of' => 1,
            'status' => 'in_progress',
            'organizer_id' => $organizer->id,
            'entry_type' => 'solo',
        ]);

        $this->round = Round::forceCreate([
            'tournament_id' => $this->tournament->id,
            'number' => 1,
            'name' => 'Round 1',
            'bracket' => 'winners',
        ]);
    }

    private function entry(): Entry
    {
        $user = User::factory()->create(['role' => 'player']);

        return Entry::forceCreate([
            'tournament_id' => $this->tournament->id,
            'user_id' => $user->id,
            'status' => Entry::CONFIRMED,
            'entered_at' => now(),
        ]);
    }

    /** A finished match. $winner must be $e1 or $e2. */
    private function finished(Entry $e1, Entry $e2, Entry $winner, int $n): GameMatch
    {
        return GameMatch::forceCreate([
            'tournament_id' => $this->tournament->id,
            'round_id' => $this->round->id,
            'match_number' => $n,
            'bracket' => 'winners',
            'position' => $n,
            'entry1_id' => $e1->id,
            'entry2_id' => $e2->id,
            'winner_entry_id' => $winner->id,
            'score1' => $winner->id === $e1->id ? 1 : 0,
            'score2' => $winner->id === $e2->id ? 1 : 0,
            'status' => 'completed',
            'is_bye' => false,
            'completed_at' => now()->addSeconds($n),
        ]);
    }

    public function test_summary_counts_wins_losses_and_streaks(): void
    {
        $a = $this->entry();
        $b = $this->entry();
        $c = $this->entry();

        $this->finished($a, $b, $a, 1); // A wins
        $this->finished($a, $c, $a, 2); // A wins
        $this->finished($c, $a, $c, 3); // A loses

        $summary = app(PlayerStatsService::class)->summary($a->user);

        $this->assertSame(3, $summary['played']);
        $this->assertSame(2, $summary['wins']);
        $this->assertSame(1, $summary['losses']);
        $this->assertSame('1 loss', $summary['current_streak']);
        $this->assertSame(2, $summary['longest_win_streak']);
    }

    public function test_head_to_head_counts_only_matches_between_the_two_players(): void
    {
        $a = $this->entry();
        $b = $this->entry();
        $c = $this->entry();

        $this->finished($a, $b, $a, 1);   // A beats B
        $this->finished($b, $a, $b, 2);   // B beats A
        $this->finished($a, $c, $a, 3);   // not between A and B, should be ignored

        $h2h = app(PlayerStatsService::class)->headToHead($a->user, $b->user);

        $this->assertSame(2, $h2h['played']);
        $this->assertSame(1, $h2h['a_wins']);
        $this->assertSame(1, $h2h['b_wins']);
    }
}