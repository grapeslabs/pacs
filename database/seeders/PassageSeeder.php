<?php

namespace Database\Seeders;

use App\Models\ActuatorDevice;
use App\Models\Passage;
use App\Models\Stream;
use Illuminate\Database\Seeder;

class PassageSeeder extends Seeder
{
    public function run(): void
    {
        $boomEntry = ActuatorDevice::where('name', 'like', '%въезд%')->first();
        $boomExit = ActuatorDevice::where('name', 'like', '%выезд%')->first();
        $gate = ActuatorDevice::where('name', 'like', '%Ворота%')->first();
        $wicket = ActuatorDevice::where('name', 'like', '%Калитка%')->first();
        $relay = ActuatorDevice::where('name', 'like', '%Реле%')->first();

        $passages = [
            [
                'name' => 'КПП-1 — проезд автотранспорта',
                'comment' => 'Основной въезд/выезд на территорию, шлагбаумы на въезд и выезд',
                'entry_actuator_device_id' => $boomEntry?->id,
                'exit_actuator_device_id' => $boomExit?->id,
            ],
            [
                'name' => 'Склад — грузовые ворота',
                'comment' => 'Проезд для грузового транспорта к рампе склада',
                'entry_actuator_device_id' => $gate?->id,
                'exit_actuator_device_id' => $gate?->id,
            ],
            [
                'name' => 'Служебная калитка',
                'comment' => 'Пешеходный проход для персонала, доступ по картам СКУД',
                'entry_actuator_device_id' => $wicket?->id,
                'exit_actuator_device_id' => $wicket?->id,
            ],
            [
                'name' => 'Подземная парковка',
                'comment' => 'Въезд по постоянному пропуску, шлагбаум с автоматическим закрытием',
                'entry_actuator_device_id' => $relay?->id,
                'exit_actuator_device_id' => null,
            ],
            [
                'name' => 'КПП-2 — резервный проезд',
                'comment' => 'Открывается вручную оператором, используется в часы пик',
                'entry_actuator_device_id' => null,
                'exit_actuator_device_id' => null,
            ],
        ];

        $created = collect();

        foreach ($passages as $passage) {
            $created->push(Passage::create($passage + [
                'created_at' => now()->subDays(rand(30, 400)),
                'updated_at' => now()->subDays(rand(1, 30)),
            ]));
        }

        $streams = Stream::where('is_active', true)->get();

        if ($streams->isNotEmpty()) {
            $kpp = $streams->filter(fn ($s) => str_contains($s->location ?? '', 'КПП'))->values();
            $parking = $streams->filter(fn ($s) => str_contains($s->location ?? '', 'Парковка'))->values();
            $warehouse = $streams->filter(fn ($s) => str_contains($s->location ?? '', 'Склад'))->values();

            $created->get(0)?->entryCameras()->attach($kpp->take(1)->pluck('id'));
            $created->get(0)?->exitCameras()->attach($kpp->skip(1)->take(1)->pluck('id'));
            $created->get(1)?->entryCameras()->attach($warehouse->take(2)->pluck('id'));
            $created->get(3)?->entryCameras()->attach($parking->take(2)->pluck('id'));
        }

        $this->command->info('✅ Создано проездов: ' . Passage::count());
    }
}
