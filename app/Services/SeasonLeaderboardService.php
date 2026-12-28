<?php

namespace App\Services;

use App\Models\Tournament;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SeasonLeaderboardService
{
    public function leaderboard(int $year): Collection
    {
        $players = collect();

        $tournaments = Tournament::with([
            'entries.user',
            'matches',
            'rounds',
        ])->get();

        foreach ($tournaments as $tournament) {
            $matches = $tournament->matches;

            if ($matches->isEmpty()) {
                continue;
            }

            $entries = $tournament->entries
                ->filter(fn ($entry) =>
                    $entry->status === 'confirmed' &&
                    $entry->user_id !== null
                );

            if ($entries->isEmpty()) {
                continue;
            }

            $placements = $this->placements($tournament, $entries);

            if ($placements === null) {
                continue;
            }

            $finishedAt = $matches->where('status', 'completed')->max('completed_at');

            if (!$finishedAt || $finishedAt->year !== $year) {
                continue;
            }

            foreach ($entries as $entry) {
                if (!isset($placements[$entry->id]) || !$entry->user) {
                    continue;
                }

                $place = $placements[$entry->id];
                $points = $this->placementPoints($place);
                $id = $entry->user_id;

                if (!$players->has($id)) {
                    $players->put($id, [
                        'name' => $entry->user->name,
                        'tournaments' => 0,
                        'raw_points' => 0,
                        'last_played' => $finishedAt,
                    ]);
                }

                $player = $players->get($id);
                $player['tournaments']++;
                $player['raw_points'] += $points;

                if ($finishedAt->gt($player['last_played'])) {
                    $player['last_played'] = $finishedAt;
                }

                $players->put($id, $player);
            }
        }

        $ranked = $players->map(function ($player) {
            $days = max(0, (int) $player['last_played']->diffInDays(now(), false));
            $periods = intdiv($days, 30);
            $decay = min(0.5, $periods * 0.1);

            $player['decay_percent'] = (int) round($decay * 100);
            $player['points'] = (int) round(
                $player['raw_points'] * (1 - $decay)
            );

            return $player;
        })->sort(function ($a, $b) {
            return ($b['points'] <=> $a['points'])
                ?: ($b['raw_points'] <=> $a['raw_points'])
                ?: ($b['tournaments'] <=> $a['tournaments'])
                ?: strcmp($a['name'], $b['name']);
        })->values();

        return $ranked->map(function ($player, $index) {
            $player['rank'] = $index + 1;
            return $player;
        });
    }

    public function placementPoints(int $place): int
    {
        return match ($place) {
            1 => 100,
            2 => 70,
            3 => 50,
            4 => 30,
            default => 10,
        };
    }

    private function placements($tournament, $entries): ?array
    {
        $matches = $tournament->matches;

        if ($tournament->isElimination()) {
            $final = $tournament->format === 'double_elimination'
                ? $matches->firstWhere('bracket', 'grand_final')
                : $matches->filter(fn ($m) => $m->bracket === 'winners')
                    ->sortByDesc('round_id')->first();

            if (!$final || $final->status !== 'completed' ||
                !$final->winner_entry_id || !$final->loser_entry_id) {
                return null;
            }

            if ($matches->contains(fn ($m) =>
                !in_array($m->status, ['completed', 'bye', 'void'], true)
            )) {
                return null;
            }

            $places = [
                $final->winner_entry_id => 1,
                $final->loser_entry_id => 2,
            ];

            $eliminations = $matches->filter(function ($m) use ($tournament) {
                if ($m->status !== 'completed' || !$m->loser_entry_id) {
                    return false;
                }

                return $tournament->format === 'single_elimination'
                    ? $m->bracket === 'winners'
                    : $m->bracket === 'losers';
            });

            $groups = $eliminations->groupBy('round_id')
                ->sortKeysDesc();

            $nextPlace = 3;

            foreach ($groups as $group) {
                foreach ($group as $match) {
                    if (!isset($places[$match->loser_entry_id])) {
                        $places[$match->loser_entry_id] = $nextPlace;
                    }
                }

                $nextPlace = count($places) + 1;
            }

            return $places;
        }

        if ($tournament->format === 'swiss') {
            $rounds = $tournament->rounds->where('bracket', 'swiss');
            $swiss = $matches->where('bracket', 'swiss');

            if ((int) $tournament->swiss_rounds < 1 ||
                $rounds->count() < (int) $tournament->swiss_rounds ||
                $swiss->contains(fn ($m) =>
                    !in_array($m->status, ['completed', 'bye'], true)
                )) {
                return null;
            }

            $table = [];

            foreach ($entries as $entry) {
                $table[$entry->id] = [
                    'id' => $entry->id,
                    'score' => 0,
                    'seed' => $entry->seed,
                    'opponents' => [],
                ];
            }

            foreach ($swiss as $m) {
                $a = $m->entry1_id;
                $b = $m->entry2_id;

                if ($m->is_bye && isset($table[$a])) {
                    $table[$a]['score']++;
                    continue;
                }

                if (!isset($table[$a], $table[$b])) {
                    continue;
                }

                $table[$a]['opponents'][] = $b;
                $table[$b]['opponents'][] = $a;

                if (isset($table[$m->winner_entry_id])) {
                    $table[$m->winner_entry_id]['score']++;
                }
            }

            $ranked = app(StandingsService::class)->rank($table, $swiss);
            $places = [];

            foreach ($ranked as $index => $row) {
                $places[$row['id']] = $index + 1;
            }

            return $places;
        }

        return null;
    }
}
