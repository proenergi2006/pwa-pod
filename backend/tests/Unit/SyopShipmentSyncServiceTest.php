<?php

namespace Tests\Unit;

use App\Services\SyopShipmentSyncService;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Regresi: pro_customer_lcr.latitude_lokasi/longitude_lokasi (varchar
 * bebas-format diisi manual surveyor marketing) sempat bikin 500 dua kali
 * berturut-turut di production saat dipakai untuk koordinat presisi lokasi
 * bongkar — pertama nilai non-numerik langsung ("106.94,17" hasil salah
 * ketik/gabung dua angka), lalu nilai numerik valid tapi berspasi
 * (" 106.79") yang lolos is_numeric() PHP namun ditolak decimal caster
 * Eloquent (Brick\Math\BigNumber). Lihat SyopShipmentSyncService::preciseCustomerLocations.
 */
class SyopShipmentSyncServiceTest extends TestCase
{
    #[DataProvider('validCoordinates')]
    public function test_accepts_valid_coordinates(?string $lat, ?string $lng): void
    {
        $this->assertTrue(SyopShipmentSyncService::isValidCoordinate($lat, $lng));
    }

    public static function validCoordinates(): array
    {
        return [
            'normal decimal' => ['-6.1046069', '106.9006248'],
            'leading whitespace (real data found in pro_customer_lcr)' => [' -6.1046069', ' 106.793041'],
            'positive without sign' => ['6.123', '106.123'],
            'integer-looking' => ['0', '0'],
        ];
    }

    #[DataProvider('invalidCoordinates')]
    public function test_rejects_invalid_coordinates(?string $lat, ?string $lng): void
    {
        $this->assertFalse(SyopShipmentSyncService::isValidCoordinate($lat, $lng));
    }

    public static function invalidCoordinates(): array
    {
        return [
            'comma-joined garbage (real data found in pro_customer_lcr)' => ['-6.1', '106.9473931,17'],
            'null latitude' => [null, '106.9'],
            'null longitude' => ['-6.1', null],
            'empty string' => ['', ''],
            'non-numeric text' => ['abc', 'def'],
            'latitude out of range' => ['91', '106.9'],
            'longitude out of range' => ['-6.1', '181'],
        ];
    }

    #[DataProvider('picustomerPayloads')]
    public function test_extract_primary_contact(?string $json, ?array $expected): void
    {
        $this->assertSame($expected, SyopShipmentSyncService::extractPrimaryContact($json));
    }

    public static function picustomerPayloads(): array
    {
        return [
            'normal entry (real data found in pro_customer_lcr)' => [
                '[{"nama":"Rudi","posisi":"Purc","telepon":"081222537517"}]',
                ['nama' => 'Rudi', 'telepon' => '081222537517'],
            ],
            'placeholder dash entry (real data found in pro_customer_lcr)' => [
                '[{"nama":"-","posisi":"-","telepon":"-"}]',
                null,
            ],
            'landline still counts as a valid contact' => [
                '[{"nama":"Baydu","posisi":"Gudang","telepon":"031 70960298"}]',
                ['nama' => 'Baydu', 'telepon' => '03170960298'],
            ],
            'null column' => [null, null],
            'malformed JSON' => ['not json at all', null],
            'JSON object instead of array' => ['{"nama":"Rudi"}', null],
            'empty array' => ['[]', null],
            'first entry placeholder, second entry valid — falls through to it' => [
                '[{"nama":"-","posisi":"-","telepon":"-"},{"nama":"Eko","posisi":"Gudang","telepon":"081338710592"}]',
                ['nama' => 'Eko', 'telepon' => '081338710592'],
            ],
        ];
    }

    #[DataProvider('rawPhones')]
    public function test_normalize_phone(?string $raw, ?string $expected): void
    {
        $this->assertSame($expected, SyopShipmentSyncService::normalizePhone($raw));
    }

    public static function rawPhones(): array
    {
        return [
            'plain mobile number' => ['081222537517', '081222537517'],
            '62-prefixed (as if entered internationally)' => ['62812225375', '0812225375'],
            'parens and spaces (real data found in pro_customer_lcr)' => ['(031) 3940440', '0313940440'],
            'trailing whitespace (real data found in pro_customer_lcr)' => ['0343-482333 ', '0343482333'],
            'dash placeholder' => ['-', null],
            'null' => [null, null],
            'empty string' => ['', null],
            'too short to be a real number' => ['031', null],
        ];
    }

    /**
     * SLA (lihat migration add_sla_estimates_to_pod_shipments_table) —
     * pro_po_detail.tgl_etl_po/jam_etl_po & tgl_eta_po/jam_eta_po dan
     * pro_po_ds_detail.tanggal_loaded/jam_loaded diamati langsung dari data
     * riil: tanggal bisa '0000-00-00' (belum pernah diisi), jam bisa "HH:MM"
     * ATAU "HH:MM:SS" (tidak konsisten antar baris).
     */
    public function test_combine_operational_date_time_with_hm_format(): void
    {
        $result = SyopShipmentSyncService::combineOperationalDateTime('2026-01-07', '04:00');

        $this->assertInstanceOf(Carbon::class, $result);
        $this->assertSame('2026-01-07 04:00:00', $result->format('Y-m-d H:i:s'));
    }

    public function test_combine_operational_date_time_with_hms_format(): void
    {
        $result = SyopShipmentSyncService::combineOperationalDateTime('2026-06-15', '16:44:28');

        $this->assertSame('2026-06-15 16:44:28', $result->format('Y-m-d H:i:s'));
    }

    public function test_combine_operational_date_time_accepts_carbon_date_instance(): void
    {
        // ShipmentExecution::tanggal_loaded di-cast 'date' oleh Eloquent —
        // datang sebagai instance Carbon, bukan string mentah.
        $result = SyopShipmentSyncService::combineOperationalDateTime(Carbon::parse('2026-01-06'), '06:10');

        $this->assertSame('2026-01-06 06:10:00', $result->format('Y-m-d H:i:s'));
    }

    #[DataProvider('incompleteOperationalDateTimes')]
    public function test_combine_operational_date_time_returns_null_for_incomplete_data(mixed $date, ?string $time): void
    {
        $this->assertNull(SyopShipmentSyncService::combineOperationalDateTime($date, $time));
    }

    public static function incompleteOperationalDateTimes(): array
    {
        return [
            'zero date (real data found in pro_po_detail)' => ['0000-00-00', '11:44'],
            'null date' => [null, '11:44'],
            'empty date' => ['', '11:44'],
            'null time (real data found in pro_po_detail, tgl_eta_po tanpa jam_eta_po)' => ['2026-06-15', null],
            'empty time' => ['2026-06-15', ''],
            'unrecognized time format' => ['2026-06-15', 'siang'],
        ];
    }
}
