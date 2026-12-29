<?php

namespace Tests\Feature;

use App\Models\BracketRepair;
use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\MatchForfeit;
use App\Models\Tournament;
use App\Models\User;
use App\Services\BracketService;
use App\Services\RepairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class RepairServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $organizer;

    /** Builds a tournament with seeded confirmed entries and generates its bracket. */
    private function makeBracket(string $format, int $players): Tournament
    {
        $this->organizer = User::factory()->create(['role' => 'organizer']);

        $t = Tournament::create([
            'name' => 'Repair Cup', 'game' => 'Chess', 'format' => $format,
            'min_participants' => 2, 'max_participants' => 16, 'best_of' => 1,
            'status' => 'draft', 'organizer_id' => $this->organizer->id,
        ]);
        for ($i = 1; $i <= $players; $i++) {
            Entry::forceCreate([
                'tournament_id' => $t->id,
                'user_id' => User::factory()->create()->id,
                'seed' => $i,
                'status' => Entry::CONFIRMED,
            ]);
        }
        app(BracketService::class)->generate($t);

        return $t->fresh();
    }

    private function bySeed(Tournament $t, int $seed): Entry
    {
        return $t->entries()->where('seed', $seed)->firstOrFail();
    }

    private function unfinishedMatchesOf(Entry $entry): int
    {
        return GameMatch::whereIn('status', ['pending', 'ready', 'conflicting'])
            ->where(function ($q) use ($entry) {
                $q->where('entry1_id', $entry->id)->orWhere('entry2_id', $entry->id);
            })->count();
    }

    public function test_withdrawing_a_player_in_a_ready_match_forfeits_to_the_opponent(): void
    {
        $t = $this->makeBracket('single_elimination', 4);
        $one = $this->bySeed($t, 1);
        $four = $this->bySeed($t, 4);

        $repair = app(RepairService::class)->withdraw($four, $this->organizer, 'Left the event');

        $match = GameMatch::where('tournament_id', $t->id)->where('status', 'completed')->firstOrFail();
        $this->assertSame($one->id, $match->winner_entry_id);
        $this->assertTrue($match->is_forfeit);
        $this->assertSame('withdrawal', $match->forfeit_reason);

        $this->assertSame(Entry::WITHDRAWN, $four->fresh()->status);
        $this->assertSame(1, $repair->matches_forfeited);
        $this->assertSame(1, MatchForfeit::where('game_match_id', $match->id)->count());
        $this->assertSame(1, BracketRepair::count());

        // the opponent was moved on to the final
        $final = GameMatch::find($match->next_match_id);
        $this->assertSame($one->id, $final->{'entry' . $match->next_slot . '_id'});
    }

    public function test_removing_a_player_who_waits_for_an_opponent_empties_the_slot_and_gives_a_bye(): void
    {
        // 5 players: seeds 1, 2 and 3 have byes, only seeds 4 and 5 play in round one
        $t = $this->makeBracket('single_elimination', 5);
        $one = $this->bySeed($t, 1);
        $four = $this->bySeed($t, 4);

        $semi = GameMatch::where('tournament_id', $t->id)->where('status', 'pending')
            ->where(function ($q) use ($one) {
                $q->where('entry1_id', $one->id)->orWhere('entry2_id', $one->id);
            })->firstOrFail();

        $repair = app(RepairService::class)->withdraw($one, $this->organizer);

        $this->assertSame(0, $repair->matches_forfeited);
        $this->assertSame(1, $repair->slots_vacated);
        $semi->refresh();
        $this->assertSame('pending', $semi->status);
        $this->assertSame(0, $this->unfinishedMatchesOf($one));

        // seed 4 now wins the only round-one match and walks through the semifinal on a bye
        $play = GameMatch::where('tournament_id', $t->id)->where('status', 'ready')
            ->where(function ($q) use ($four) {
                $q->where('entry1_id', $four->id)->orWhere('entry2_id', $four->id);
            })->firstOrFail();
        app(BracketService::class)->advanceWinner($play, $four->id);

        $semi->refresh();
        $this->assertSame('bye', $semi->status);
        $this->assertSame($four->id, $semi->winner_entry_id);
    }

    public function test_double_elimination_removes_the_entry_from_the_losers_bracket_too(): void
    {
        $t = $this->makeBracket('double_elimination', 4);
        $four = $this->bySeed($t, 4);

        $repair = app(RepairService::class)->withdraw($four, $this->organizer);

        $this->assertSame(1, $repair->matches_forfeited);
        $this->assertGreaterThanOrEqual(1, $repair->slots_vacated);
        $this->assertSame(0, $this->unfinishedMatchesOf($four));
    }

    public function test_disqualify_stores_the_reason_and_status(): void
    {
        $t = $this->makeBracket('single_elimination', 4);
        $three = $this->bySeed($t, 3);

        $repair = app(RepairService::class)->disqualify($three, $this->organizer, 'Used a banned tool');

        $three->refresh();
        $this->assertSame(Entry::DISQUALIFIED, $three->status);
        $this->assertStringContainsString('Used a banned tool', $three->status_reason);
        $this->assertSame('disqualified', $repair->action);
        $this->assertSame(0, $this->unfinishedMatchesOf($three));
    }

    public function test_disqualify_needs_a_reason(): void
    {
        $t = $this->makeBracket('single_elimination', 4);

        $this->expectException(InvalidArgumentException::class);
        app(RepairService::class)->disqualify($this->bySeed($t, 2), $this->organizer, '   ');
    }

    public function test_removing_the_same_entry_twice_is_refused(): void
    {
        $t = $this->makeBracket('single_elimination', 4);
        $four = $this->bySeed($t, 4);
        $service = app(RepairService::class);

        $service->withdraw($four, $this->organizer);

        try {
            $service->withdraw($four, $this->organizer);
            $this->fail('The second removal should have been refused.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(1, BracketRepair::count());
            $this->assertSame(1, MatchForfeit::count());
        }
    }

    public function test_an_entry_that_is_already_out_leaves_the_bracket_alone(): void
    {
        $t = $this->makeBracket('single_elimination', 4);
        $one = $this->bySeed($t, 1);
        $four = $this->bySeed($t, 4);

        $match = GameMatch::where('tournament_id', $t->id)->where('status', 'ready')
            ->where('entry1_id', $one->id)->firstOrFail();
        app(BracketService::class)->advanceWinner($match, $one->id);

        $repair = app(RepairService::class)->withdraw($four, $this->organizer);

        $this->assertSame(0, $repair->matches_forfeited);
        $this->assertSame(0, $repair->slots_vacated);
        $this->assertSame(Entry::WITHDRAWN, $four->fresh()->status);
    }

    public function test_a_waitlisted_entry_is_removed_without_touching_matches(): void
    {
        $t = $this->makeBracket('single_elimination', 4);
        $waiting = Entry::forceCreate([
            'tournament_id' => $t->id,
            'user_id' => User::factory()->create()->id,
            'status' => Entry::WAITLISTED,
        ]);
        $before = GameMatch::where('tournament_id', $t->id)->pluck('status', 'id')->all();

        $repair = app(RepairService::class)->withdraw($waiting, $this->organizer);

        $this->assertSame(0, $repair->matches_forfeited);
        $this->assertSame(Entry::WITHDRAWN, $waiting->fresh()->status);
        $this->assertSame($before, GameMatch::where('tournament_id', $t->id)->pluck('status', 'id')->all());
    }

    public function test_a_match_with_a_conflicting_result_is_overtaken_by_the_removal(): void
    {
        $t = $this->makeBracket('single_elimination', 4);
        $one = $this->bySeed($t, 1);
        $four = $this->bySeed($t, 4);

        $match = GameMatch::where('tournament_id', $t->id)->where('status', 'ready')
            ->where('entry1_id', $one->id)->firstOrFail();
        $match->update(['status' => 'conflicting']);

        app(RepairService::class)->disqualify($four, $this->organizer, 'Cheating');

        $match->refresh();
        $this->assertSame('completed', $match->status);
        $this->assertSame($one->id, $match->winner_entry_id);
    }

    public function test_a_finished_tournament_cannot_be_repaired(): void
    {
        $t = $this->makeBracket('single_elimination', 4);
        $t->update(['status' => 'archived']);

        $this->expectException(InvalidArgumentException::class);
        app(RepairService::class)->withdraw($this->bySeed($t, 2), $this->organizer);
    }

    public function test_only_the_organizer_or_a_moderator_may_repair(): void
    {
        $t = $this->makeBracket('single_elimination', 4);
        $service = app(RepairService::class);

        $stranger = User::factory()->create(['role' => 'player']);
        try {
            $service->withdraw($this->bySeed($t, 2), $stranger);
            $this->fail('A stranger should not be allowed to remove entries.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(Entry::CONFIRMED, $this->bySeed($t, 2)->status);
        }

        $moderator = User::factory()->create(['role' => 'moderator']);
        $service->withdraw($this->bySeed($t, 2), $moderator);
        $this->assertSame(Entry::WITHDRAWN, $this->bySeed($t, 2)->status);
    }
}
