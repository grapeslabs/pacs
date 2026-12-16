<?php

namespace Database\Seeders;

use App\Models\Stream;
use App\Models\VideoWall;
use Illuminate\Database\Seeder;

class VideoWallSeeder extends Seeder
{
    public function run(): void
    {
        $streams = Stream::where('is_active', true)->pluck('id')->map(static fn ($id): int => (int) $id);

        if ($streams->isEmpty()) {
            $this->command->warn('⚠️ Нет видеопотоков, сначала выполните StreamSeeder');
            return;
        }

        $walls = [
            ['name' => 'Пост охраны — КПП', 'columns' => 2],
            ['name' => 'Операторская', 'columns' => 3],
            ['name' => 'Кабинет СБ', 'columns' => 1],
        ];

        foreach ($walls as $index => $wall) {
            $shuffled = $streams->shuffle()->values();
            $chunks = $shuffled->split($wall['columns']);
            $layout = [];

            foreach ($chunks as $chunk) {
                if ($chunk->isEmpty()) {
                    continue;
                }

                $layout[] = [
                    'w' => 1,
                    'items' => $chunk->map(static fn ($id): array => ['id' => $id, 'h' => 1])->all(),
                ];
            }

            VideoWall::create([
                'name' => $wall['name'],
                'layout' => $layout,
                'sort' => $index + 1,
                'created_at' => now()->subDays(rand(10, 200)),
                'updated_at' => now()->subDays(rand(1, 10)),
            ]);
        }

        $this->command->info('✅ Создано видеостен: ' . VideoWall::count());
    }
}
