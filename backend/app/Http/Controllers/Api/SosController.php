<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSosAlertRequest;
use App\Models\PodShipment;
use App\Models\PodSosAlert;
use Illuminate\Http\Request;

/**
 * Tombol darurat/SOS driver — lihat migration create_pod_sos_alerts_table
 * untuk alasan fitur ini ada. TMS mem-poll GET /tms/sos-alerts (lihat
 * TmsController::sosAlerts) tiap menit lewat command terjadwal
 * (pod:check-sos-alerts di TMS) — BUKAN push real-time, jaraknya paling
 * lama ~1 menit dari driver menekan tombol sampai dispatcher dinotifikasi.
 * Ini keterbatasan yang disadari (arsitektur integrasi OSPOD<->TMS di
 * seluruh sistem ini memang selalu TMS-polling-OSPOD, bukan push), didoku-
 * mentasikan di sini secara jujur alih-alih diklaim real-time.
 */
class SosController extends Controller
{
    public function store(StoreSosAlertRequest $request)
    {
        $driver = $request->user();

        // Konteks shipment best-effort — TIDAK menggagalkan SOS kalau
        // id_dsd yang dikirim ternyata bukan milik driver ini (mis. state
        // app di HP sempat basi). SOS harus SELALU berhasil tersimpan
        // selama lokasi+jenis valid.
        $idDsd = $request->input('id_dsd');
        $ownsShipment = $idDsd !== null && PodShipment::query()
            ->where('pod_driver_id', $driver->id)
            ->where('syop_id_dsd', $idDsd)
            ->exists();

        $alert = PodSosAlert::create([
            'pod_driver_id' => $driver->id,
            'syop_id_dsd' => $ownsShipment ? $idDsd : null,
            'jenis' => $request->string('jenis'),
            'note' => $request->input('note'),
            'latitude' => $request->float('latitude'),
            'longitude' => $request->float('longitude'),
            'accuracy_m' => $request->input('accuracy_m'),
        ]);

        return response()->json([
            'id' => $alert->id,
            'created_at' => $alert->created_at,
        ], 201);
    }

    /** GET /drivers/me/sos-alerts — riwayat SOS driver ini sendiri, terbaru dulu. */
    public function index(Request $request)
    {
        $alerts = PodSosAlert::query()
            ->where('pod_driver_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return response()->json([
            'data' => $alerts->map(fn (PodSosAlert $alert) => [
                'id' => $alert->id,
                'jenis' => $alert->jenis,
                'note' => $alert->note,
                'id_dsd' => $alert->syop_id_dsd,
                'created_at' => $alert->created_at,
            ]),
        ]);
    }
}
