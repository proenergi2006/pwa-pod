<?php

namespace App\Providers;

use App\Models\PersonalAccessToken;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Lihat App\Models\PersonalAccessToken untuk alasannya — mencegah
        // token driver ditulis ke database operasional secara tidak sengaja.
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Laravel membungkus JsonResource/ResourceCollection top-level dalam
        // {"data": ...} secara default. Klien Flutter (ShipmentRepository,
        // AuthRepository.me) mem-parsing response.data langsung tanpa expect
        // wrapper ini — ditemukan sebagai crash nyata saat pertama kali
        // dijalankan di emulator ("_Map is not a subtype of List"). Matikan
        // wrapping secara global supaya kontrak API konsisten di semua endpoint.
        JsonResource::withoutWrapping();
    }
}
