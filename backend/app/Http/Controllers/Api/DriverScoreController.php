<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TmsDriverScoreClient;
use Illuminate\Http\Request;

/** Skor penilaian & banding untuk driver yang login (data dari TMS). */
class DriverScoreController extends Controller
{
    public function __construct(private readonly TmsDriverScoreClient $tms) {}

    /** GET /api/drivers/me/score */
    public function show(Request $request)
    {
        $data = $this->tms->fetch((int) $request->user()->syop_driver_id);

        return response()->json(['tms_reachable' => $data !== null, 'data' => $data]);
    }

    /** POST /api/drivers/me/score/events/{eventId}/appeal */
    public function appeal(Request $request, int $eventId)
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']])['reason'];
        $r = $this->tms->appeal((int) $request->user()->syop_driver_id, $eventId, $reason);

        return $r['ok'] ? response()->json(['message' => 'Banding terkirim.'], 201) : response()->json(['message' => $r['message']], $r['status']);
    }
}
