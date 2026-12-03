<?php

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Model;

/**
 * Penawaran/quotation (pro_penawaran) — TERNYATA ini target sebenarnya dari
 * pro_po_detail.id_prd/pro_po_ds_detail.id_prd (nama kolom menyesatkan,
 * awalnya dikira langsung FK ke pro_master_produk karena "prd" terlihat
 * seperti singkatan "produk"). Jenis BBM baru bisa didapat lewat rantai
 * id_prd -> pro_penawaran.id_penawaran -> pro_penawaran.produk_tawar ->
 * pro_master_produk.id_master (dikonfirmasi manual: beberapa id_prd
 * bernilai besar (puluhan ribu) yang tidak masuk akal sebagai id produk
 * langsung — pro_master_produk cuma punya ~11 baris — tapi persis cocok
 * dengan id_penawaran; lihat SyopShipmentSyncService).
 */
class Penawaran extends Model
{
    protected $connection = 'operational';

    protected $table = 'pro_penawaran';

    protected $primaryKey = 'id_penawaran';

    public $timestamps = false;

    public function produk()
    {
        return $this->belongsTo(Produk::class, 'produk_tawar', 'id_master');
    }
}
