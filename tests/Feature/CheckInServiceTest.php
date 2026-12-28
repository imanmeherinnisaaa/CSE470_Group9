<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\MatchForfeit;
use App\Models\Tournament;
use App\Models\User;
use App\Services\BracketService;
use App\Services\CheckInService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class CheckInServiceTest extends TestCase
{
    use RefreshDatabase;

    /** 4-player single elimination; returns the tournament and its first ready match with an open deadline. */
    private function makeBracket(): array
    {
        $t = Tournament::create([
            'name' => 'Check-in Cup', 'game' => 'Chess', 'format' => 'single_elimination',
            'min_participants' => 2, 'max_participants' => 16, 'best_of' => 1,
            'status' => 'draft', 'organizer_id' => User::factory()->create()->id,
        ]);
        for ($i = 1; $i <= 4; $i++) {
            Entry::forceCreate([
                'tournament_id' => $t->id,
                'user_id' => User::factory()->create()->id,
                'seed' => $i,
                'status' => Entry::CONFIRMED,
            ]);
        }
        app(BracketService::class)->generate($t);

        $match = $t->matches()->where('status', 'ready')->orderBy('match_number')->firstOrFail();
        $match->update(['check_in_deadline' => now()->addMinutes(10)]);

        return [$t, $match->fresh()];
    }

    public function test_open_check_in_sets_a_deadline_on_every_ready_match(): void
    {
        [$t] = $this->makeBracket();
        $t->matches()->update(['check_in_deadline' => null]);

        $count = app(CheckInService::class)->openCheckIn($t, now()->addMinutes(5));

        $this->assertSame(2, $count); // seed 1 v 4 and seed 2 v 3
    }

    public function test_no_show_forfeits_to_the_checked_in_player_and_advances_them(): void
    {
        [$t, $match] = $this->makeBracket();
        $service = app(CheckInService::class);

        $present = $match->entry1;
        $service->checkIn($match, $present, $present->user);

        $this->travel(11)->minutes();
        $this->assertSame(1, $service->processExpired());

        $match->refresh();
        $this->assertSame('completed', $match->status);
        $this->assertSame($present->id, $match->winner_entry_id);
        $this->assertTrue($match->is_forfeit);
        $this->assertSame('no_show', $match->forfeit_reason);
        $this->assertSame(1, MatchForfeit::where('game_match_id', $match->id)->count());

        $next = GameMatch::find($match->next_match_id);
        $this->assertSame($present->id, $next->{'entry' . $match->next_slot . '_id'});
    }

    public function test_processing_twice_does_not_forfeit_or_log_twice(): void
    {
        [$t, $match] = $this->makeBracket();
        $service = app(CheckInService::class);
        $service->checkIn($match, $match->entry1, $match->entry1->user);

        $this->travel(11)->minutes();
        $this->assertSame(1, $service->processExpired());
        $this->assertSame(0, $service->processExpired());
        $this->assertSame(1, MatchForfeit::count());
    }

    public function test_both_players_checked_in_means_no_forfeit(): void
    {
        [$t, $match] = $this->makeBracket();
        $service = app(CheckInService::class);
        $service->checkIn($match, $match->entry1, $match->entry1->user);
        $service->checkIn($match, $match->entry2, $match->entry2->user);

        $this->travel(11)->minutes();
        $this->assertSame(0, $service->processExpired());
        $this->assertSame('ready', $match->fresh()->status);
    }

    public function test_double_no_show_is_flagged_and_not_decided(): void
    {
        [$t, $match] = $this->makeBracket();
        $service = app(CheckInService::class);

        $this->travel(11)->minutes();
        $this->assertSame(1, $service->processExpired());
        $this->assertSame(0, $service->processExpired());

        $match->refresh();
        $this->assertSame('ready', $match->status);
        $this->assertNull($match->winner_entry_id);
        $this->assertSame('double_no_show', $match->forfeit_reason);
        $this->assertSame(1, MatchForfeit::where('reason', 'double_no_show')->count());
    }

    public function test_cannot_check_in_after_the_deadline(): void
    {
        [$t, $match] = $this->makeBracket();

        $this->travel(11)->minutes();
        $this->expectException(InvalidArgumentException::class);
        app(CheckInService::class)->checkIn($match, $match->entry1, $match->entry1->user);
    }

    public function test_someone_else_cannot_check_in_for_a_player(): void
    {
        [$t, $match] = $this->makeBracket();

        $this->expectException(InvalidArgumentException::class);
        app(CheckInService::class)->checkIn($match, $match->entry1, User::factory()->create());
    }

    public function test_organizer_forfeit_gives_the_win_to_the_opponent(): void
    {
        [$t, $match] = $this->makeBracket();

        app(CheckInService::class)->organizerForfeit($match, $match->entry1_id);

        $match->refresh();
        $this->assertSame($match->entry2_id, $match->winner_entry_id);
        $this->assertSame('organizer', $match->forfeit_reason);
    }

    public function test_close_now_processes_forfeits_immediately(): void
    {
        [$t, $match] = $this->makeBracket();
        $service = app(CheckInService::class);
        $service->checkIn($match, $match->entry1, $match->entry1->user);

        $this->assertSame(1, $service->closeNow($t));
        $this->assertSame($match->entry1_id, $match->fresh()->winner_entry_id);
    }
}
