<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\InteractsWithPodData;
use Tests\TestCase;

/** GET /api/drivers/me/score & POST .../events/{id}/appeal — jembatan ke Penilaian Driver di TMS. */
class DriverScoreProxyTest extends TestCase
{
    use InteractsWithPodData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.tms.base_url' => 'http://tms.test/api/v1', 'services.tms.ospod_consumer_api_key' => 'fake-key']);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/drivers/me/score')->assertUnauthorized();
        $this->postJson('/api/drivers/me/score/events/1/appeal', ['reason' => 'alasan yang cukup panjang'])->assertUnauthorized();
    }

    public function test_score_is_fetched_for_the_logged_in_driver_only(): void
    {
        Sanctum::actingAs($this->createDriver(['syop_driver_id' => 691]));
        Http::fake(['tms.test/*' => Http::response(['data' => ['current' => ['final_score' => 91.5, 'grade' => 'A'], 'events' => []]])]);

        // ?syop_driver_id dari klien diabaikan — selalu id dari token.
        $this->getJson('/api/drivers/me/score?syop_driver_id=1')->assertOk()->assertJsonPath('tms_reachable', true)->assertJsonPath('data.current.grade', 'A');
        Http::assertSent(fn ($r) => $r->hasHeader('X-OSPOD-Api-Key', 'fake-key') && $r['syop_driver_id'] == 691);
    }

    public function test_score_reports_tms_unreachable_instead_of_failing(): void
    {
        Sanctum::actingAs($this->createDriver(['syop_driver_id' => 691]));
        Http::fake(['tms.test/*' => Http::response('boom', 500)]);

        $this->getJson('/api/drivers/me/score')->assertOk()->assertJsonPath('tms_reachable', false)->assertJsonPath('data', null);
    }

    public function test_appeal_is_forwarded_with_own_driver_id_and_validated(): void
    {
        Sanctum::actingAs($this->createDriver(['syop_driver_id' => 691]));
        Http::fake(['tms.test/*' => Http::sequence()->push(['data' => ['status' => 'PENDING']], 201)->push(['message' => 'Event ini sudah pernah dibanding.'], 422)]);

        $this->postJson('/api/drivers/me/score/events/55/appeal', ['reason' => 'pendek'])->assertStatus(422);
        $this->postJson('/api/drivers/me/score/events/55/appeal', ['reason' => 'GPS meloncat di terowongan, saya tidak ngebut'])->assertCreated();
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['syop_driver_id'] == 691 && $r['event_id'] == 55);

        $this->postJson('/api/drivers/me/score/events/55/appeal', ['reason' => 'GPS meloncat di terowongan, saya tidak ngebut'])->assertStatus(422)->assertJsonPath('message', 'Event ini sudah pernah dibanding.');
    }
}
