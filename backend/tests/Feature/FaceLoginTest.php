<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

class FaceLoginTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    private function vec(float $base = 0.1, float $shift = 0.0): array
    {
        return array_map(fn ($i) => $base + ($i % 7) * 0.01 + $shift, range(0, 127));
    }

    public function test_enroll_then_face_login_succeeds(): void
    {
        $d = $this->createDriver(['no_telepon' => '081234567890']);
        Sanctum::actingAs($d);
        $this->postJson('/api/drivers/me/face', ['descriptor' => $this->vec()])->assertOk()->assertJson(['face_enrolled' => true]);
        $this->app['auth']->forgetGuards();

        $r = $this->postJson('/api/auth/face-login', ['no_telepon' => '081234567890', 'descriptor' => $this->vec(0.1, 0.01)]);
        $r->assertOk()->assertJsonStructure(['driver', 'token'])->assertJsonPath('driver.face_enrolled', true);
        $r->assertJsonMissingPath('driver.face_template');
    }

    public function test_different_face_is_rejected_and_counts_attempts(): void
    {
        $d = $this->createDriver(['no_telepon' => '081234567890']);
        Sanctum::actingAs($d);
        $this->postJson('/api/drivers/me/face', ['descriptor' => $this->vec()])->assertOk();
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/auth/face-login', ['no_telepon' => '081234567890', 'descriptor' => $this->vec(0.1, 0.2)])->assertUnprocessable();
        $this->assertSame(1, $d->fresh()->failed_face_attempts);
    }

    public function test_account_locks_after_five_failed_faces(): void
    {
        $d = $this->createDriver(['no_telepon' => '081234567890']);
        Sanctum::actingAs($d);
        $this->postJson('/api/drivers/me/face', ['descriptor' => $this->vec()])->assertOk();
        $this->app['auth']->forgetGuards();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/face-login', ['no_telepon' => '081234567890', 'descriptor' => $this->vec(0.1, 0.3)])->assertUnprocessable();
        }
        $this->postJson('/api/auth/face-login', ['no_telepon' => '081234567890', 'descriptor' => $this->vec()])->assertStatus(423);
    }

    public function test_not_enrolled_or_unknown_phone_gets_same_message(): void
    {
        $this->createDriver(['no_telepon' => '081234567890']);
        $a = $this->postJson('/api/auth/face-login', ['no_telepon' => '081234567890', 'descriptor' => $this->vec()]);
        $b = $this->postJson('/api/auth/face-login', ['no_telepon' => '080000000000', 'descriptor' => $this->vec()]);
        $a->assertUnprocessable();
        $this->assertSame($a->json('errors'), $b->json('errors'));
    }

    public function test_descriptor_must_be_128_numbers(): void
    {
        $d = $this->createDriver();
        Sanctum::actingAs($d);
        $this->postJson('/api/drivers/me/face', ['descriptor' => [0.1, 0.2]])->assertUnprocessable();
    }

    public function test_remove_face_disables_face_login(): void
    {
        $d = $this->createDriver(['no_telepon' => '081234567890']);
        Sanctum::actingAs($d);
        $this->postJson('/api/drivers/me/face', ['descriptor' => $this->vec()])->assertOk();
        $this->deleteJson('/api/drivers/me/face')->assertOk()->assertJson(['face_enrolled' => false]);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/auth/face-login', ['no_telepon' => '081234567890', 'descriptor' => $this->vec()])->assertUnprocessable();
    }

    private function enrol(string $phone, array $v): void
    {
        $d = $this->createDriver(['no_telepon' => $phone]);
        Sanctum::actingAs($d);
        $this->postJson('/api/drivers/me/face', ['descriptor' => $v])->assertOk();
        $this->app['auth']->forgetGuards();
    }

    private function far(float $b): array
    {
        return array_map(fn ($i) => $b + (($i * 7) % 11) * 0.02, range(0, 127));
    }

    public function test_login_without_phone_identifies_the_right_driver(): void
    {
        $this->enrol('0811', $this->vec(0.1));
        $this->enrol('0822', $this->far(0.6));
        $r = $this->postJson('/api/auth/face-login', ['descriptor' => $this->vec(0.1, 0.005)]);
        $r->assertOk()->assertJsonPath('driver.no_telepon', '0811');
    }

    public function test_login_without_phone_rejects_unknown_face(): void
    {
        $this->enrol('0811', $this->vec(0.1));
        $this->postJson('/api/auth/face-login', ['descriptor' => $this->far(1.5)])->assertUnprocessable();
    }

    public function test_login_without_phone_rejects_ambiguous_match(): void
    {
        $this->enrol('0811', $this->vec(0.1));
        $this->enrol('0822', $this->vec(0.1, 0.002)); // dua wajah nyaris identik → ambigu
        $this->postJson('/api/auth/face-login', ['descriptor' => $this->vec(0.1, 0.001)])->assertUnprocessable();
    }

    public function test_login_without_phone_skips_inactive_driver(): void
    {
        $this->enrol('0811', $this->vec(0.1));
        \App\Models\PodDriver::where('no_telepon', '0811')->update(['is_active' => false]);
        $this->postJson('/api/auth/face-login', ['descriptor' => $this->vec(0.1)])->assertUnprocessable();
    }

    public function test_enroll_not_blocked_by_other_authenticated_traffic(): void
    {
        $d = $this->createDriver(['no_telepon' => '081234567890']);
        Sanctum::actingAs($d);
        for ($i = 0; $i < 15; $i++) { // lalu lintas biasa (beranda auto-refresh) tidak boleh menghabiskan kuota pendaftaran
            $this->getJson('/api/drivers/me')->assertOk();
        }
        $this->postJson('/api/drivers/me/face', ['descriptor' => $this->vec()])->assertOk();
    }
}
