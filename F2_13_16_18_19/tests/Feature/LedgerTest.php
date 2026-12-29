<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\LedgerEntry;
use App\Models\Tournament;
use App\Models\User;
use App\Services\LedgerService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * F18 Prize and Points Ledger. Tournament has no factory in this project, so it is built with
 * forceCreate (same approach as EntryServiceTest).
 */
class LedgerTest extends TestCase
{
    use RefreshDatabase;

    private LedgerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->service = app(LedgerService::class);
    }

    private function organizer(): User
    {
        return User::factory()->create(['role' => 'organizer']);
    }

    /** @return array{0: Tournament, 1: User, 2: int[]} tournament, organizer, entry ids */
    private function completedTournament(int $entries = 3, string $status = 'completed'): array
    {
        $organizer = $this->organizer();
        $tournament = Tournament::forceCreate([
            'name'         => 'Cup',
            'status'       => $status,
            'organizer_id' => $organizer->id,
        ]);

        $ids = [];
        for ($i = 0; $i < $entries; $i++) {
            $ids[] = Entry::create([
                'tournament_id' => $tournament->id,
                'user_id'       => User::factory()->create()->id,
                'status'        => Entry::CONFIRMED,
            ])->id;
        }

        return [$tournament, $organizer, $ids];
    }

    private function configured(Tournament $tournament, int $pool = 1000, array $pcts = [50, 30, 20]): void
    {
        $this->service->configure($tournament, $pool, 'prize', $pcts);
    }

    // ------------------------------------------------------------ formula

    public function test_shares_always_sum_to_pool_even_with_awkward_numbers(): void
    {
        foreach ([[1001, 3], [7, 3], [1, 3], [999999, 2], [100, 1]] as [$pool, $n]) {
            $shares = $this->service->calculateShares($pool, [50, 30, 20], $n);
            $this->assertSame($pool, array_sum($shares), "pool {$pool} with {$n} participants");
        }
    }

    public function test_first_place_absorbs_the_rounding_remainder(): void
    {
        $this->assertSame([501, 300, 200], $this->service->calculateShares(1001, [50, 30, 20], 3));
    }

    public function test_fewer_participants_than_percentages_rescales(): void
    {
        $this->assertSame([625, 375], $this->service->calculateShares(1000, [50, 30, 20], 2));
    }

    // ------------------------------------------------------------ distribute

    public function test_distribute_writes_rows_matching_the_pool_and_locks_the_ledger(): void
    {
        [$tournament, , $ids] = $this->completedTournament();
        $this->configured($tournament, 1000);

        $rows = $this->service->distribute($tournament, $ids);

        $this->assertCount(3, $rows);
        $this->assertSame(1000, $this->service->total($tournament));
        $this->assertTrue($this->service->settingsFor($tournament)->isFinalized());
        $this->assertSame($ids[0], $rows->firstWhere('placement', 1)->entry_id);
        $this->assertSame(500, $rows->firstWhere('placement', 1)->amount);
    }

    public function test_cannot_distribute_twice(): void
    {
        [$tournament, , $ids] = $this->completedTournament();
        $this->configured($tournament);
        $this->service->distribute($tournament, $ids);

        $this->expectException(DomainException::class);
        $this->service->distribute($tournament, $ids);
    }

    public function test_cannot_distribute_before_completion(): void
    {
        [$tournament, , $ids] = $this->completedTournament(3, 'running');
        $this->configured($tournament);

        $this->expectException(DomainException::class);
        $this->service->distribute($tournament, $ids);
    }

    public function test_cannot_distribute_without_configuring(): void
    {
        [$tournament, , $ids] = $this->completedTournament();

        $this->expectException(DomainException::class);
        $this->service->distribute($tournament, $ids);
    }

    public function test_rejects_an_entry_from_another_tournament(): void
    {
        [$tournament, , $ids] = $this->completedTournament();
        [, , $foreignIds] = $this->completedTournament(1);
        $this->configured($tournament);
        $ids[1] = $foreignIds[0];

        $this->expectException(DomainException::class);
        $this->service->distribute($tournament, $ids);
    }

    public function test_rejects_a_withdrawn_entry(): void
    {
        [$tournament, , $ids] = $this->completedTournament();
        $this->configured($tournament);
        Entry::whereKey($ids[1])->update(['status' => Entry::WITHDRAWN]);

        $this->expectException(DomainException::class);
        $this->service->distribute($tournament, $ids);
    }

    public function test_failed_distribution_saves_nothing(): void
    {
        [$tournament, , $ids] = $this->completedTournament();
        $this->configured($tournament);
        Entry::whereKey($ids[2])->update(['status' => Entry::WITHDRAWN]);

        try {
            $this->service->distribute($tournament, $ids);
        } catch (DomainException) {
        }

        $this->assertSame(0, LedgerEntry::count());
        $this->assertFalse($this->service->settingsFor($tournament)->isFinalized());
    }

    public function test_ledger_entries_are_immutable(): void
    {
        [$tournament, , $ids] = $this->completedTournament();
        $this->configured($tournament);
        $row = $this->service->distribute($tournament, $ids)->first();

        try {
            $row->update(['amount' => 1]);
            $this->fail('Update should have thrown.');
        } catch (LogicException) {
            $this->assertNotSame(1, $row->fresh()->amount);
        }

        $this->expectException(LogicException::class);
        $row->delete();
    }

    // ------------------------------------------------------------ configure

    public function test_configure_rejects_percentages_not_totalling_100(): void
    {
        [$tournament] = $this->completedTournament();

        $this->expectException(DomainException::class);
        $this->service->configure($tournament, 1000, 'prize', [50, 30, 10]);
    }

    public function test_configure_is_locked_after_distribution(): void
    {
        [$tournament, , $ids] = $this->completedTournament();
        $this->configured($tournament);
        $this->service->distribute($tournament, $ids);

        $this->expectException(DomainException::class);
        $this->service->configure($tournament, 5000, 'prize', [100]);
    }

    // ------------------------------------------------------------ HTTP

    public function test_organizer_can_configure_and_distribute_through_the_pages(): void
    {
        [$tournament, $organizer, $ids] = $this->completedTournament();

        $this->actingAs($organizer)->post(route('ledger.configure', $tournament), [
            'prize_pool' => 1000, 'prize_type' => 'points', 'percentages_text' => '50, 30, 20',
        ])->assertRedirect(route('ledger.show', $tournament));

        $this->actingAs($organizer)->post(route('ledger.distribute', $tournament), [
            'placements' => [1 => $ids[0], 2 => $ids[1], 3 => $ids[2]],
        ])->assertRedirect(route('ledger.show', $tournament));

        $this->assertSame(1000, $this->service->total($tournament));
        $this->actingAs($organizer)->get(route('ledger.show', $tournament))->assertOk()->assertSee('Locked');
    }

    public function test_bad_percentages_return_a_validation_error(): void
    {
        [$tournament, $organizer] = $this->completedTournament();

        $this->actingAs($organizer)->post(route('ledger.configure', $tournament), [
            'prize_pool' => 1000, 'prize_type' => 'points', 'percentages_text' => '50, 30, 10',
        ])->assertSessionHasErrors('percentages');
    }

    public function test_same_participant_in_two_places_is_rejected(): void
    {
        [$tournament, $organizer, $ids] = $this->completedTournament();
        $this->configured($tournament);

        $this->actingAs($organizer)->post(route('ledger.distribute', $tournament), [
            'placements' => [1 => $ids[0], 2 => $ids[0]],
        ])->assertSessionHasErrors('placements');

        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_players_can_view_but_not_change_the_ledger(): void
    {
        [$tournament, , $ids] = $this->completedTournament();
        $player = User::factory()->create(['role' => 'player']);

        $this->actingAs($player)->get(route('ledger.show', $tournament))->assertOk();
        $this->actingAs($player)->post(route('ledger.distribute', $tournament), ['placements' => [1 => $ids[0]]])->assertForbidden();
        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_another_organizer_cannot_distribute(): void
    {
        [$tournament, , $ids] = $this->completedTournament();
        $this->configured($tournament);

        $this->actingAs($this->organizer())
            ->post(route('ledger.distribute', $tournament), ['placements' => [1 => $ids[0]]])
            ->assertForbidden();

        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_guest_is_redirected_to_login(): void
    {
        [$tournament] = $this->completedTournament();

        $this->get(route('ledger.show', $tournament))->assertRedirect(route('login'));
    }
}
