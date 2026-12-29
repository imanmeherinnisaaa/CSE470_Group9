<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\Round;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResultReportingTest extends TestCase
{
    use RefreshDatabase;

    private function setupMatch(int $bestOf = 1): array
    {
        $organizer = User::factory()->create(['role' => 'organizer']);
        $playerA = User::factory()->create(['role' => 'player']);
        $playerB = User::factory()->create(['role' => 'player']);
        $stranger = User::factory()->create(['role' => 'player']);

        $tournament = Tournament::forceCreate([
            'name' => 'Test Cup',
            'game' => 'Chess',
            'format' => 'single_elimination',
            'min_participants' => 2,
            'max_participants' => 4,
            'best_of' => $bestOf,
            'status' => 'in_progress',
            'organizer_id' => $organizer->id,
            'entry_type' => 'solo',
        ]);

        $entryA = Entry::forceCreate([
            'tournament_id' => $tournament->id,
            'user_id' => $playerA->id,
            'status' => Entry::CONFIRMED,
            'entered_at' => now(),
        ]);

        $entryB = Entry::forceCreate([
            'tournament_id' => $tournament->id,
            'user_id' => $playerB->id,
            'status' => Entry::CONFIRMED,
            'entered_at' => now(),
        ]);

        $round = Round::forceCreate([
            'tournament_id' => $tournament->id,
            'number' => 1,
            'name' => 'Final',
            'bracket' => 'winners',
        ]);

        $match = GameMatch::forceCreate([
            'tournament_id' => $tournament->id,
            'round_id' => $round->id,
            'match_number' => 1,
            'bracket' => 'winners',
            'position' => 0,
            'entry1_id' => $entryA->id,
            'entry2_id' => $entryB->id,
            'status' => 'ready',
        ]);

        return compact('playerA', 'playerB', 'stranger', 'match', 'entryA');
    }

    private function report(User $user, GameMatch $match, int $score1, int $score2)
    {
        return $this->actingAs($user)->post(
            route('matches.result.store', $match),
            ['score1' => $score1, 'score2' => $score2]
        );
    }

    public function test_matching_reports_confirm_the_winner(): void
    {
        ['playerA' => $a, 'playerB' => $b, 'match' => $match, 'entryA' => $entryA] = $this->setupMatch();

        $this->report($a, $match, 1, 0);
        $this->report($b, $match, 1, 0);

        $fresh = $match->fresh();
        $this->assertSame('completed', $fresh->status);
        $this->assertSame($entryA->id, $fresh->winner_entry_id);
    }

    public function test_mismatching_reports_mark_the_match_as_conflicting(): void
    {
        ['playerA' => $a, 'playerB' => $b, 'match' => $match] = $this->setupMatch();

        $this->report($a, $match, 1, 0);
        $this->report($b, $match, 0, 1);

        $this->assertSame('conflicting', $match->fresh()->status);
        $this->assertNull($match->fresh()->winner_entry_id);
    }

    public function test_a_stranger_cannot_report(): void
    {
        ['stranger' => $stranger, 'match' => $match] = $this->setupMatch();

        $this->report($stranger, $match, 1, 0)->assertForbidden();
    }

    public function test_a_player_cannot_report_twice(): void
    {
        ['playerA' => $a, 'match' => $match] = $this->setupMatch();

        $this->report($a, $match, 1, 0);
        $this->report($a, $match, 1, 0)->assertSessionHasErrors('match');
    }

    public function test_best_of_three_needs_two_wins(): void
    {
        ['playerA' => $a, 'playerB' => $b, 'match' => $match] = $this->setupMatch(3);

        $this->report($a, $match, 3, 0)->assertSessionHasErrors('score2');
        $this->report($a, $match, 2, 2)->assertSessionHasErrors('score2');

        $this->report($a, $match, 2, 1);
        $this->assertCount(1, $match->fresh()->reports);
        $this->assertSame('ready', $match->fresh()->status);
    }
}