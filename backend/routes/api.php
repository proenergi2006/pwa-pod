<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DriverBehaviorController;
use App\Http\Controllers\Api\DriverController;
use App\Http\Controllers\Api\DriverNotificationController;
use App\Http\Controllers\Api\DriverScoreController;
use App\Http\Controllers\Api\ShipmentController;
use App\Http\Controllers\Api\SosController;
use App\Http\Controllers\Api\TmsController;
use App\Http\Controllers\Api\TmsDriverController;
use Illuminate\Support\Facades\Route;

// PRD Bagian 8 (revisi) — endpoint arrive/start/complete di-collapse jadi
// satu POST /shipments/{id}/tracking, lihat ShipmentController.
//
// Rate limiting: sebelumnya TIDAK ADA throttle sama sekali di route manapun
// (AuthController::MAX_ATTEMPTS mengunci per akun setelah PIN salah berulang,
// tapi itu tidak menghalangi endpoint lain di-spam, atau login endpoint itu
// sendiri dihajar lintas banyak akun sekaligus dari satu sumber).
// - /auth/login: throttle lebih ketat per IP (di luar lockout per akun).
// - Semua endpoint terautentikasi: batas umum yang cukup longgar untuk
//   pemakaian normal (upload beberapa foto berurutan) tapi tetap membatasi.
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/auth/face-login', [AuthController::class, 'faceLogin'])->middleware('throttle:10,1,face-login');

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/drivers/me', [DriverController::class, 'me']);
    Route::post('/drivers/me/photo', [DriverController::class, 'updatePhoto']);
    Route::post('/drivers/me/face', [AuthController::class, 'enrollFace'])->middleware('throttle:10,1,face-enroll');
    Route::delete('/drivers/me/face', [AuthController::class, 'removeFace']);
    Route::get('/drivers/me/vehicle-legal-status', [DriverController::class, 'vehicleLegalStatus']);
    Route::get('/drivers/me/license-status', [DriverController::class, 'licenseStatus']);
    Route::get('/drivers/me/notifications', [DriverNotificationController::class, 'index']);
    Route::post('/drivers/me/notifications/{id}/read', [DriverNotificationController::class, 'markRead']);
    Route::post('/drivers/me/notifications/read-all', [DriverNotificationController::class, 'markAllRead']);

    // Statistik perilaku mengemudi driver INI sendiri — lihat DriverBehaviorController.
    Route::get('/drivers/me/behavior-summary', [DriverBehaviorController::class, 'me']);

    // Skor penilaian driver & banding (data milik TMS, lewat TmsDriverScoreClient).
    Route::get('/drivers/me/score', [DriverScoreController::class, 'show']);
    Route::post('/drivers/me/score/events/{eventId}/appeal', [DriverScoreController::class, 'appeal'])->whereNumber('eventId');

    // Tombol darurat/SOS — lihat SosController & migration create_pod_sos_alerts_table.
    // Throttle KHUSUS lebih longgar dari batas umum grup ini tidak diperlukan
    // (120/menit sudah lebih dari cukup untuk SOS, yang sifatnya jarang &
    // tidak berulang cepat oleh pemakaian wajar).
    Route::post('/sos', [SosController::class, 'store']);
    Route::get('/drivers/me/sos-alerts', [SosController::class, 'index']);

    Route::get('/shipments', [ShipmentController::class, 'index']);
    Route::get('/shipments/history', [ShipmentController::class, 'history']);
    Route::get('/shipments/{id}', [ShipmentController::class, 'show']);
    Route::post('/shipments/{id}/tracking', [ShipmentController::class, 'storeTracking']);
    Route::post('/shipments/{id}/pretrip-checklist', [ShipmentController::class, 'storePretripChecklist']);
    Route::post('/shipments/{id}/notes', [ShipmentController::class, 'storeNote']);
    Route::post('/shipments/{id}/perilaku-catatan', [ShipmentController::class, 'storePerilakuCatatan']);
    Route::post('/shipments/{id}/photos', [ShipmentController::class, 'storePhoto']);
    Route::delete('/shipments/{id}/photos/{photoId}', [ShipmentController::class, 'destroyPhoto']);
    Route::post('/shipments/{id}/signature', [ShipmentController::class, 'storeSignature']);
    Route::post('/shipments/{id}/realization', [ShipmentController::class, 'storeRealization']);
    Route::post('/shipments/{id}/exception', [ShipmentController::class, 'storeException']);
    Route::get('/shipments/{id}/pod', [ShipmentController::class, 'pod']);
    Route::get('/shipments/{id}/surat-jalan', [ShipmentController::class, 'suratJalan']);
    Route::post('/shipments/{id}/location-pings', [ShipmentController::class, 'storeLocationPings']);
    Route::post('/shipments/{id}/lifecycle-events', [ShipmentController::class, 'storeLifecycleEvents']);
});

// Konsumen: TMS (repo terpisah) — server-to-server, bukan token driver.
// Lihat App\Http\Middleware\TmsApiKey.
Route::middleware(['tms.apikey', 'throttle:60,1'])->prefix('tms')->group(function () {
    Route::get('/fleet-positions', [TmsController::class, 'fleetPositions']);
    Route::get('/trip-metrics', [TmsController::class, 'tripMetrics']);
    Route::get('/shipments', [TmsController::class, 'shipments']);
    Route::get('/shipments/{id}', [TmsController::class, 'shipmentDetail']);
    Route::get('/shipments/{id}/audit-log', [TmsController::class, 'shipmentAuditLog']);

    // Foto dengan validasi lokasi kasar gagal (lihat TmsController::flaggedPhotos).
    Route::get('/photos/flagged', [TmsController::class, 'flaggedPhotos']);

    // Tombol darurat/SOS driver (lihat TmsController::sosAlerts).
    Route::get('/sos-alerts', [TmsController::class, 'sosAlerts']);

    // Rekap kepatuhan/perilaku driver — lihat TmsController::behaviorSummary
    // (satu driver) / fleetBehaviorSummary (lintas driver, diurutkan per
    // jumlah insiden).
    Route::get('/behavior-summary', [TmsController::class, 'fleetBehaviorSummary']);
    Route::get('/drivers/{id}/behavior-summary', [TmsController::class, 'behaviorSummary']);

    // Manajemen akun login OSPOD — lihat TmsDriverController.
    Route::get('/drivers', [TmsDriverController::class, 'index']);
    Route::get('/drivers/{id}', [TmsDriverController::class, 'show']);
    Route::post('/drivers', [TmsDriverController::class, 'store']);
    Route::patch('/drivers/{id}', [TmsDriverController::class, 'update']);
    Route::post('/drivers/{id}/reset-pin', [TmsDriverController::class, 'resetPin']);
    Route::post('/drivers/{id}/unlock', [TmsDriverController::class, 'unlock']);
});
