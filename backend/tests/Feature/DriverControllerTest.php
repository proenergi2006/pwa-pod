<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

class DriverControllerTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    public function test_me_returns_current_driver(): void
    {
        $driver = $this->createDriver(['nama' => 'BAMBANG']);
        Sanctum::actingAs($driver);

        $this->getJson('/api/drivers/me')
            ->assertOk()
            ->assertJson(['nama' => 'BAMBANG']);
    }

    /**
     * proenergi (pro_master_driver.photo) sekarang read-only — driver tidak
     * bisa ganti foto profilnya di sana lewat app ini. foto_path lokal
     * (migration add_foto_path_to_pod_drivers_table) HARUS menang begitu
     * driver upload sendiri, lihat DriverResource.
     */
    public function test_update_photo_stores_file_and_is_reflected_in_foto_url(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        Sanctum::actingAs($driver);

        $response = $this->postJson('/api/drivers/me/photo', [
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
        ]);

        $response->assertOk();
        $path = $driver->fresh()->foto_path;
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
        $response->assertJsonPath('foto_url', Storage::disk('public')->url($path));
    }

    public function test_update_photo_replaces_and_deletes_previous_file(): void
    {
        Storage::fake('public');

        $driver = $this->createDriver();
        Sanctum::actingAs($driver);

        $this->postJson('/api/drivers/me/photo', [
            'photo' => UploadedFile::fake()->image('first.jpg'),
        ])->assertOk();
        $firstPath = $driver->fresh()->foto_path;

        $this->postJson('/api/drivers/me/photo', [
            'photo' => UploadedFile::fake()->image('second.jpg'),
        ])->assertOk();
        $secondPath = $driver->fresh()->foto_path;

        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);
    }

    public function test_update_photo_rejects_non_image_file(): void
    {
        $driver = $this->createDriver();
        Sanctum::actingAs($driver);

        $this->postJson('/api/drivers/me/photo', [
            'photo' => UploadedFile::fake()->create('document.pdf', 100),
        ])->assertUnprocessable();
    }

    public function test_driver_routes_require_authentication(): void
    {
        $this->getJson('/api/drivers/me')->assertUnauthorized();
        $this->postJson('/api/drivers/me/photo', [])->assertUnauthorized();
    }
}
