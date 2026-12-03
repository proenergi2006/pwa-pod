<?php

namespace Tests\Feature;

use App\Models\PodNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/**
 * Manajemen akun login OSPOD lewat TMS — menutup gap yang sebelumnya cuma
 * bisa dilakukan admin lewat `php artisan pod:provision-driver` manual di
 * server (lihat catatan di TmsDriverController & mobile/login_screen.dart).
 */
class TmsDriverControllerTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.tms.api_key' => 'test-tms-key']);
    }

    public function test_index_requires_api_key(): void
    {
        $this->getJson('/api/tms/drivers')->assertUnauthorized();
    }

    public function test_index_lists_provisioned_drivers(): void
    {
        $this->createDriver(['nama' => 'BAMBANG', 'no_telepon' => '081111111111']);
        $this->createDriver(['nama' => 'SUTRISNO', 'no_telepon' => '081222222222']);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/drivers');

        $response->assertOk();
        $response->assertJsonCount(2);
    }

    public function test_index_never_exposes_pin_hash(): void
    {
        $this->createDriver();

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/drivers');

        $response->assertOk();
        $response->assertJsonMissingPath('0.pin_hash');
    }

    public function test_index_search_matches_nama_or_no_telepon(): void
    {
        $this->createDriver(['nama' => 'BAMBANG', 'no_telepon' => '081111111111']);
        $this->createDriver(['nama' => 'SUTRISNO', 'no_telepon' => '081222222222']);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson('/api/tms/drivers?search=bambang');

        $response->assertOk();
        $response->assertJsonCount(1);
        $response->assertJsonPath('0.nama', 'BAMBANG');
    }

    public function test_show_returns_single_driver(): void
    {
        $driver = $this->createDriver(['nama' => 'BAMBANG']);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->getJson("/api/tms/drivers/{$driver->id}");

        $response->assertOk();
        $response->assertJsonPath('nama', 'BAMBANG');
    }

    public function test_store_provisions_new_driver_account(): void
    {
        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->postJson('/api/tms/drivers', [
                'syop_driver_id' => 555,
                'nama' => 'DRIVER BARU',
                'no_telepon' => '081333333333',
                'pin' => '123456',
            ]);

        $response->assertCreated();
        $response->assertJsonPath('nama', 'DRIVER BARU');
        $response->assertJsonPath('is_active', true);
        $this->assertDatabaseHas('pod_drivers', [
            'syop_driver_id' => 555,
            'no_telepon' => '081333333333',
        ]);
    }

    public function test_store_hashes_pin_so_driver_can_login(): void
    {
        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->postJson('/api/tms/drivers', [
                'syop_driver_id' => 555,
                'nama' => 'DRIVER BARU',
                'no_telepon' => '081333333333',
                'pin' => '123456',
            ])->assertCreated();

        $this->postJson('/api/auth/login', [
            'no_telepon' => '081333333333',
            'pin' => '123456',
        ])->assertOk();
    }

    public function test_store_re_provisioning_same_syop_driver_id_updates_instead_of_duplicating(): void
    {
        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->postJson('/api/tms/drivers', [
                'syop_driver_id' => 555,
                'nama' => 'NAMA LAMA',
                'no_telepon' => '081333333333',
                'pin' => '111111',
            ])->assertCreated();

        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->postJson('/api/tms/drivers', [
                'syop_driver_id' => 555,
                'nama' => 'NAMA BARU',
                'no_telepon' => '081333333333',
                'pin' => '222222',
            ])->assertCreated();

        $this->assertDatabaseCount('pod_drivers', 1);
        $this->assertDatabaseHas('pod_drivers', ['syop_driver_id' => 555, 'nama' => 'NAMA BARU']);
    }

    public function test_store_rejects_no_telepon_already_used_by_another_driver(): void
    {
        $this->createDriver(['syop_driver_id' => 1, 'no_telepon' => '081111111111']);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->postJson('/api/tms/drivers', [
                'syop_driver_id' => 2,
                'nama' => 'DRIVER LAIN',
                'no_telepon' => '081111111111',
                'pin' => '123456',
            ]);

        $response->assertStatus(422);
    }

    public function test_store_rejects_pin_shorter_than_6_digits(): void
    {
        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->postJson('/api/tms/drivers', [
                'syop_driver_id' => 555,
                'nama' => 'DRIVER BARU',
                'no_telepon' => '081333333333',
                'pin' => '123',
            ]);

        $response->assertStatus(422);
    }

    public function test_store_rejects_non_numeric_pin(): void
    {
        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->postJson('/api/tms/drivers', [
                'syop_driver_id' => 555,
                'nama' => 'DRIVER BARU',
                'no_telepon' => '081333333333',
                'pin' => 'abcdef',
            ]);

        $response->assertStatus(422);
    }

    public function test_update_changes_no_telepon_and_active_status(): void
    {
        $driver = $this->createDriver(['no_telepon' => '081111111111', 'is_active' => true]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->patchJson("/api/tms/drivers/{$driver->id}", [
                'no_telepon' => '081999999999',
                'is_active' => false,
            ]);

        $response->assertOk();
        $response->assertJsonPath('no_telepon', '081999999999');
        $response->assertJsonPath('is_active', false);
    }

    public function test_update_does_not_change_pin(): void
    {
        $driver = $this->createDriver(['no_telepon' => '081111111111']);
        $originalHash = $driver->pin_hash;

        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->patchJson("/api/tms/drivers/{$driver->id}", ['is_active' => false])
            ->assertOk();

        $this->assertSame($originalHash, $driver->fresh()->pin_hash);
    }

    public function test_update_notifies_driver_when_deactivated(): void
    {
        $driver = $this->createDriver(['is_active' => true]);

        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->patchJson("/api/tms/drivers/{$driver->id}", ['is_active' => false])
            ->assertOk();

        $this->assertDatabaseHas('pod_notifications', [
            'pod_driver_id' => $driver->id,
            'type' => 'account_deactivated',
        ]);
    }

    public function test_update_does_not_notify_when_already_inactive(): void
    {
        $driver = $this->createDriver(['is_active' => false]);

        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->patchJson("/api/tms/drivers/{$driver->id}", ['is_active' => false])
            ->assertOk();

        $this->assertDatabaseCount('pod_notifications', 0);
    }

    public function test_update_does_not_notify_when_only_phone_changes(): void
    {
        $driver = $this->createDriver(['is_active' => true]);

        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->patchJson("/api/tms/drivers/{$driver->id}", ['no_telepon' => '081999999999'])
            ->assertOk();

        $this->assertDatabaseCount('pod_notifications', 0);
    }

    public function test_update_notifies_when_reactivating_then_deactivating_again(): void
    {
        $driver = $this->createDriver(['is_active' => false]);

        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->patchJson("/api/tms/drivers/{$driver->id}", ['is_active' => true])
            ->assertOk();
        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->patchJson("/api/tms/drivers/{$driver->id}", ['is_active' => false])
            ->assertOk();

        $this->assertDatabaseCount('pod_notifications', 1);
    }

    public function test_reset_pin_changes_pin_and_clears_lockout(): void
    {
        $driver = $this->createDriver([
            'no_telepon' => '081111111111',
            'pin_hash' => Hash::make('111111'),
            'failed_pin_attempts' => 5,
            'locked_until' => now()->addMinutes(15),
        ]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->postJson("/api/tms/drivers/{$driver->id}/reset-pin", ['pin' => '999999']);

        $response->assertOk();
        $response->assertJsonPath('failed_pin_attempts', 0);
        $response->assertJsonPath('is_locked', false);

        // PIN lama tidak lagi berfungsi, PIN baru berfungsi.
        $this->postJson('/api/auth/login', [
            'no_telepon' => '081111111111',
            'pin' => '111111',
        ])->assertStatus(422);

        $this->postJson('/api/auth/login', [
            'no_telepon' => '081111111111',
            'pin' => '999999',
        ])->assertOk();
    }

    public function test_reset_pin_notifies_driver_without_leaking_new_pin(): void
    {
        $driver = $this->createDriver(['no_telepon' => '081111111111']);

        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->postJson("/api/tms/drivers/{$driver->id}/reset-pin", ['pin' => '999999'])
            ->assertOk();

        $notification = PodNotification::where('pod_driver_id', $driver->id)->where('type', 'pin_reset')->first();
        $this->assertNotNull($notification);
        $this->assertStringNotContainsString('999999', $notification->body);
    }

    public function test_unlock_does_not_notify_driver(): void
    {
        $driver = $this->createDriver(['failed_pin_attempts' => 5, 'locked_until' => now()->addMinutes(15)]);

        $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->postJson("/api/tms/drivers/{$driver->id}/unlock")
            ->assertOk();

        $this->assertDatabaseCount('pod_notifications', 0);
    }

    public function test_reset_pin_rejects_invalid_pin(): void
    {
        $driver = $this->createDriver();

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->postJson("/api/tms/drivers/{$driver->id}/reset-pin", ['pin' => '12']);

        $response->assertStatus(422);
    }

    public function test_unlock_clears_lockout_without_changing_pin(): void
    {
        $driver = $this->createDriver([
            'no_telepon' => '081111111111',
            'pin_hash' => Hash::make('123456'),
            'failed_pin_attempts' => 5,
            'locked_until' => now()->addMinutes(15),
        ]);

        $response = $this->withHeader('X-TMS-Api-Key', 'test-tms-key')
            ->postJson("/api/tms/drivers/{$driver->id}/unlock");

        $response->assertOk();
        $response->assertJsonPath('failed_pin_attempts', 0);
        $response->assertJsonPath('is_locked', false);

        // PIN lama TETAP berfungsi (beda dari reset-pin).
        $this->postJson('/api/auth/login', [
            'no_telepon' => '081111111111',
            'pin' => '123456',
        ])->assertOk();
    }
}
