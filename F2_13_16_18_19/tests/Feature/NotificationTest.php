<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Entry;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * F16 Workflow Notifications.
 * Tournament has no factory in this project, so it is built with forceCreate (same as EntryServiceTest).
 */
class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private NotificationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();   // no compiled assets are needed to render pages in tests
        $this->service = app(NotificationService::class);
    }

    public function test_notify_creates_an_unread_notification(): void
    {
        $user = User::factory()->create();

        $n = $this->service->notify($user, AppNotification::MATCH_READY, 'Your match is ready.', 7);

        $this->assertDatabaseHas('app_notifications', [
            'id' => $n->id, 'user_id' => $user->id, 'match_id' => 7, 'read_at' => null,
        ]);
    }

    public function test_unknown_type_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->notify(User::factory()->create(), 'bogus_type', 'x');
    }

    public function test_user_only_sees_own_notifications(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->service->notify($a, AppNotification::MATCH_READY, 'message for A');
        $this->service->notify($b, AppNotification::MATCH_READY, 'message for B');

        $this->actingAs($a)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('message for A')
            ->assertDontSee('message for B');
    }

    public function test_mark_read_sets_read_at_and_lowers_unread_count(): void
    {
        $user = User::factory()->create();
        $first = $this->service->notify($user, AppNotification::MATCH_READY, 'one');
        $this->service->notify($user, AppNotification::MATCH_READY, 'two');
        $this->assertSame(2, $this->service->unreadCount($user));

        $this->actingAs($user)->patch(route('notifications.read', $first))->assertRedirect();

        $this->assertNotNull($first->fresh()->read_at);
        $this->assertSame(1, $this->service->unreadCount($user));
    }

    public function test_cannot_mark_another_users_notification_read(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $n = $this->service->notify($owner, AppNotification::MATCH_READY, 'private');

        $this->actingAs($other)->patch(route('notifications.read', $n))->assertForbidden();

        $this->assertNull($n->fresh()->read_at);
    }

    public function test_mark_all_read(): void
    {
        $user = User::factory()->create();
        $this->service->notify($user, AppNotification::MATCH_READY, 'one');
        $this->service->notify($user, AppNotification::RESULT_DISPUTED, 'two');

        $this->actingAs($user)->post(route('notifications.readAll'))->assertRedirect();

        $this->assertSame(0, $this->service->unreadCount($user));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    public function test_solo_entry_notifies_the_player_and_team_entry_notifies_the_captain(): void
    {
        $tournament = Tournament::forceCreate(['name' => 'Cup', 'status' => 'registration']);
        $player = User::factory()->create();
        $captain = User::factory()->create();
        $team = Team::create(['name' => 'Alpha', 'captain_id' => $captain->id]);

        $solo = Entry::create(['tournament_id' => $tournament->id, 'user_id' => $player->id, 'status' => Entry::CONFIRMED]);
        $teamEntry = Entry::create(['tournament_id' => $tournament->id, 'team_id' => $team->id, 'status' => Entry::CONFIRMED]);

        $this->service->notifyEntry($solo, AppNotification::MATCH_READY, 'solo');
        $this->service->notifyEntry($teamEntry, AppNotification::MATCH_READY, 'team');

        $this->assertDatabaseHas('app_notifications', ['user_id' => $player->id, 'message' => 'solo']);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $captain->id, 'message' => 'team']);
    }

    public function test_conflicting_match_notifies_both_players(): void
    {
        $matchClass = 'App\\Models\\GameMatch';
        if (! class_exists($matchClass)) {
            $this->markTestSkipped('GameMatch does not exist yet (F4/F6/F8). Runs automatically once it does.');
        }

        $tournament = Tournament::forceCreate(['name' => 'Cup', 'status' => 'registration']);
        $a = Entry::create(['tournament_id' => $tournament->id, 'user_id' => User::factory()->create()->id, 'status' => Entry::CONFIRMED]);
        $b = Entry::create(['tournament_id' => $tournament->id, 'user_id' => User::factory()->create()->id, 'status' => Entry::CONFIRMED]);

        $match = $matchClass::forceCreate([
            'tournament_id' => $tournament->id,
            'entry_a_id'    => $a->id,
            'entry_b_id'    => $b->id,
            'status'        => 'scheduled',
        ]);

        $match->update(['status' => 'conflicting']);

        $this->assertSame(
            2,
            AppNotification::where('match_id', $match->id)->where('type', AppNotification::RESULT_DISPUTED)->count()
        );
    }
}
