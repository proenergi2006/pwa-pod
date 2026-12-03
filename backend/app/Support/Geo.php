<?php

namespace App\Support;

/**
 * Perhitungan geografis murni (tanpa dependency DB/framework) — diekstrak
 * dari TmsController::haversineMeters() supaya bisa dipakai ulang di
 * ShipmentResource (jarak_tempuh_km, lihat catatan di sana) tanpa duplikasi
 * rumus di dua tempat.
 */
class Geo
{
    /** Jarak garis lurus (great-circle) antara dua titik, dalam meter. */
    public static function haversineMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusMeters = 6371000;
        $deltaLat = deg2rad($lat2 - $lat1);
        $deltaLng = deg2rad($lng2 - $lng1);

        $a = sin($deltaLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($deltaLng / 2) ** 2;

        return $earthRadiusMeters * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Jarak maksimum titik-titik $points dari SEGMEN garis lurus A→B (bukan
     * garis tak terhingga — titik "sebelum" A atau "sesudah" B diukur ke
     * ujung terdekat, bukan ke perpanjangan garisnya) — dipakai
     * ShipmentResource::rute_deviasi_maks_km sebagai proxy KASAR
     * "penyimpangan rute". CATATAN JUJUR: TIDAK ada integrasi routing API
     * di project ini, jadi ini BUKAN validasi "keluar jalur resmi"
     * sungguhan — jalan asli jarang lurus (belokan, jalan tol memutar),
     * jadi nilai ini secara alami besar untuk rute normal sekalipun.
     * Berguna sebagai sinyal RELATIF (mis. bandingkan antar shipment di
     * rute yang sama), bukan angka absolut yang berdiri sendiri.
     *
     * Pakai proyeksi datar (equirectangular) terhadap garis lintang
     * tengah A/B, BUKAN geometri bola presisi — cukup akurat untuk jarak
     * pendek-menengah (pengiriman lokal/regional, konteks aplikasi ini),
     * TIDAK presisi untuk rute yang membentang ratusan km/lintas provinsi.
     *
     * @param  iterable<array{0: float, 1: float}>  $points  pasangan [lat, lng].
     */
    public static function maxDeviationFromSegmentKm(float $latA, float $lngA, float $latB, float $lngB, iterable $points): float
    {
        $latRefRad = deg2rad(($latA + $latB) / 2);
        $kmPerDegLat = 110.574;
        $kmPerDegLng = 111.320 * cos($latRefRad);

        $toXY = fn (float $lat, float $lng) => [$lng * $kmPerDegLng, $lat * $kmPerDegLat];

        [$ax, $ay] = $toXY($latA, $lngA);
        [$bx, $by] = $toXY($latB, $lngB);

        $abx = $bx - $ax;
        $aby = $by - $ay;
        $abLenSq = $abx ** 2 + $aby ** 2;

        $maxDeviation = 0.0;

        foreach ($points as [$lat, $lng]) {
            [$px, $py] = $toXY($lat, $lng);

            // A dan B praktis titik yang sama (mis. koordinat lokasi
            // muat/bongkar identik) — proyeksikan ke A saja, bukan bagi
            // dengan panjang segmen ~0.
            $t = $abLenSq < 1e-9
                ? 0.0
                : max(0.0, min(1.0, (($px - $ax) * $abx + ($py - $ay) * $aby) / $abLenSq));

            $closestX = $ax + $t * $abx;
            $closestY = $ay + $t * $aby;
            $deviation = sqrt(($px - $closestX) ** 2 + ($py - $closestY) ** 2);

            $maxDeviation = max($maxDeviation, $deviation);
        }

        return round($maxDeviation, 1);
    }
}
