<?php

namespace Tests\Unit;

use App\Services\EloRatingService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class EloRatingServiceTest extends TestCase
{
    public function test_equal_rated_players(): void
    {
        $result = (new EloRatingService())->calculate(1000, 1000, 1.0);

        $this->assertSame(1016, $result['rating1_after']);
        $this->assertSame(984, $result['rating2_after']);
        $this->assertSame(16, $result['change1']);
        $this->assertSame(-16, $result['change2']);
    }

    public function test_upset_gives_more_points(): void
    {
        $service = new EloRatingService();

        $upset = $service->calculate(1000, 1400, 1.0);
        $expected = $service->calculate(1400, 1000, 1.0);

        $this->assertGreaterThan(
            $expected['change1'],
            $upset['change1']
        );
    }

    public function test_equal_players_draw(): void
    {
        $result = (new EloRatingService())->calculate(1000, 1000, 0.5);

        $this->assertSame(1000, $result['rating1_after']);
        $this->assertSame(1000, $result['rating2_after']);
    }

    public function test_configurable_k_factor(): void
    {
        $result = (new EloRatingService())->calculate(1000, 1000, 1.0, 40);

        $this->assertSame(1020, $result['rating1_after']);
        $this->assertSame(980, $result['rating2_after']);
    }

    public function test_invalid_k_factor(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new EloRatingService())->calculate(1000, 1000, 1.0, 0);
    }

    public function test_invalid_score(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new EloRatingService())->calculate(1000, 1000, 0.7);
    }
}