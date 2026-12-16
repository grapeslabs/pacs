<?php

namespace Database\Seeders;

use App\Models\GuestTerminal;
use Illuminate\Database\Seeder;

class GuestTerminalSeeder extends Seeder
{
    public function run(): void
    {
        $terminals = [
            [
                'name' => 'Терминал КПП-1',
                'is_active' => true,
                'last_seen_at' => now()->subMinutes(2),
            ],
            [
                'name' => 'Терминал КПП-2',
                'is_active' => true,
                'last_seen_at' => now()->subHours(1),
            ],
            [
                'name' => 'Терминал ресепшн',
                'is_active' => true,
                'last_seen_at' => now()->subMinutes(15),
            ],
            [
                'name' => 'Терминал склада (резерв)',
                'is_active' => false,
                'last_seen_at' => now()->subDays(4),
            ],
        ];

        foreach ($terminals as $i => $terminal) {
            $model = GuestTerminal::create($terminal + [
                'created_at' => now()->subDays(rand(10, 200)),
                'updated_at' => now()->subDays(rand(1, 10)),
            ]);

            if ($i === 0) {
                $model->assignPairingCode();
                $model->save();
            }
        }

        $this->command->info('✅ Создано гостевых терминалов: ' . GuestTerminal::count());
    }
}
