<?php

namespace Database\Seeders;

use App\Models\Guest;
use Illuminate\Database\Seeder;

class GuestSeeder extends Seeder
{
    const GUESTS_COUNT = 18;

    public function run(): void
    {
        $courierServices = ['Яндекс Доставка', 'СДЭК', 'Ozon Роуд', 'Wildberries', 'Dostavista'];

        for ($i = 0; $i < self::GUESTS_COUNT; $i++) {
            $isCourier = $i < 8;

            Guest::create([
                'external_id' => $isCourier ? strtoupper(fake()->bothify('??-######')) : null,
                'full_name' => fake()->name(),
                'phone' => fake()->e164PhoneNumber(),
                'document' => fake()->randomElement(['Паспорт РФ', 'Паспорт РФ', 'Вод. удостоверение', 'Служебное удостоверение']) . ' ' . fake()->numberBetween(1000, 9999) . ' ' . fake()->numberBetween(100000, 999999),
                'comment' => $isCourier
                    ? 'Курьер службы «' . fake()->randomElement($courierServices) . '», доставка по пропускам'
                    : fake()->randomElement([null, null, 'Пришёл на собеседование', 'Партнёр по договору', 'Ремонт оборудования', 'Представитель арендатора']),
                'entry_start' => $i % 3 === 0 ? now()->subHours(rand(1, 5)) : null,
                'entry_end' => $i % 3 === 0 ? now()->addHours(rand(2, 8)) : null,
                'created_at' => now()->subDays(rand(0, 90))->setTime(rand(8, 19), rand(0, 59)),
                'updated_at' => now()->subHours(rand(0, 48)),
            ]);
        }

        Guest::create([
            'external_id' => 'YD-DEMO-001',
            'full_name' => 'Демо-курьер Яндекс Доставки',
            'phone' => '+79990001122',
            'document' => 'Паспорт РФ 1234 567890',
            'comment' => 'Тестовый курьер для проверки демо-режима',
            'entry_start' => now()->startOfDay(),
            'entry_end' => now()->endOfDay(),
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subHours(1),
        ]);

        $this->command->info('✅ Создано гостей: ' . Guest::count());
    }
}
