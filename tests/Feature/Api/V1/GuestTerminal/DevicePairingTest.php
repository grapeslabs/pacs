<?php

namespace Tests\Feature\Api\V1\GuestTerminal;

use App\Models\GuestTerminal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DevicePairingTest extends TestCase
{
    use RefreshDatabase;

    private const ROUTE = '/api/v1/guest-terminal/pairing';

    public function test_valid_code_returns_token_and_device(): void
    {
        $device = GuestTerminal::factory()->withActivePairingCode()->create();

        $response = $this->postJson(self::ROUTE, ['code' => '12345678'])
            ->assertStatus(200);

        $token = $response->json('token');

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertSame($device->id, $response->json('device.id'));
        $this->assertSame($device->name, $response->json('device.name'));
        $this->assertSame(hash('sha256', $token), $device->fresh()->token_hash);
        $this->assertNotNull($device->fresh()->pairing_code_used_at);
    }

    public function test_issued_token_grants_access_to_config(): void
    {
        $device = GuestTerminal::factory()->withActivePairingCode()->create();

        $token = $this->postJson(self::ROUTE, ['code' => '12345678'])->json('token');

        $this->getJson('/api/v1/guest-terminal/config', ['X-Device-Token' => $token])
            ->assertStatus(200)
            ->assertJsonPath('device.id', $device->id);
    }

    public function test_pairing_code_is_single_use(): void
    {
        GuestTerminal::factory()->withActivePairingCode()->create();

        $this->postJson(self::ROUTE, ['code' => '12345678'])->assertStatus(200);

        $this->postJson(self::ROUTE, ['code' => '12345678'])
            ->assertStatus(404)
            ->assertJson(['message' => 'Код привязки не найден или истёк']);
    }

    public function test_rejects_expired_code(): void
    {
        GuestTerminal::factory()->withExpiredPairingCode()->create();

        $this->postJson(self::ROUTE, ['code' => '12345678'])
            ->assertStatus(404)
            ->assertJson(['message' => 'Код привязки не найден или истёк']);
    }

    public function test_rejects_unknown_code(): void
    {
        $this->postJson(self::ROUTE, ['code' => '87654321'])
            ->assertStatus(404)
            ->assertJson(['message' => 'Код привязки не найден или истёк']);
    }

    public function test_rejects_code_of_inactive_device(): void
    {
        GuestTerminal::factory()->inactive()->withActivePairingCode()->create();

        $this->postJson(self::ROUTE, ['code' => '12345678'])
            ->assertStatus(404)
            ->assertJson(['message' => 'Код привязки не найден или истёк']);
    }

    public function test_rejects_malformed_code(): void
    {
        $this->postJson(self::ROUTE, ['code' => '12345'])
            ->assertStatus(422);
    }
}
