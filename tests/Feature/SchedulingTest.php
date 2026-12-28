<?php

namespace Tests\Feature;

use App\Models\Availability;
use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\Round;
use App\Models\Station;
use App\Models\TimeSlot;
use App\Models\Tournament;
use App\Models\User;
use App\Services\SchedulingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SchedulingTest extends TestCase
{
    use RefreshDatabase;

    private string $date;
    private Tournament $tournament;
    private Round $round;
    private Station $station;

    protected function setUp(): void
    {
        parent::setUp();

        $this->date = now()->addDay()->toDateString();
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

        $this->station = Station::forceCreate([
            'tournament_id' => $this->tournament->id,
            'name' => 'PC 1',
            'is_active' => true,
        ]);
    }

    private function player(): Entry
    {
        $user = User::factory()->create(['role' => 'player']);

        return Entry::forceCreate([
            'tournament_id' => $this->tournament->id,
            'user_id' => $user->id,
            'status' => Entry::CONFIRMED,
            'entered_at' => now(),
        ]);
    }

    private function match(Entry $a, Entry $b, int $number): GameMatch
    {
        return GameMatch::forceCreate([
            'tournament_id' => $this->tournament->id,
            'round_id' => $this->round->id,
            'match_number' => $number,
            'bracket' => 'winners',
            'position' => $number - 1,
            'entry1_id' => $a->id,
            'entry2_id' => $b->id,
            'status' => 'ready',
        ]);
    }

    private function slot(string $start, string $end, ?Station $station = null): TimeSlot
    {
        return TimeSlot::forceCreate([
            'tournament_id' => $this->tournament->id,
            'station_id' => ($station ?? $this->station)->id,
            'slot_date' => $this->date,
            'start_time' => $start,
            'end_time' => $end,
        ]);
    }

    private function makeAvailable(Entry $entry, string $start, string $end): void
    {
        Availability::create([
            'user_id' => $entry->user_id,
            'tournament_id' => $this->tournament->id,
            'available_date' => $this->date,
            'start_time' => $start,
            'end_time' => $end,
        ]);
    }

    public function test_match_is_scheduled_when_both_players_are_free(): void
    {
        $a = $this->player();
        $b = $this->player();
        $this->makeAvailable($a, '09:00', '12:00');
        $this->makeAvailable($b, '09:00', '12:00');

        $match = $this->match($a, $b, 1);
        $slot = $this->slot('10:00', '11:00');

        app(SchedulingService::class)->assignMatch($match, $slot);

        $this->assertSame($slot->id, $match->fresh()->time_slot_id);
    }

    public function test_match_is_rejected_when_a_player_is_not_available(): void
    {
        $a = $this->player();
        $b = $this->player();
        $this->makeAvailable($a, '09:00', '12:00'); // $b has no availability

        $this->expectException(ValidationException::class);
        app(SchedulingService::class)->assignMatch($this->match($a, $b, 1), $this->slot('10:00', '11:00'));
    }

    public function test_one_station_cannot_be_double_booked(): void
    {
        $a = $this->player();
        $b = $this->player();
        $c = $this->player();
        $d = $this->player();
        foreach ([$a, $b, $c, $d] as $entry) {
            $this->makeAvailable($entry, '09:00', '12:00');
        }

        $service = app(SchedulingService::class);
        $service->assignMatch($this->match($a, $b, 1), $this->slot('10:00', '11:00'));

        $this->expectException(ValidationException::class);
        $service->assignMatch($this->match($c, $d, 2), $this->slot('10:30', '11:30'));
    }

    public function test_a_player_cannot_play_two_matches_at_the_same_time(): void
    {
        $a = $this->player();
        $b = $this->player();
        $c = $this->player();
        $otherStation = Station::forceCreate([
            'tournament_id' => $this->tournament->id,
            'name' => 'PC 2',
            'is_active' => true,
        ]);
        foreach ([$a, $b, $c] as $entry) {
            $this->makeAvailable($entry, '09:00', '12:00');
        }

        $service = app(SchedulingService::class);
        $service->assignMatch($this->match($a, $b, 1), $this->slot('10:00', '11:00'));

        $this->expectException(ValidationException::class);
        $service->assignMatch(
            $this->match($a, $c, 2),
            $this->slot('10:30', '11:30', $otherStation)
        );
    }

    public function test_a_played_match_cannot_be_scheduled(): void
    {
        $a = $this->player();
        $b = $this->player();
        $this->makeAvailable($a, '09:00', '12:00');
        $this->makeAvailable($b, '09:00', '12:00');

        $match = $this->match($a, $b, 1);
        $match->update(['status' => 'completed']);

        $this->expectException(ValidationException::class);
        app(SchedulingService::class)->assignMatch($match, $this->slot('10:00', '11:00'));
    }
}