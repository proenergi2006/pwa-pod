<?php

namespace Tests\Feature;

use App\Models\PodNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/**
 * Notifikasi in-app driver (lihat migration create_pod_notifications_table
 * & DriverNotificationController) — menutup bel di home_screen.dart yang
 * sebelumnya cuma dialog statis "belum ada notifikasi".
 */
class DriverNotificationControllerTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    public function test_index_requires_authentication(): void
    {
        $this->getJson('/api/drivers/me/notifications')->assertUnauthorized();
    }

    public function test_index_lists_only_this_drivers_notifications(): void
    {
        $driver = $this->createDriver();
        $otherDriver = $this->createDriver();

        PodNotification::create(['pod_driver_id' => $driver->id, 'type' => 'pin_reset', 'title' => 'A', 'body' => 'A']);
        PodNotification::create(['pod_driver_id' => $otherDriver->id, 'type' => 'pin_reset', 'title' => 'B', 'body' => 'B']);

        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/drivers/me/notifications');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.title', 'A');
    }

    public function test_index_reports_unread_count(): void
    {
        $driver = $this->createDriver();
        PodNotification::create(['pod_driver_id' => $driver->id, 'type' => 'pin_reset', 'title' => 'A', 'body' => 'A']);
        PodNotification::create(['pod_driver_id' => $driver->id, 'type' => 'pin_reset', 'title' => 'B', 'body' => 'B', 'read_at' => now()]);

        Sanctum::actingAs($driver);

        $response = $this->getJson('/api/drivers/me/notifications');

        $response->assertOk();
        $response->assertJsonPath('meta.unread_count', 1);
    }

    public function test_mark_read_updates_read_at(): void
    {
        $driver = $this->createDriver();
        $notification = PodNotification::create(['pod_driver_id' => $driver->id, 'type' => 'pin_reset', 'title' => 'A', 'body' => 'A']);

        Sanctum::actingAs($driver);

        $this->postJson("/api/drivers/me/notifications/{$notification->id}/read")->assertOk();

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_mark_read_rejects_other_drivers_notification(): void
    {
        $driver = $this->createDriver();
        $otherDriver = $this->createDriver();
        $notification = PodNotification::create(['pod_driver_id' => $otherDriver->id, 'type' => 'pin_reset', 'title' => 'A', 'body' => 'A']);

        Sanctum::actingAs($driver);

        $this->postJson("/api/drivers/me/notifications/{$notification->id}/read")->assertNotFound();
        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_mark_all_read_marks_every_unread_notification(): void
    {
        $driver = $this->createDriver();
        PodNotification::create(['pod_driver_id' => $driver->id, 'type' => 'pin_reset', 'title' => 'A', 'body' => 'A']);
        PodNotification::create(['pod_driver_id' => $driver->id, 'type' => 'pin_reset', 'title' => 'B', 'body' => 'B']);

        Sanctum::actingAs($driver);

        $this->postJson('/api/drivers/me/notifications/read-all')->assertOk();

        $this->assertSame(0, PodNotification::where('pod_driver_id', $driver->id)->whereNull('read_at')->count());
    }
}
