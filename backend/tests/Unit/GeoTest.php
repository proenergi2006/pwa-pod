<?php

namespace Tests\Unit;

use App\Support\Geo;
use PHPUnit\Framework\TestCase;

class GeoTest extends TestCase
{
    public function test_haversine_returns_zero_for_identical_points(): void
    {
        $this->assertEqualsWithDelta(0.0, Geo::haversineMeters(-6.2, 106.8, -6.2, 106.8), 0.01);
    }

    public function test_max_deviation_is_zero_when_points_lie_exactly_on_segment(): void
    {
        $deviation = Geo::maxDeviationFromSegmentKm(
            -6.20, 106.80,
            -6.20, 106.90,
            [[-6.20, 106.82], [-6.20, 106.85], [-6.20, 106.88]],
        );

        $this->assertEqualsWithDelta(0.0, $deviation, 0.05);
    }

    public function test_max_deviation_detects_point_off_to_the_side(): void
    {
        // Segmen lurus ke timur di garis lintang -6.20; satu titik ~0.1
        // derajat ke utara (kira-kira 11 km) di tengah rute.
        $deviation = Geo::maxDeviationFromSegmentKm(
            -6.20, 106.80,
            -6.20, 106.90,
            [[-6.20, 106.82], [-6.10, 106.85], [-6.20, 106.88]],
        );

        $this->assertEqualsWithDelta(11.06, $deviation, 0.5);
    }

    public function test_max_deviation_measures_to_nearest_endpoint_beyond_segment(): void
    {
        // Titik JAUH di luar ujung B (bukan perpanjangan garis) — harus
        // diukur ke B, bukan ke proyeksi di luar segmen.
        $deviation = Geo::maxDeviationFromSegmentKm(
            -6.20, 106.80,
            -6.20, 106.90,
            [[-6.20, 107.10]],
        );

        // Jarak dari (-6.20, 106.90) ke (-6.20, 107.10) di garis lintang
        // -6.20 -> sekitar 0.2 derajat bujur * ~110.6 km/derajat.
        $this->assertEqualsWithDelta(22.1, $deviation, 1.0);
    }

    public function test_max_deviation_falls_back_to_point_distance_when_a_and_b_coincide(): void
    {
        $deviation = Geo::maxDeviationFromSegmentKm(
            -6.20, 106.80,
            -6.20, 106.80,
            [[-6.21, 106.80]],
        );

        $this->assertEqualsWithDelta(1.11, $deviation, 0.1);
    }
}
