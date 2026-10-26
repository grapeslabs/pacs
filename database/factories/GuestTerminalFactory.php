<?php

namespace Database\Factories;

use App\Models\GuestTerminal;
use Illuminate\Database\Eloquent\Factories\Factory;

class GuestTerminalFactory extends Factory
{
    protected $model = GuestTerminal::class;

    public function definition(): array
    {
        return [
            'name' => 'Терминал ' . $this->faker->word(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }

    public function withActivePairingCode(): static
    {
        return $this->state(fn () => [
            'pairing_code' => '12345678',
            'pairing_code_expires_at' => now()->addDay(),
            'pairing_code_used_at' => null,
        ]);
    }

    public function withExpiredPairingCode(): static
    {
        return $this->state(fn () => [
            'pairing_code' => '12345678',
            'pairing_code_expires_at' => now()->subHour(),
            'pairing_code_used_at' => null,
        ]);
    }

    public function withUsedPairingCode(): static
    {
        return $this->state(fn () => [
            'pairing_code' => '12345678',
            'pairing_code_expires_at' => now()->addDay(),
            'pairing_code_used_at' => now()->subHour(),
        ]);
    }

    public function paired(string $plainToken = 'test-device-token'): static
    {
        return $this->state(fn () => [
            'token_hash' => hash('sha256', $plainToken),
        ]);
    }
}
