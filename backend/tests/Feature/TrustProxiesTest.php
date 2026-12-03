<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Throttle /auth/login (10/menit per IP) harus menghitung IP KLIEN ASLI saat API ada di
 * belakang proxy tepercaya, dan tidak boleh bisa dikelabui lewat X-Forwarded-For palsu.
 */
class TrustProxiesTest extends TestCase
{
    use RefreshDatabase;

    private function attempt(string $remoteAddr, ?string $forwardedFor)
    {
        $headers = $forwardedFor ? ['X-Forwarded-For' => $forwardedFor] : [];

        return $this->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
            ->postJson('/api/auth/login', ['no_telepon' => '0800', 'pin' => '000000'], $headers);
    }

    private function exhaust(string $remoteAddr, ?string $forwardedFor): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->attempt($remoteAddr, $forwardedFor)->assertUnprocessable();
        }
    }

    public function test_trusted_proxy_gives_each_client_its_own_throttle_bucket(): void
    {
        config(['app.trusted_proxies' => '127.0.0.1']);

        $this->exhaust('127.0.0.1', '203.0.113.10');
        $this->attempt('127.0.0.1', '203.0.113.10')->assertStatus(429);

        // Klien lain di belakang proxy yang sama TIDAK ikut terkunci.
        $this->attempt('127.0.0.1', '203.0.113.99')->assertUnprocessable();
    }

    public function test_without_trusted_proxies_forwarded_header_is_ignored_so_throttle_cannot_be_evaded(): void
    {
        config(['app.trusted_proxies' => null]);

        $this->exhaust('198.51.100.7', '203.0.113.1');

        // Pemalsu mengganti X-Forwarded-For tiap request: tetap terhitung satu IP (REMOTE_ADDR).
        $this->attempt('198.51.100.7', '203.0.113.2')->assertStatus(429);
        $this->attempt('198.51.100.7', '203.0.113.3')->assertStatus(429);
    }

    public function test_forwarded_header_from_an_untrusted_source_is_ignored(): void
    {
        config(['app.trusted_proxies' => '127.0.0.1']);

        // Datang dari IP yang BUKAN proxy tepercaya -> header tidak dipercaya.
        $this->exhaust('198.51.100.7', '203.0.113.1');
        $this->attempt('198.51.100.7', '203.0.113.2')->assertStatus(429);
    }

    public function test_cidr_list_with_spaces_is_accepted(): void
    {
        config(['app.trusted_proxies' => ' 10.0.0.0/8 , 127.0.0.1 ']);

        $this->exhaust('10.1.2.3', '203.0.113.10');
        $this->attempt('10.1.2.3', '203.0.113.10')->assertStatus(429);
        $this->attempt('10.1.2.3', '203.0.113.50')->assertUnprocessable();
    }
}
