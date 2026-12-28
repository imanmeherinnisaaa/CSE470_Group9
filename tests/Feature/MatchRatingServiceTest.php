<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\Tournament;
use App\Models\User;
use App\Services\BracketService;
use App\Services\MatchRatingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MatchRatingServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeMatch(): GameMatch
    {
        $organizer = User::factory()->create();

        $t = Tournament::create([
            'name' => 'Rating Test Cup',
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
            $user->rating = 1000;
            $user->save();

            Entry::forceCreate([
                'tournament_id' => $t->id,
                'user_id' => $user->id,
                'seed' => $i,
                'status' => Entry::CONFIRMED,
            ]);
        }

        app(BracketService::class)->generate($t);

        return $t->matches()->where('status', 'ready')->firstOrFail();
    }

    private function completeMatch(GameMatch $match): void
    {
        $match->update([
            'score1' => 2,
            'score2' => 1,
        ]);

        app(BracketService::class)->advanceWinner(
            $match->fresh(),
            $match->entry1_id
        );
    }

    public function test_confirmed_match_updates_both_ratings(): void
    {
        $match = $this->makeMatch();
        $this->completeMatch($match);

        app(MatchRatingService::class)->apply($match->fresh());

        $this->assertSame(1016, (int) $match->entry1->user->fresh()->rating);
        $this->assertSame(984, (int) $match->entry2->user->fresh()->rating);

        $this->assertDatabaseHas('match_rating_history', [
            'game_match_id' => $match->id,
            'change1' => 16,
            'change2' => -16,
        ]);
    }

    public function test_same_match_cannot_be_rated_twice(): void
    {
        $match = $this->makeMatch();
        $this->completeMatch($match);

        $service = app(MatchRatingService::class);
        $service->apply($match->fresh());
        $service->apply($match->fresh());

        $this->assertSame(1016, (int) $match->entry1->user->fresh()->rating);
        $this->assertSame(984, (int) $match->entry2->user->fresh()->rating);

        $this->assertSame(
            1,
            DB::table('match_rating_history')
                ->where('game_match_id', $match->id)
                ->count()
        );
    }

    public function test_forfeit_does_not_change_ratings(): void
    {
        $match = $this->makeMatch();
        $this->completeMatch($match);

        $match->update(['is_forfeit' => true]);

        app(MatchRatingService::class)->apply($match->fresh());

        $this->assertSame(1000, (int) $match->entry1->user->fresh()->rating);
        $this->assertSame(1000, (int) $match->entry2->user->fresh()->rating);
        $this->assertDatabaseCount('match_rating_history', 0);
    }

    public function test_bye_does_not_change_ratings(): void
    {
        $match = $this->makeMatch();
        $this->completeMatch($match);

        $match->update(['is_bye' => true]);

        app(MatchRatingService::class)->apply($match->fresh());

        $this->assertSame(1000, (int) $match->entry1->user->fresh()->rating);
        $this->assertSame(1000, (int) $match->entry2->user->fresh()->rating);
        $this->assertDatabaseCount('match_rating_history', 0);
    }

    public function test_uncompleted_match_does_not_change_ratings(): void
    {
        $match = $this->makeMatch();

        app(MatchRatingService::class)->apply($match->fresh());

        $this->assertSame(1000, (int) $match->entry1->user->fresh()->rating);
        $this->assertSame(1000, (int) $match->entry2->user->fresh()->rating);
        $this->assertDatabaseCount('match_rating_history', 0);
    }
}