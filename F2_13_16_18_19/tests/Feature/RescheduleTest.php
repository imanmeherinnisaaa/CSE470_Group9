<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\RescheduleProposal;
use App\Models\RescheduleSetting;
use App\Models\Tournament;
use App\Models\User;
use App\Services\RescheduleService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * F19 Reschedule Negotiation. Needs F16 (app_notifications) and the GameMatch model (F4/F6).
 * Every test is skipped automatically until GameMatch exists, then runs with no changes.
 */
class RescheduleTest extends TestCase
{
    use RefreshDatabase;

    private RescheduleService $service;

    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(GameMatch::class)) {
            $this->markTestSkipped('GameMatch does not exist yet (F4/F6).');
        }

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

        $match = GameMatch::forceCreate([
            'tournament_id' => $t->id,
            'entry_a_id'    => $ea->id,
            'entry_b_id'    => $eb->id,
            'status'        => 'scheduled',
            'scheduled_at'  => now()->addDays(3),
        ]);

        return [$match, $a, $b, $t];
    }

    public function test_propose_creates_pending_proposal_and_notifies_opponent(): void
    {
        [$match, $a, $b] = $this->makeMatch();

        $p = $this->service->propose($match, $a, now()->addDays(4));

        $this->assertSame(RescheduleProposal::PENDING, $p->status);
        $this->assertSame($b->id, $p->responder_id);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $b->id, 'type' => 'reschedule_proposed', 'match_id' => $match->id]);
    }

    public function test_non_participant_cannot_propose(): void
    {
        [$match] = $this->makeMatch();

        $this->expectException(DomainException::class);
        $this->service->propose($match, User::factory()->create(), now()->addDays(4));
    }

    public function test_cannot_open_a_second_proposal_while_one_is_pending(): void
    {
        [$match, $a, $b] = $this->makeMatch();
        $this->service->propose($match, $a, now()->addDays(4));

        $this->expectException(DomainException::class);
        $this->service->propose($match, $b, now()->addDays(5));
    }

    public function test_time_inside_minimum_notice_is_rejected(): void
    {
        [$match, $a] = $this->makeMatch(['min_notice_hours' => 12]);

        $this->expectException(DomainException::class);
        $this->service->propose($match, $a, now()->addHours(3));
    }

    public function test_time_outside_the_tournament_window_is_rejected(): void
    {
        [$match, $a] = $this->makeMatch([], ['starts_at' => now(), 'ends_at' => now()->addDays(5)]);

        $this->expectException(DomainException::class);
        $this->service->propose($match, $a, now()->addDays(9));
    }

    public function test_same_time_as_current_is_rejected(): void
    {
        [$match, $a] = $this->makeMatch();

        $this->expectException(DomainException::class);
        $this->service->propose($match, $a, Carbon::parse($match->scheduled_at));
    }

    public function test_player_with_a_nearby_match_is_rejected(): void
    {
        [$match, $a] = $this->makeMatch();
        $target = now()->addDays(4);
        $other = Entry::create(['tournament_id' => $match->tournament_id, 'user_id' => User::factory()->create()->id, 'status' => Entry::CONFIRMED]);
        GameMatch::forceCreate([
            'tournament_id' => $match->tournament_id,
            'entry_a_id'    => $match->entry_a_id,
            'entry_b_id'    => $other->id,
            'status'        => 'scheduled',
            'scheduled_at'  => $target->copy()->addMinutes(30),
        ]);

        $this->expectException(DomainException::class);
        $this->service->propose($match, $a, $target);
    }

    public function test_accept_updates_the_match_time(): void
    {
        [$match, $a, $b] = $this->makeMatch();
        $newTime = now()->addDays(4)->startOfMinute();
        $p = $this->service->propose($match, $a, $newTime);

        $this->service->accept($p, $b);

        $this->assertSame(RescheduleProposal::ACCEPTED, $p->fresh()->status);
        $this->assertTrue($match->fresh()->scheduled_at->equalTo($newTime));
    }

    public function test_proposer_cannot_accept_their_own_proposal(): void
    {
        [$match, $a] = $this->makeMatch();
        $p = $this->service->propose($match, $a, now()->addDays(4));

        $this->expectException(DomainException::class);
        $this->service->accept($p, $a);
    }

    public function test_decline_keeps_the_original_time(): void
    {
        [$match, $a, $b] = $this->makeMatch();
        $original = $match->scheduled_at;
        $p = $this->service->propose($match, $a, now()->addDays(4));

        $this->service->decline($p, $b);

        $this->assertSame(RescheduleProposal::DECLINED, $p->fresh()->status);
        $this->assertTrue($match->fresh()->scheduled_at->equalTo($original));
    }

    public function test_counter_flips_roles_and_closes_the_original(): void
    {
        [$match, $a, $b] = $this->makeMatch();
        $p1 = $this->service->propose($match, $a, now()->addDays(4));

        $p2 = $this->service->counter($p1, $b, now()->addDays(5));

        $this->assertSame(RescheduleProposal::COUNTERED, $p1->fresh()->status);
        $this->assertSame($b->id, $p2->proposed_by);
        $this->assertSame($a->id, $p2->responder_id);
        $this->assertSame($p1->id, $p2->parent_id);
    }

    public function test_proposal_limit_counts_counters(): void
    {
        [$match, $a, $b] = $this->makeMatch(['max_proposals' => 2]);
        $p1 = $this->service->propose($match, $a, now()->addDays(4));
        $p2 = $this->service->counter($p1, $b, now()->addDays(5));

        $this->expectException(DomainException::class);
        $this->service->counter($p2, $a, now()->addDays(6));
    }

    public function test_expired_proposal_cannot_be_accepted(): void
    {
        [$match, $a, $b] = $this->makeMatch();
        $p = $this->service->propose($match, $a, now()->addDays(4));

        $this->travel(25)->hours();

        $this->expectException(DomainException::class);
        $this->service->accept($p, $b);
    }

    public function test_expire_overdue_keeps_the_original_time_and_is_idempotent(): void
    {
        [$match, $a] = $this->makeMatch();
        $original = $match->scheduled_at;
        $this->service->propose($match, $a, now()->addDays(4));

        $this->travel(25)->hours();

        $this->assertSame(1, $this->service->expireOverdue());
        $this->assertSame(0, $this->service->expireOverdue());
        $this->assertSame(RescheduleProposal::EXPIRED, RescheduleProposal::first()->status);
        $this->assertTrue($match->fresh()->scheduled_at->equalTo($original));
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
