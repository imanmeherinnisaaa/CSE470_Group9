<?php

namespace App\Services;

use InvalidArgumentException;

class EloRatingService
{
    public function calculate(
        int $rating1,
        int $rating2,
        float $score1,
        int $kFactor = 32
    ): array {
        if ($kFactor <= 0) {
            throw new InvalidArgumentException(
                'K-factor must be positive.'
            );
        }

        if (!in_array($score1, [0.0, 0.5, 1.0], true)) {
            throw new InvalidArgumentException(
                'Score must be 0, 0.5 or 1.'
            );
        }

        $expected1 = 1 / (1 + pow(10, ($rating2 - $rating1) / 400));
        $expected2 = 1 - $expected1;

        $change = (int) round(
            $kFactor * ($score1 - $expected1)
        );

        return [
            'rating1_before' => $rating1,
            'rating2_before' => $rating2,
            'rating1_after' => $rating1 + $change,
            'rating2_after' => $rating2 - $change,
            'change1' => $change,
            'change2' => -$change,
            'expected1' => $expected1,
            'expected2' => $expected2,
        ];
    }
}