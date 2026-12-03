<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    public function test_login_succeeds_with_correct_credentials(): void
    {
        $driver = $this->createDriver(['no_telepon' => '081234567890']);

        $response = $this->postJson('/api/auth/login', [
            'no_telepon' => '081234567890',
            'pin' => '123456',
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['driver', 'token']);
        $response->assertJsonMissingPath('driver.pin_hash');
    }

    public function test_login_fails_with_wrong_pin(): void
    {
        $this->createDriver(['no_telepon' => '081234567890']);

        $this->postJson('/api/auth/login', [
            'no_telepon' => '081234567890',
            'pin' => '000000',
        ])->assertUnprocessable();
    }

    public function test_login_fails_for_inactive_driver(): void
    {
        $this->createDriver(['no_telepon' => '081234567890', 'is_active' => false]);

        $this->postJson('/api/auth/login', [
            'no_telepon' => '081234567890',
            'pin' => '123456',
        ])->assertUnprocessable();
    }

    /**
     * AuthController::MAX_ATTEMPTS = 5. Percobaan gagal ke-5 mengunci akun
     * self::LOCK_MINUTES (15 menit) — mencegah brute-force PIN 6 digit yang
     * kalau tidak dibatasi cuma butuh maksimum 1 juta percobaan.
     */
    public function test_account_locks_after_five_failed_attempts(): void
    {
        $driver = $this->createDriver(['no_telepon' => '081234567890']);

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/auth/login', [
                'no_telepon' => '081234567890',
                'pin' => '000000',
            ])->assertUnprocessable();
        }

        $this->assertSame(4, $driver->fresh()->failed_pin_attempts);
        $this->assertNull($driver->fresh()->locked_until);

        // Percobaan ke-5: masih ditolak sebagai PIN salah (bukan pesan lockout),
        // tapi locked_until sudah harus terisi.
        $this->postJson('/api/auth/login', [
            'no_telepon' => '081234567890',
            'pin' => '000000',
        ])->assertUnprocessable();

        $this->assertNotNull($driver->fresh()->locked_until);

        // Percobaan ke-6, walau PIN BENAR, harus tetap ditolak (423) karena terkunci.
        $response = $this->postJson('/api/auth/login', [
            'no_telepon' => '081234567890',
            'pin' => '123456',
        ]);
        $response->assertStatus(423);
    }

    public function test_successful_login_resets_failed_attempts(): void
    {
        $driver = $this->createDriver(['no_telepon' => '081234567890']);

        $this->postJson('/api/auth/login', [
            'no_telepon' => '081234567890',
            'pin' => 'salah1',
        ])->assertUnprocessable();
        $this->assertSame(1, $driver->fresh()->failed_pin_attempts);

        $this->postJson('/api/auth/login', [
            'no_telepon' => '081234567890',
            'pin' => '123456',
        ])->assertOk();

        $this->assertSame(0, $driver->fresh()->failed_pin_attempts);
    }

    public function test_logout_revokes_current_token(): void
    {
        // Sanctum::actingAs() assigns a TransientToken (no delete() support) —
        // AuthController::logout() calls currentAccessToken()->delete(), so a
        // real persisted token via createToken() is needed here to exercise it.
        $driver = $this->createDriver();
        $token = $driver->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * Sebelumnya tidak ada throttle sama sekali di route manapun — lockout
     * per akun di controller tidak menghalangi endpoint /auth/login itu
     * sendiri dihajar lintas banyak nomor telepon berbeda dari satu sumber.
     * routes/api.php sekarang menerapkan throttle:10,1 khusus di route ini.
     */
    public function test_login_endpoint_is_rate_limited_per_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/auth/login', [
                'no_telepon' => '089999999999',
                'pin' => '000000',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/auth/login', [
            'no_telepon' => '089999999999',
            'pin' => '000000',
        ])->assertStatus(429);
    }
}
