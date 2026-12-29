<?php

namespace App\Services;

class StandingsService
{
    public function rank(array $table, iterable $matches): array
    {
        foreach ($table as &$entry) {
            $entry['head_to_head'] = 0;
            $entry['point_difference'] = 0;
            $entry['opponent_strength'] = 0;
        }
        unset($entry);

        $matches = collect($matches);

        foreach ($matches as $match) {
            if ($match->is_bye || $match->status !== 'completed') {
                continue;
            }

            $a = $match->entry1_id;
            $b = $match->entry2_id;

            if (!isset($table[$a], $table[$b])) {
                continue;
            }

            // Head-to-head only counts matches within the tied points group.
            if ($table[$a]['score'] === $table[$b]['score']) {
                $winner = $match->winner_entry_id;

                if ($winner && ($winner == $a || $winner == $b)) {
                    $table[$winner]['head_to_head']++;
                }
            }

            // Do not invent score margins for forfeits.
            if (!$match->is_forfeit &&
                $match->score1 !== null &&
                $match->score2 !== null) {

                $difference = (int) $match->score1 - (int) $match->score2;

                $table[$a]['point_difference'] += $difference;
                $table[$b]['point_difference'] -= $difference;
            }
        }

        // Opponent strength: sum of opponents' tournament points.
        foreach ($table as &$entry) {
            foreach ($entry['opponents'] as $opponentId) {
                $entry['opponent_strength'] +=
                    $table[$opponentId]['score'] ?? 0;
            }
        }
        unset($entry);

        $standings = array_values($table);

        usort($standings, function ($a, $b) {
            return ($b['score'] <=> $a['score'])
                ?: ($b['head_to_head'] <=> $a['head_to_head'])
                ?: ($b['point_difference'] <=> $a['point_difference'])
                ?: ($b['opponent_strength'] <=> $a['opponent_strength'])
                ?: (($a['seed'] ?? PHP_INT_MAX) <=> ($b['seed'] ?? PHP_INT_MAX))
                ?: ($a['id'] <=> $b['id']);
        });

        return $standings;
    }
}