<?php

namespace App\Console\Commands;

use App\Models\Operational\Driver;
use App\Models\PodDriver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Menutup blocker terbesar yang ditemukan saat audit database produksi:
 * 2083 dari 2084 driver di proenergi tidak punya no_telepon/email_driver/pin
 * terisi sama sekali. Kredensial login OSPOD sekarang dikelola sendiri
 * (pod_drivers), jadi provisioning tinggal butuh nomor telepon asli driver +
 * PIN awal — tidak lagi bergantung pada data proenergi yang kosong.
 */
class ProvisionPodDriver extends Command
{
    protected $signature = 'pod:provision-driver {syop_driver_id : id_master di pro_master_transportir_sopir} {no_telepon} {pin}';

    protected $description = 'Buat atau perbarui akun login OSPOD untuk satu driver';

    public function handle(): int
    {
        $syopDriverId = (int) $this->argument('syop_driver_id');
        $noTelepon = (string) $this->argument('no_telepon');
        $pin = (string) $this->argument('pin');

        $operationalDriver = Driver::find($syopDriverId);

        if (! $operationalDriver) {
            $this->error("Driver dengan id_master {$syopDriverId} tidak ditemukan di proenergi.");

            return self::FAILURE;
        }

        if (strlen($pin) < 6 || ! ctype_digit($pin)) {
            $this->error('PIN harus berupa angka minimal 6 digit.');

            return self::FAILURE;
        }

        $podDriver = PodDriver::updateOrCreate(
            ['syop_driver_id' => $syopDriverId],
            [
                'nama' => $operationalDriver->nama_sopir,
                'no_telepon' => $noTelepon,
                'pin_hash' => Hash::make($pin),
                'is_active' => true,
                'failed_pin_attempts' => 0,
                'locked_until' => null,
            ]
        );

        $this->info(sprintf(
            'Akun OSPOD untuk "%s" (id_master %d) berhasil diprovisioning. Login: %s',
            $operationalDriver->nama_sopir,
            $syopDriverId,
            $podDriver->no_telepon,
        ));

        return self::SUCCESS;
    }
}
