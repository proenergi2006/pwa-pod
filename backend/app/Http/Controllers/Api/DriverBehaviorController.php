<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PodDriver;
use App\Services\DriverBehaviorService;
use Illuminate\Http\Request;

/**
 * Statistik perilaku driver YANG SEDANG LOGIN sendiri (auth:sanctum, beda
 * dari TmsController::behaviorSummary yang API-key TMS dan bisa lihat
 * driver mana pun) — sebelumnya seluruh tracking perilaku (istirahat
 * kurang, rem/gas mendadak, ngebut, berhenti berlebihan, mengemudi jam
 * rawan kantuk) HANYA bisa dilihat dispatcher lewat TMS, driver sendiri
 * tidak pernah dapat feedback balik soal polanya sendiri. Angka yang
 * dihasilkan PERSIS sama dengan yang dilihat TMS untuk driver ini (satu
 * sumber kebenaran, lihat DriverBehaviorService::summaryWithTrend).
 */
class DriverBehaviorController extends Controller
{
    public function __construct(private readonly DriverBehaviorService $behavior) {}

    public function me(Request $request)
    {
        /** @var PodDriver $driver */
        $driver = $request->user();

        return response()->json($this->behavior->summaryWithTrend($driver, $request));
    }
}
