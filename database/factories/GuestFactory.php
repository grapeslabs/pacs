<?php

namespace Database\Factories;

use App\Models\Guest;
use Illuminate\Database\Eloquent\Factories\Factory;

class GuestFactory extends Factory
{
    protected $model = Guest::class;

    public function definition(): array
    {
        return [
            'full_name' => $this->faker->name('male'),
            'phone' => '79' . $this->faker->numerify('#########'),
            'entry_start' => now()->subHour(),
            'entry_end' => now()->addHour(),
        ];
    }

    public function withoutWindow(): static
    {
        return $this->state(fn () => [
            'entry_start' => null,
            'entry_end' => null,
        ]);
    }

    public function notStarted(): static
    {
        return $this->state(fn () => [
            'entry_start' => now()->addHour(),
            'entry_end' => now()->addDay(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'entry_start' => now()->subDay(),
            'entry_end' => now()->subHour(),
        ]);
    }
}
