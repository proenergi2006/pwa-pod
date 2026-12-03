<?php

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Model;

/**
 * Hasil survei lokasi customer oleh tim marketing (tabel pro_customer_lcr —
 * "Location Customer Report"), berisi latitude_lokasi/longitude_lokasi yang
 * jauh lebih presisi daripada GPS driver saat tiba. SATU customer bisa punya
 * BEBERAPA baris survei (cabang/gudang berbeda) — lihat catatan ambiguitas
 * di migration add_customer_coordinates_to_pod_shipments_table dan
 * SyopShipmentSyncService, yang HANYA memakai baris ini kalau persis satu
 * per customer.
 */
class CustomerLcr extends Model
{
    protected $connection = 'operational';

    protected $table = 'pro_customer_lcr';

    protected $primaryKey = 'id_lcr';

    public $timestamps = false;

    protected $fillable = [];
}
