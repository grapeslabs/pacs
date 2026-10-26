<?php

namespace Tests\Feature\Api\V1\GuestTerminal;

use App\Models\Guest;
use App\Models\GuestTerminal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GuestTerminalFlowTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '79991234567';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = 'test-device-token';
        GuestTerminal::factory()->paired($this->token)->create();
    }

    private function headers(): array
    {
        return ['X-Device-Token' => $this->token];
    }

    public function test_config_returns_device_without_organization_list(): void
    {
        $device = GuestTerminal::factory()->paired('another-token')->create(['name' => 'Ресепшен']);

        $response = $this->getJson('/api/v1/guest-terminal/config', ['X-Device-Token' => 'another-token'])
            ->assertStatus(200);

        $this->assertSame(['id', 'name'], array_keys($response->json('device')));
        $this->assertSame($device->name, $response->json('device.name'));
        $this->assertArrayNotHasKey('organizations', $response->json());
    }

    public function test_auth_returns_no_content_inside_entry_window(): void
    {
        Guest::factory()->create(['phone' => self::PHONE]);

        $this->postJson('/api/v1/guest-terminal/guests/auth', [
            'phone' => self::PHONE,
        ], $this->headers())->assertStatus(204);
    }

    public function test_auth_normalizes_phone(): void
    {
        Guest::factory()->create(['phone' => self::PHONE]);

        $this->postJson('/api/v1/guest-terminal/guests/auth', [
            'phone' => '+7 (999) 123-45-67',
        ], $this->headers())->assertStatus(204);
    }

    public function test_auth_returns_404_for_unknown_phone(): void
    {
        $this->postJson('/api/v1/guest-terminal/guests/auth', [
            'phone' => '79990000000',
        ], $this->headers())->assertStatus(404);
    }

    public function test_auth_returns_403_before_window_starts(): void
    {
        Guest::factory()->notStarted()->create(['phone' => self::PHONE]);

        $this->postJson('/api/v1/guest-terminal/guests/auth', [
            'phone' => self::PHONE,
        ], $this->headers())->assertStatus(403);
    }

    public function test_auth_returns_410_after_window_ends(): void
    {
        Guest::factory()->expired()->create(['phone' => self::PHONE]);

        $this->postJson('/api/v1/guest-terminal/guests/auth', [
            'phone' => self::PHONE,
        ], $this->headers())->assertStatus(410);
    }

    public function test_auth_validates_payload(): void
    {
        $this->postJson('/api/v1/guest-terminal/guests/auth', [], $this->headers())
            ->assertStatus(422);
    }

    public function test_confirm_accepts_code_and_returns_guest_data(): void
    {
        $guest = Guest::factory()->create(['phone' => self::PHONE]);

        $response = $this->postJson('/api/v1/guest-terminal/guests/confirm', [
            'phone' => self::PHONE,
            'code' => '0000',
        ], $this->headers())
            ->assertStatus(200)
            ->assertJsonPath('status', 'accepted')
            ->assertJsonPath('guest_id', $guest->id);

        $this->assertSame($guest->full_name, $response->json('guest_data.full_name'));
    }

    public function test_confirm_rejects_wrong_code(): void
    {
        config(['otp.default' => 'falsy']);
        Guest::factory()->create(['phone' => self::PHONE]);

        $this->postJson('/api/v1/guest-terminal/guests/confirm', [
            'phone' => self::PHONE,
            'code' => '0000',
        ], $this->headers())
            ->assertStatus(200)
            ->assertJsonPath('status', 'rejected');
    }

    public function test_confirm_returns_404_without_auth_request(): void
    {
        $this->postJson('/api/v1/guest-terminal/guests/confirm', [
            'phone' => '79990000000',
            'code' => '0000',
        ], $this->headers())->assertStatus(404);
    }

    public function test_store_photos_saves_files_and_updates_guest(): void
    {
        Storage::fake('public');
        $guest = Guest::factory()->create(['phone' => self::PHONE]);

        $this->postJson("/api/v1/guest-terminal/guests/{$guest->id}/photos", [
            'photos' => array_map(
                function (int $i) {
                    $payload = base64_encode('photo-' . $i);

                    return ['photo' => $i === 1 ? 'data:image/jpeg;base64,' . $payload : $payload];
                },
                range(1, 6)
            ),
        ], $this->headers())->assertStatus(204);

        $photos = $guest->fresh()->photo;

        $this->assertCount(6, $photos);

        foreach ($photos as $path) {
            Storage::disk('public')->assertExists($path);
            $this->assertStringStartsWith('guests/photos/', $path);
        }

        $this->assertSame('photo-1', Storage::disk('public')->get($photos[0]));
        $this->assertSame('photo-2', Storage::disk('public')->get($photos[1]));
    }

    public function test_store_photos_returns_404_for_unknown_guest(): void
    {
        $this->postJson('/api/v1/guest-terminal/guests/999/photos', [
            'photos' => [['photo' => base64_encode('photo')]],
        ], $this->headers())->assertStatus(404);
    }

    public function test_confirm_returns_403_before_window_starts(): void
    {
        Guest::factory()->notStarted()->create(['phone' => self::PHONE]);

        $this->postJson('/api/v1/guest-terminal/guests/confirm', [
            'phone' => self::PHONE,
            'code' => '0000',
        ], $this->headers())->assertStatus(403);
    }

    public function test_confirm_returns_410_after_window_ends(): void
    {
        Guest::factory()->expired()->create(['phone' => self::PHONE]);

        $this->postJson('/api/v1/guest-terminal/guests/confirm', [
            'phone' => self::PHONE,
            'code' => '0000',
        ], $this->headers())->assertStatus(410);
    }

    public function test_auth_is_rate_limited(): void
    {
        Guest::factory()->create(['phone' => self::PHONE]);

        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/v1/guest-terminal/guests/auth', [
                'phone' => self::PHONE,
            ], $this->headers());
        }

        $this->postJson('/api/v1/guest-terminal/guests/auth', [
            'phone' => self::PHONE,
        ], $this->headers())->assertStatus(429);
    }

    public function test_confirm_is_rate_limited(): void
    {
        Guest::factory()->create(['phone' => self::PHONE]);

        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/v1/guest-terminal/guests/confirm', [
                'phone' => self::PHONE,
                'code' => '0000',
            ], $this->headers());
        }

        $this->postJson('/api/v1/guest-terminal/guests/confirm', [
            'phone' => self::PHONE,
            'code' => '0000',
        ], $this->headers())->assertStatus(429);
    }

    public function test_store_photos_validates_payload(): void
    {
        $guest = Guest::factory()->create(['phone' => self::PHONE]);

        $this->postJson("/api/v1/guest-terminal/guests/{$guest->id}/photos", [
            'photos' => [],
        ], $this->headers())->assertStatus(422);

        $this->postJson("/api/v1/guest-terminal/guests/{$guest->id}/photos", [
            'photos' => [['photo' => 12345]],
        ], $this->headers())->assertStatus(422);

        $this->postJson("/api/v1/guest-terminal/guests/{$guest->id}/photos", [
            'photos' => [['photo' => 'not-a-base64!!!']],
        ], $this->headers())->assertStatus(422);

        $this->postJson("/api/v1/guest-terminal/guests/{$guest->id}/photos", [
            'photos' => [['avatar' => base64_encode('photo')]],
        ], $this->headers())->assertStatus(422);

        $this->postJson("/api/v1/guest-terminal/guests/{$guest->id}/photos", [
            'photos' => array_fill(0, 9, ['photo' => base64_encode('photo')]),
        ], $this->headers())->assertStatus(422);

        $this->assertNull($guest->fresh()->photo);
    }

    public function test_guest_endpoints_require_device_token(): void
    {
        $this->getJson('/api/v1/guest-terminal/config')->assertStatus(401);

        $this->postJson('/api/v1/guest-terminal/guests/auth', [
            'phone' => self::PHONE,
        ])->assertStatus(401);
    }
}
