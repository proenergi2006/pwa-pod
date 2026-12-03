<?php

namespace App\Console\Commands;

use App\Models\PodLocationPing;
use Illuminate\Console\Command;

/**
 * pod_location_pings tidak punya batas retensi sama sekali (dicek saat audit
 * fitur Fleet Monitoring) — tabel ini terus tumbuh selama app dipakai, karena
 * tracking foreground menulis satu baris tiap driver bergerak >=50m (lihat
 * ShipmentDetailScreen di mobile). Titik seumur ini sudah tidak berguna untuk
 * siapa pun (dispatcher TMS cuma butuh jejak shipment yang MASIH berjalan —
 * lihat TmsController::fleetPositions 'trail'), jadi aman dihapus.
 */
class PruneLocationPings extends Command
{
    protected $signature = 'pod:prune-location-pings {--days=14 : Hapus ping yang lebih tua dari N hari}';

    protected $description = 'Hapus jejak GPS (pod_location_pings) yang sudah lama, supaya tabel tidak tumbuh tanpa batas';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $cutoff = now()->subDays($days);

        $deleted = PodLocationPing::where('recorded_at', '<', $cutoff)->delete();

        $this->info("Menghapus {$deleted} location ping yang lebih tua dari {$days} hari (sebelum {$cutoff->toDateTimeString()}).");

        return self::SUCCESS;
    }
}
