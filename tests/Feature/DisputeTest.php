<?php

namespace Tests\Feature;

use App\Models\Dispute;
use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\Round;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DisputeTest extends TestCase
{
    use RefreshDatabase;

    private function setupMatch(): array
    {
        $organizer = User::factory()->create(['role' => 'organizer']);
        $playerA = User::factory()->create(['role' => 'player']);
        $playerB = User::factory()->create(['role' => 'player']);
        $stranger = User::factory()->create(['role' => 'player']);
        $moderator = User::factory()->create(['role' => 'moderator']);

        $tournament = Tournament::forceCreate([
            'name' => 'Test Cup',
            'game' => 'Chess',
            'format' => 'single_elimination',
            'min_participants' => 2,
            'max_participants' => 4,
            'best_of' => 1,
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

        return compact('playerA', 'playerB', 'stranger', 'moderator', 'entryA', 'match');
    }

    /** Both players report different scores, so the match becomes conflicting. */
    private function makeConflict(User $a, User $b, GameMatch $match): void
    {
        $this->actingAs($a)->post(route('matches.result.store', $match), ['score1' => 2, 'score2' => 1]);
        $this->actingAs($b)->post(route('matches.result.store', $match), ['score1' => 1, 'score2' => 2]);
    }

    public function test_conflicting_reports_open_a_dispute(): void
    {
        ['playerA' => $a, 'playerB' => $b, 'match' => $match] = $this->setupMatch();

        $this->makeConflict($a, $b, $match);

        $this->assertSame('conflicting', $match->fresh()->status);
        $this->assertDatabaseHas('disputes', ['game_match_id' => $match->id, 'status' => 'open']);
    }

    public function test_a_player_can_add_evidence(): void
    {
        ['playerA' => $a, 'playerB' => $b, 'match' => $match] = $this->setupMatch();
        $this->makeConflict($a, $b, $match);

        $this->actingAs($a)
            ->post(route('disputes.evidence', $match), ['description' => 'Screenshot of the final score'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('evidence', ['submitted_by' => $a->id]);
    }

    public function test_a_stranger_cannot_add_evidence(): void
    {
        ['playerA' => $a, 'playerB' => $b, 'stranger' => $s, 'match' => $match] = $this->setupMatch();
        $this->makeConflict($a, $b, $match);

        $this->actingAs($s)
            ->post(route('disputes.evidence', $match), ['description' => 'I saw it'])
            ->assertSessionHasErrors('description');

        $this->assertDatabaseMissing('evidence', ['submitted_by' => $s->id]);
    }

    public function test_evidence_after_the_deadline_is_rejected(): void
    {
        ['playerA' => $a, 'playerB' => $b, 'match' => $match] = $this->setupMatch();
        $this->makeConflict($a, $b, $match);

        Dispute::where('game_match_id', $match->id)->update(['evidence_deadline' => now()->subMinute()]);

        $this->actingAs($a)
            ->post(route('disputes.evidence', $match), ['description' => 'Too late'])
            ->assertSessionHasErrors('description');
    }

    public function test_a_moderator_ruling_advances_the_chosen_winner(): void
    {
        ['playerA' => $a, 'playerB' => $b, 'moderator' => $mod, 'entryA' => $entryA, 'match' => $match] = $this->setupMatch();
        $this->makeConflict($a, $b, $match);

        $this->actingAs($mod)
            ->post(route('disputes.ruling', $match), [
                'winner_entry_id' => $entryA->id,
                'ruling' => 'Checked the replay',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('completed', $match->fresh()->status);
        $this->assertSame($entryA->id, $match->fresh()->winner_entry_id);
        $this->assertDatabaseHas('disputes', ['game_match_id' => $match->id, 'status' => 'resolved']);
    }

    public function test_a_player_cannot_give_a_ruling(): void
    {
        ['playerA' => $a, 'playerB' => $b, 'entryA' => $entryA, 'match' => $match] = $this->setupMatch();
        $this->makeConflict($a, $b, $match);

        $this->actingAs($a)
            ->post(route('disputes.ruling', $match), [
                'winner_entry_id' => $entryA->id,
                'ruling' => 'I win',
            ])
            ->assertForbidden();

        $this->assertSame('conflicting', $match->fresh()->status);
    }
}