<?php

namespace Database\Seeders;

use App\Models\Availability;
use App\Models\Entry;
use App\Models\GameMatch;
use App\Models\RescheduleSetting;
use App\Models\Round;
use App\Models\Station;
use App\Models\TimeSlot;
use App\Models\Tournament;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates a standalone demo tournament with a scheduled match so F19 (Reschedule Negotiation)
 * and F16 (Workflow Notifications) can be tried in the browser without touching existing data.
 *
 * Run: php artisan db:seed --class=RescheduleDemoSeeder   (safe to run again)
 */
class RescheduleDemoSeeder extends Seeder
{
    public function run(): void
    {
        $makeUser = function (string $name, string $email, string $role, int $rating): User {
            $user = User::firstOrNew(['email' => $email]);
            if (! $user->exists) {
                $user->forceFill([
                    'name' => $name,
                    'password' => 'password',
                    'role' => $role,
                    'rating' => $rating,
                    'email_verified_at' => now(),
                ])->save();
            }

            return $user;
        };

        $organizer = $makeUser('Olivia Organizer', 'organizer@example.com', 'organizer', 1000);
        $playerA = $makeUser('Player 2', 'player2@example.com', 'player', 1000);
        $playerB = $makeUser('Player 3', 'player3@example.com', 'player', 1100);

        $tournament = Tournament::updateOrCreate(['name' => 'F19 Demo Cup'], [
            'game' => 'Chess',
            'format' => 'single_elimination',
            'min_participants' => 2,
            'max_participants' => 4,
            'status' => 'running',
            'organizer_id' => $organizer->id,
            'starts_at' => now()->addDay()->startOfDay(),
            'ends_at' => now()->addDays(10)->endOfDay(),
            'entry_type' => 'solo',
        ]);

        RescheduleSetting::firstOrCreate(
            ['tournament_id' => $tournament->id],
            ['max_proposals' => 3, 'response_hours' => 24, 'min_notice_hours' => 2]
        );

        $entryA = Entry::firstOrCreate(
            ['tournament_id' => $tournament->id, 'user_id' => $playerA->id],
            ['status' => Entry::CONFIRMED, 'rating_snapshot' => $playerA->rating, 'entered_at' => now()]
        );
        $entryB = Entry::firstOrCreate(
            ['tournament_id' => $tournament->id, 'user_id' => $playerB->id],
            ['status' => Entry::CONFIRMED, 'rating_snapshot' => $playerB->rating, 'entered_at' => now()]
        );

        $station = Station::firstOrCreate(['tournament_id' => $tournament->id, 'name' => 'PC 1'], ['is_active' => true]);

        $slots = [];
        foreach ([2, 3, 4] as $dayOffset) {
            $date = now()->addDays($dayOffset)->toDateString();
            $slots[] = TimeSlot::firstOrCreate([
                'tournament_id' => $tournament->id,
                'station_id' => $station->id,
                'slot_date' => $date,
                'start_time' => '18:00:00',
                'end_time' => '19:00:00',
            ]);

            foreach ([$playerA, $playerB] as $player) {
                Availability::firstOrCreate([
                    'user_id' => $player->id,
                    'tournament_id' => $tournament->id,
                    'available_date' => $date,
                    'start_time' => '17:00:00',
                    'end_time' => '21:00:00',
                ]);
            }
        }

        $round = Round::firstOrCreate(
            ['tournament_id' => $tournament->id, 'number' => 1],
            ['name' => 'Round 1', 'bracket' => 'winners']
        );

        $match = GameMatch::firstOrCreate(
            ['tournament_id' => $tournament->id, 'round_id' => $round->id, 'match_number' => 1],
            [
                'bracket' => 'winners',
                'position' => 0,
                'entry1_id' => $entryA->id,
                'entry2_id' => $entryB->id,
                'status' => 'pending',
                'time_slot_id' => $slots[0]->id,
            ]
        );

        // Transition pending -> ready via Eloquent so GameMatchObserver sends F16 "Match Ready" notifications.
        if ($match->status === 'pending') {
            $match->update(['status' => 'ready']);
        }
    }
}
