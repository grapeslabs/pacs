<?php

namespace Tests\Feature\Api\V1\GuestTerminal;

use App\Models\GuestTerminal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerifyGuestTerminalTest extends TestCase
{
    use RefreshDatabase;

    private const PROTECTED_ROUTE = '/api/v1/guest-terminal/config';

    public function test_rejects_request_without_token(): void
    {
        $this->getJson(self::PROTECTED_ROUTE)
            ->assertStatus(401)
            ->assertJson(['message' => 'Не указан токен устройства']);
    }

    public function test_rejects_unknown_token(): void
    {
        $this->getJson(self::PROTECTED_ROUTE, ['X-Device-Token' => 'does-not-exist'])
            ->assertStatus(401)
            ->assertJson(['message' => 'Неверный токен устройства']);
    }

    public function test_rejects_deactivated_device(): void
    {
        GuestTerminal::factory()->inactive()->paired()->create();

        $this->getJson(self::PROTECTED_ROUTE, ['X-Device-Token' => 'test-device-token'])
            ->assertStatus(403)
            ->assertJson(['message' => 'Устройство деактивировано']);
    }

    public function test_accepts_valid_token(): void
    {
        $device = GuestTerminal::factory()->paired()->create();

        $this->getJson(self::PROTECTED_ROUTE, ['X-Device-Token' => 'test-device-token'])
            ->assertStatus(200)
            ->assertJsonPath('device.id', $device->id)
            ->assertJsonPath('device.name', $device->name);
    }

    public function test_touches_last_seen_at_on_first_request(): void
    {
        $device = GuestTerminal::factory()->paired()->create();

        $this->getJson(self::PROTECTED_ROUTE, ['X-Device-Token' => 'test-device-token'])->assertStatus(200);

        $this->assertNotNull($device->fresh()->last_seen_at);
    }

    public function test_does_not_touch_fresh_last_seen_at(): void
    {
        $device = GuestTerminal::factory()->paired()->create();
        $fixed = now()->subSeconds(30);
        $device->forceFill(['last_seen_at' => $fixed])->saveQuietly();

        $this->getJson(self::PROTECTED_ROUTE, ['X-Device-Token' => 'test-device-token'])->assertStatus(200);

        $this->assertEquals($fixed->timestamp, $device->fresh()->last_seen_at->timestamp);
    }

    public function test_touches_stale_last_seen_at(): void
    {
        $device = GuestTerminal::factory()->paired()->create();
        $stale = now()->subMinutes(5);
        $device->forceFill(['last_seen_at' => $stale])->saveQuietly();

        $this->getJson(self::PROTECTED_ROUTE, ['X-Device-Token' => 'test-device-token'])->assertStatus(200);

        $this->assertTrue($device->fresh()->last_seen_at->gt($stale));
    }
}
