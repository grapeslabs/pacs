<?php

namespace Database\Seeders;

use App\Models\Stream;
use Illuminate\Database\Seeder;

class StreamSeeder extends Seeder
{
    const STREAMS_COUNT = 12;

    public function run(): void
    {
        $cameras = [
            ['name' => 'КПП-1 — въезд', 'location' => 'КПП-1'],
            ['name' => 'КПП-1 — выезд', 'location' => 'КПП-1'],
            ['name' => 'КПП-2 — въезд', 'location' => 'КПП-2'],
            ['name' => 'Парковка — общий вид', 'location' => 'Парковка'],
            ['name' => 'Парковка — подземная', 'location' => 'Парковка -1'],
            ['name' => 'Холл — турникеты', 'location' => '1 этаж, холл'],
            ['name' => 'Холл — ресепшн', 'location' => '1 этаж, холл'],
            ['name' => 'Коридор — 2 этаж', 'location' => '2 этаж'],
            ['name' => 'Склад — ворота', 'location' => 'Склад'],
            ['name' => 'Склад — внутр. зона', 'location' => 'Склад'],
            ['name' => 'Периметр — запад', 'location' => 'Периметр'],
            ['name' => 'Периметр — восток', 'location' => 'Периметр'],
        ];

        foreach ($cameras as $i => $camera) {
            Stream::withoutEvents(fn () => Stream::create([
                'uid' => sprintf('cam-%03d', $i + 1),
                'name' => $camera['name'],
                'location' => $camera['location'],
                'rtsp' => sprintf('rtsp://demo:demo@192.168.%d.%d:554/stream1', 1 + intdiv($i, 4), 10 + $i),
                'archive_time' => fake()->randomElement([7, 14, 30]),
                'is_active' => $i !== 11,
                'va_options' => [
                    'global_enable' => $i < 8,
                    'is_face_detection' => in_array($i, [5, 6, 7], true),
                    'is_motion_detection' => in_array($i, [8, 9, 10], true),
                ],
                'created_at' => now()->subDays(rand(30, 400)),
                'updated_at' => now()->subDays(rand(1, 30)),
            ]));
        }

        $this->command->info('✅ Создано видеопотоков: ' . Stream::count());
    }
}
