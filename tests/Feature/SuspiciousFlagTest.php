<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\Round;
use App\Models\SuspiciousFlag;
use App\Models\Tournament;
use App\Models\User;
use App\Services\AnomalyDetectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SuspiciousFlagTest extends TestCase
{
    use RefreshDatabase;

    private Tournament $tournament;
    private Round $round;
    private int $matchNo = 0;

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

    private function player(): User
    {
        return User::factory()->create(['role' => 'player']);
    }

    private function entry(User $user): Entry
    {
        return Entry::forceCreate([
            'tournament_id' => $this->tournament->id,
            'user_id' => $user->id,
            'status' => Entry::CONFIRMED,
            'entered_at' => now(),
        ]);
    }

    private function match(Entry $e1, Entry $e2, int $score1, int $score2): GameMatch
    {
        $this->matchNo++;
        $winner = $score1 > $score2 ? $e1 : $e2;

        return GameMatch::forceCreate([
            'tournament_id' => $this->tournament->id,
            'round_id' => $this->round->id,
            'match_number' => $this->matchNo,
            'bracket' => 'winners',
            'position' => $this->matchNo,
            'entry1_id' => $e1->id,
            'entry2_id' => $e2->id,
            'winner_entry_id' => $winner->id,
            'score1' => $score1,
            'score2' => $score2,
            'status' => 'completed',
            'is_bye' => false,
            'is_forfeit' => false,
            'completed_at' => now()->addSeconds($this->matchNo),
        ]);
    }

    /** Writes a rating history row like MatchRatingService does. */
    private function history(GameMatch $m, User $u1, User $u2, int $change): void
    {
        DB::table('match_rating_history')->insert([
            'game_match_id' => $m->id,
            'user1_id' => $u1->id,
            'user2_id' => $u2->id,
            'rating1_before' => 1000,
            'rating2_before' => 1000,
            'rating1_after' => 1000 + $change,
            'rating2_after' => 1000 - $change,
            'change1' => $change,
            'change2' => -$change,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_a_rating_jump_past_150_in_one_tournament_is_flagged(): void
    {
        $a = $this->player();
        $b = $this->player();
        $eA = $this->entry($a);
        $eB = $this->entry($b);
        $service = app(AnomalyDetectionService::class);

        $m1 = $this->match($eA, $eB, 2, 1);
        $this->history($m1, $a, $b, 100);
        $service->checkMatch($m1);
        $this->assertDatabaseMissing('suspicious_flags', ['game_match_id' => $m1->id]);

        $m2 = $this->match($eA, $eB, 1, 2);
        $this->history($m2, $a, $b, 60); // total is now 160
        $service->checkMatch($m2);

        $this->assertDatabaseHas('suspicious_flags', [
            'game_match_id' => $m2->id,
            'reason' => 'rating_jump',
            'user_id' => $a->id,
        ]);
    }

    public function test_a_normal_result_is_not_flagged(): void
    {
        $a = $this->player();
        $b = $this->player();
        $m = $this->match($this->entry($a), $this->entry($b), 2, 1);
        $this->history($m, $a, $b, 20);

        app(AnomalyDetectionService::class)->checkMatch($m);

        $this->assertDatabaseCount('suspicious_flags', 0);
    }

    public function test_the_same_score_three_times_in_a_row_is_flagged(): void
    {
        $a = $this->player();
        $b = $this->player();
        $eA = $this->entry($a);
        $eB = $this->entry($b);
        $service = app(AnomalyDetectionService::class);

        $m1 = $this->match($eA, $eB, 2, 1);
        $m2 = $this->match($eA, $eB, 2, 1);
        $m3 = $this->match($eA, $eB, 2, 1);

        $service->checkMatch($m1);
        $service->checkMatch($m2);
        $this->assertDatabaseCount('suspicious_flags', 0);

        $service->checkMatch($m3);
        $this->assertDatabaseHas('suspicious_flags', [
            'game_match_id' => $m3->id,
            'reason' => 'repeated_outcome',
            'user_id' => $a->id,
        ]);
    }

    public function test_only_a_moderator_can_review_flags(): void
    {
        $a = $this->player();
        $b = $this->player();
        $eA = $this->entry($a);
        $eB = $this->entry($b);

        $m1 = $this->match($eA, $eB, 2, 1);
        $m2 = $this->match($eA, $eB, 2, 1);
        $m3 = $this->match($eA, $eB, 2, 1);
        app(AnomalyDetectionService::class)->checkMatch($m1);
        app(AnomalyDetectionService::class)->checkMatch($m2);
        app(AnomalyDetectionService::class)->checkMatch($m3);

        $flag = SuspiciousFlag::firstOrFail();

        $this->actingAs($a)->get(route('flags.index'))->assertForbidden();

        $moderator = User::factory()->create(['role' => 'moderator']);

        $this->actingAs($moderator)
            ->post(route('flags.review', $flag), ['decision' => 'dismiss'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('suspicious_flags', [
            'id' => $flag->id,
            'status' => 'dismissed',
            'reviewed_by' => $moderator->id,
        ]);
    }
}