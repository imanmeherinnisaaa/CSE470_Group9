<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\Tournament;
use App\Models\TournamentReport;
use App\Models\User;
use App\Services\BracketService;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class ReportServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $organizer;

    private function makeBracket(string $format = 'single_elimination', int $players = 4): Tournament
    {
        $this->organizer = User::factory()->create(['role' => 'organizer']);

        $t = Tournament::create([
            'name' => 'Report Cup', 'game' => 'Chess', 'format' => $format,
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

    /** Plays the ready match between two seeds; the winner takes it 2-1. */
    private function play(Tournament $t, int $winnerSeed, int $loserSeed): GameMatch
    {
        $w = $this->bySeed($t, $winnerSeed);
        $l = $this->bySeed($t, $loserSeed);

        $match = GameMatch::where('tournament_id', $t->id)
            ->where('status', 'ready')
            ->where(function ($q) use ($w, $l) {
                $q->where(fn ($x) => $x->where('entry1_id', $w->id)->where('entry2_id', $l->id))
                  ->orWhere(fn ($x) => $x->where('entry1_id', $l->id)->where('entry2_id', $w->id));
            })->firstOrFail();

        $winnerIsFirst = (int) $match->entry1_id === $w->id;
        $match->update([
            'score1' => $winnerIsFirst ? 2 : 1,
            'score2' => $winnerIsFirst ? 1 : 2,
        ]);

        app(BracketService::class)->advanceWinner($match->fresh(), $w->id);

        return $match->fresh();
    }

    /** Seed 1 beats 4, seed 3 upsets seed 2, seed 1 beats 3 in the final. */
    private function finishFourPlayerEvent(): Tournament
    {
        $t = $this->makeBracket();
        $this->play($t, 1, 4);
        $this->play($t, 3, 2);
        $this->play($t, 1, 3);

        return $t->fresh();
    }

    public function test_an_unfinished_tournament_cannot_get_a_report(): void
    {
        $t = $this->makeBracket();

        $this->assertFalse(app(ReportService::class)->isFinished($t));

        $this->expectException(InvalidArgumentException::class);
        app(ReportService::class)->generate($t);
    }

    public function test_report_names_the_champion_and_their_path(): void
    {
        $t = $this->finishFourPlayerEvent();

        $report = app(ReportService::class)->generate($t);

        $champion = $this->bySeed($t, 1);
        $this->assertSame($champion->id, $report->champion_entry_id);
        $this->assertSame($champion->display_name, $report->champion_name);
        $this->assertCount(2, $report->champion_path);
        $this->assertSame('Won', $report->champion_path[0]['result']);
        $this->assertSame($this->bySeed($t, 3)->display_name, $report->champion_path[1]['opponent']);
        $this->assertSame('completed', $t->fresh()->status);
    }

    public function test_report_lists_upsets_by_the_lower_seed(): void
    {
        $t = $this->finishFourPlayerEvent();

        $report = app(ReportService::class)->generate($t);

        // Only seed 3 beating seed 2 is an upset.
        $this->assertSame(1, $report->upset_count);
        $this->assertSame(3, $report->upsets[0]['winner_seed']);
        $this->assertSame(2, $report->upsets[0]['loser_seed']);
        $this->assertSame(1, $report->upsets[0]['gap']);
    }

    public function test_forfeits_are_not_counted_as_upsets(): void
    {
        $t = $this->makeBracket();
        $this->play($t, 1, 4);
        $m = $this->play($t, 3, 2);
        $m->update(['is_forfeit' => true, 'forfeit_reason' => 'no_show']);
        $this->play($t, 1, 3);

        $report = app(ReportService::class)->generate($t->fresh());

        $this->assertSame(0, $report->upset_count);
    }

    public function test_no_show_rate_is_share_of_played_matches(): void
    {
        $t = $this->makeBracket();
        $this->play($t, 1, 4);
        $m = $this->play($t, 2, 3);
        $m->update(['is_forfeit' => true, 'forfeit_reason' => 'no_show']);
        $this->play($t, 1, 2);

        $report = app(ReportService::class)->generate($t->fresh());

        $this->assertSame(3, $report->total_matches);
        $this->assertSame(1, $report->no_show_count);
        $this->assertSame(1, $report->forfeit_count);
        $this->assertEquals(33.33, $report->no_show_rate);
    }

    public function test_average_duration_uses_check_in_times_and_skips_untimed_matches(): void
    {
        $t = $this->makeBracket();
        $first = $this->play($t, 1, 4);
        $this->play($t, 2, 3);
        $this->play($t, 1, 2);

        $done = now()->startOfMinute();
        $first->update([
            'completed_at' => $done,
            'entry1_checked_in_at' => $done->copy()->subMinutes(30),
            'entry2_checked_in_at' => $done->copy()->subMinutes(40),
        ]);

        $report = app(ReportService::class)->generate($t->fresh());

        // The start is the later check-in, so 30 minutes. The other two matches have no start time.
        $this->assertSame(1, $report->duration_sample);
        $this->assertEquals(30.0, $report->average_match_minutes);
    }

    public function test_average_duration_is_null_when_no_match_has_a_start_time(): void
    {
        $t = $this->finishFourPlayerEvent();

        $report = app(ReportService::class)->generate($t);

        $this->assertNull($report->average_match_minutes);
        $this->assertSame(0, $report->duration_sample);
    }

    public function test_regenerating_updates_the_same_report(): void
    {
        $t = $this->finishFourPlayerEvent();

        app(ReportService::class)->generate($t);
        app(ReportService::class)->generate($t->fresh());

        $this->assertSame(1, TournamentReport::where('tournament_id', $t->id)->count());
    }

    public function test_archiving_locks_the_tournament_and_its_matches(): void
    {
        $t = $this->finishFourPlayerEvent();

        $report = app(ReportService::class)->archive($t, $this->organizer);

        $this->assertNotNull($report->archived_at);
        $this->assertSame('archived', $t->fresh()->status);

        $match = GameMatch::where('tournament_id', $t->id)->first();

        try {
            $match->update(['score1' => 9]);
            $this->fail('A match of an archived tournament must not be editable.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('read-only', $e->getMessage());
        }

        $this->expectException(RuntimeException::class);
        $t->fresh()->update(['name' => 'Renamed']);
    }

    public function test_an_archived_tournament_cannot_be_deleted(): void
    {
        $t = $this->finishFourPlayerEvent();
        app(ReportService::class)->archive($t, $this->organizer);

        $this->expectException(RuntimeException::class);
        $t->fresh()->delete();
    }

    public function test_archiving_twice_changes_nothing(): void
    {
        $t = $this->finishFourPlayerEvent();

        $first = app(ReportService::class)->archive($t, $this->organizer);
        $second = app(ReportService::class)->archive($t->fresh(), $this->organizer);

        $this->assertEquals($first->archived_at, $second->archived_at);
        $this->assertSame(1, TournamentReport::count());
    }

    public function test_an_unfinished_tournament_cannot_be_archived(): void
    {
        $t = $this->makeBracket();

        $this->expectException(InvalidArgumentException::class);
        app(ReportService::class)->archive($t, $this->organizer);
    }

    public function test_only_the_owning_organizer_may_archive(): void
    {
        $t = $this->finishFourPlayerEvent();
        $other = User::factory()->create(['role' => 'organizer']);

        $this->assertFalse(app(ReportService::class)->mayManage($other, $t));
        $this->assertFalse(app(ReportService::class)->mayManage(User::factory()->create(['role' => 'player']), $t));

        $this->expectException(InvalidArgumentException::class);
        app(ReportService::class)->archive($t, $other);
    }

    public function test_double_elimination_champion_comes_from_the_grand_final(): void
    {
        $t = $this->makeBracket('double_elimination', 4);

        // Play every ready match; the better seed always wins, until nothing is left to play.
        for ($i = 0; $i < 30; $i++) {
            $m = GameMatch::where('tournament_id', $t->id)->where('status', 'ready')->orderBy('id')->first();
            if (! $m) {
                break;
            }
            $a = Entry::find($m->entry1_id);
            $b = Entry::find($m->entry2_id);
            $this->play($t, min($a->seed, $b->seed), max($a->seed, $b->seed));
        }

        $this->assertTrue(app(ReportService::class)->isFinished($t->fresh()));

        $report = app(ReportService::class)->generate($t->fresh());

        $this->assertSame($this->bySeed($t, 1)->id, $report->champion_entry_id);
    }

    public function test_players_see_a_report_only_after_it_exists(): void
    {
        $this->withoutVite();
        $t = $this->finishFourPlayerEvent();
        $player = User::factory()->create(['role' => 'player']);

        $this->actingAs($player)->get(route('report.show', $t))->assertNotFound();

        app(ReportService::class)->generate($t);

        $this->actingAs($player)->get(route('report.show', $t))
            ->assertOk()
            ->assertSee($this->bySeed($t, 1)->display_name);
    }

    public function test_only_the_owner_can_generate_and_archive_over_http(): void
    {
        $this->withoutVite();
        $t = $this->finishFourPlayerEvent();
        $player = User::factory()->create(['role' => 'player']);

        $this->actingAs($player)->post(route('report.generate', $t))->assertForbidden();
        $this->actingAs($player)->post(route('report.archive', $t))->assertForbidden();

        $this->actingAs($this->organizer)->post(route('report.generate', $t))
            ->assertRedirect(route('report.show', $t));
        $this->assertSame(1, TournamentReport::count());

        $this->actingAs($this->organizer)->post(route('report.archive', $t))
            ->assertRedirect(route('report.show', $t));
        $this->assertSame('archived', $t->fresh()->status);
    }
}
