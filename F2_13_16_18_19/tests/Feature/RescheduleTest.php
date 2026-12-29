<?php

namespace Tests\Feature;

use App\Models\Availability;
use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\RescheduleProposal;
use App\Models\RescheduleSetting;
use App\Models\Round;
use App\Models\Station;
use App\Models\TimeSlot;
use App\Models\Tournament;
use App\Models\User;
use App\Services\RescheduleService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** F19 Reschedule Negotiation. */
class RescheduleTest extends TestCase
{
    use RefreshDatabase;

    private RescheduleService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfDay()->addHours(8));
        $this->withoutVite();
        $this->service = app(RescheduleService::class);
    }

    /** @return array{0: GameMatch, 1: User, 2: User, 3: Tournament} */
    private function makeMatch(array $limits = [], array $tournament = []): array
    {
        $organizer = User::factory()->create(['role' => 'organizer']);
        $t = Tournament::forceCreate($tournament + ['name' => 'Cup', 'status' => 'running', 'organizer_id' => $organizer->id]);
        RescheduleSetting::create($limits + ['tournament_id' => $t->id, 'max_proposals' => 3, 'response_hours' => 24, 'min_notice_hours' => 2]);

        $a = User::factory()->create();
        $b = User::factory()->create();
        $ea = Entry::create(['tournament_id' => $t->id, 'user_id' => $a->id, 'status' => Entry::CONFIRMED]);
        $eb = Entry::create(['tournament_id' => $t->id, 'user_id' => $b->id, 'status' => Entry::CONFIRMED]);

        $round = Round::forceCreate(['tournament_id' => $t->id, 'number' => 1, 'name' => 'Round 1']);
        $station = Station::create(['tournament_id' => $t->id, 'name' => 'PC 1']);
        foreach ([$a, $b] as $player) {
            foreach (range(1, 10) as $day) {
                Availability::create([
                    'user_id' => $player->id, 'tournament_id' => $t->id,
                    'available_date' => now()->addDays($day)->toDateString(),
                    'start_time' => '09:00:00', 'end_time' => '23:00:00',
                ]);
            }
        }

        $match = GameMatch::forceCreate([
            'tournament_id' => $t->id,
            'round_id'      => $round->id,
            'match_number'  => 1,
            'entry1_id'     => $ea->id,
            'entry2_id'     => $eb->id,
            'status'        => 'ready',
            'time_slot_id'  => $this->slot($station, 3)->id,
        ]);

        return [$match, $a, $b, $t];
    }

    private function slot(Station $station, int $days, string $from = '18:00:00', string $to = '19:00:00'): TimeSlot
    {
        return TimeSlot::create([
            'tournament_id' => $station->tournament_id, 'station_id' => $station->id,
            'slot_date' => now()->addDays($days)->toDateString(),
            'start_time' => $from, 'end_time' => $to,
        ]);
    }

    /** A free slot $days from now on this match's station. */
    private function later(GameMatch $match, int $days, string $from = '18:00:00', string $to = '19:00:00'): TimeSlot
    {
        return $this->slot(Station::where('tournament_id', $match->tournament_id)->firstOrFail(), $days, $from, $to);
    }

    public function test_propose_creates_pending_proposal_and_notifies_opponent(): void
    {
        [$match, $a, $b] = $this->makeMatch();

        $p = $this->service->propose($match, $a, $this->later($match, 4));

        $this->assertSame(RescheduleProposal::PENDING, $p->status);
        $this->assertSame($b->id, $p->responder_id);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $b->id, 'type' => 'reschedule_proposed', 'match_id' => $match->id]);
    }

    public function test_non_participant_cannot_propose(): void
    {
        [$match] = $this->makeMatch();

        $this->expectException(DomainException::class);
        $this->service->propose($match, User::factory()->create(), $this->later($match, 4));
    }

    public function test_cannot_open_a_second_proposal_while_one_is_pending(): void
    {
        [$match, $a, $b] = $this->makeMatch();
        $this->service->propose($match, $a, $this->later($match, 4));

        $this->expectException(DomainException::class);
        $this->service->propose($match, $b, $this->later($match, 5));
    }

    public function test_time_inside_minimum_notice_is_rejected(): void
    {
        [$match, $a] = $this->makeMatch(['min_notice_hours' => 48]);

        $this->expectException(DomainException::class);
        $this->service->propose($match, $a, $this->later($match, 1));
    }

    public function test_time_outside_the_tournament_window_is_rejected(): void
    {
        [$match, $a] = $this->makeMatch([], ['starts_at' => now(), 'ends_at' => now()->addDays(5)]);

        $this->expectException(DomainException::class);
        $this->service->propose($match, $a, $this->later($match, 9));
    }

    public function test_slot_ending_after_tournament_end_is_rejected(): void
    {
        [$match, $a] = $this->makeMatch([], ['starts_at' => now(), 'ends_at' => now()->addDays(4)->setTime(18, 30)]);

        $this->expectException(DomainException::class);
        $this->service->propose($match, $a, $this->later($match, 4, '18:00:00', '19:00:00'));
    }

    public function test_current_slot_is_rejected(): void
    {
        [$match, $a] = $this->makeMatch();

        $this->expectException(DomainException::class);
        $this->service->propose($match, $a, TimeSlot::findOrFail($match->time_slot_id));
    }

    public function test_booked_station_is_rejected(): void
    {
        [$match, $a] = $this->makeMatch();
        $target = $this->later($match, 4);
        GameMatch::forceCreate([
            'tournament_id' => $match->tournament_id, 'round_id' => $match->round_id,
            'match_number' => 2, 'status' => 'ready', 'time_slot_id' => $target->id,
        ]);

        $this->expectException(DomainException::class);
        $this->service->propose($match, $a, $target);
    }

    public function test_unavailable_player_is_rejected(): void
    {
        [$match, $a] = $this->makeMatch();

        $this->expectException(DomainException::class);
        $this->service->propose($match, $a, $this->later($match, 20));
    }

    public function test_listing_slots_does_not_move_the_match(): void
    {
        [$match] = $this->makeMatch();
        $original = $match->time_slot_id;
        $target = $this->later($match, 4);

        $this->assertSame([$target->id], $this->service->availableSlots($match)->pluck('id')->all());
        $this->assertSame($original, $match->fresh()->time_slot_id);
    }

    public function test_accept_moves_the_match_and_resets_check_in(): void
    {
        [$match, $a, $b] = $this->makeMatch();
        $match->update(['check_in_deadline' => now()->addDays(3)]);
        $target = $this->later($match, 4);
        $p = $this->service->propose($match, $a, $target);

        $this->service->accept($p, $b);

        $this->assertSame(RescheduleProposal::ACCEPTED, $p->fresh()->status);
        $this->assertSame($target->id, $match->fresh()->time_slot_id);
        $this->assertNull($match->fresh()->check_in_deadline);
    }

    public function test_proposer_cannot_accept_their_own_proposal(): void
    {
        [$match, $a] = $this->makeMatch();
        $p = $this->service->propose($match, $a, $this->later($match, 4));

        $this->expectException(DomainException::class);
        $this->service->accept($p, $a);
    }

    public function test_decline_keeps_the_original_time(): void
    {
        [$match, $a, $b] = $this->makeMatch();
        $original = $match->time_slot_id;
        $p = $this->service->propose($match, $a, $this->later($match, 4));

        $this->service->decline($p, $b);

        $this->assertSame(RescheduleProposal::DECLINED, $p->fresh()->status);
        $this->assertSame($original, $match->fresh()->time_slot_id);
    }

    public function test_counter_flips_roles_and_closes_the_original(): void
    {
        [$match, $a, $b] = $this->makeMatch();
        $p1 = $this->service->propose($match, $a, $this->later($match, 4));

        $p2 = $this->service->counter($p1, $b, $this->later($match, 5));

        $this->assertSame(RescheduleProposal::COUNTERED, $p1->fresh()->status);
        $this->assertSame($b->id, $p2->proposed_by);
        $this->assertSame($a->id, $p2->responder_id);
        $this->assertSame($p1->id, $p2->parent_id);
    }

    public function test_proposal_limit_counts_counters(): void
    {
        [$match, $a, $b] = $this->makeMatch(['max_proposals' => 2]);
        $p1 = $this->service->propose($match, $a, $this->later($match, 4));
        $p2 = $this->service->counter($p1, $b, $this->later($match, 5));

        $this->expectException(DomainException::class);
        $this->service->counter($p2, $a, $this->later($match, 6));
    }

    public function test_expired_proposal_cannot_be_accepted(): void
    {
        [$match, $a, $b] = $this->makeMatch();
        $p = $this->service->propose($match, $a, $this->later($match, 4));

        $this->travel(25)->hours();

        $this->expectException(DomainException::class);
        $this->service->accept($p, $b);
    }

    public function test_expire_overdue_keeps_the_original_time_and_is_idempotent(): void
    {
        [$match, $a] = $this->makeMatch();
        $original = $match->time_slot_id;
        $this->service->propose($match, $a, $this->later($match, 4));

        $this->travel(25)->hours();

        $this->assertSame(1, $this->service->expireOverdue());
        $this->assertSame(0, $this->service->expireOverdue());
        $this->assertSame(RescheduleProposal::EXPIRED, RescheduleProposal::first()->status);
        $this->assertSame($original, $match->fresh()->time_slot_id);
    }

    public function test_unscheduled_match_shows_reason_instead_of_propose_form(): void
    {
        [$match, $a] = $this->makeMatch();
        $match->update(['time_slot_id' => null]);
        $this->later($match, 4);

        $this->actingAs($a)->get(route('reschedule.show', $match))
            ->assertOk()
            ->assertSee('Only upcoming scheduled matches can be rescheduled.')
            ->assertDontSee('Send proposal');
    }

    public function test_pages_enforce_who_can_see_and_change_what(): void
    {
        [$match, $a, , $t] = $this->makeMatch();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get(route('reschedule.show', $match))->assertForbidden();
        $this->actingAs($a)->get(route('reschedule.show', $match))->assertOk();
        $this->actingAs($a)->put(route('reschedule.settings', [$t, $match->id]), [
            'max_proposals' => 5, 'response_hours' => 12, 'min_notice_hours' => 1,
        ])->assertForbidden();
    }

    public function test_organizer_can_save_limits(): void
    {
        [$match, , , $t] = $this->makeMatch();

        $this->actingAs(User::find($t->organizer_id))->put(route('reschedule.settings', [$t, $match->id]), [
            'max_proposals' => 5, 'response_hours' => 12, 'min_notice_hours' => 1,
        ])->assertRedirect(route('reschedule.show', $match->id));

        $this->assertSame(5, RescheduleSetting::where('tournament_id', $t->id)->value('max_proposals'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        [$match] = $this->makeMatch();

        $this->get(route('reschedule.show', $match))->assertRedirect(route('login'));
    }
}
