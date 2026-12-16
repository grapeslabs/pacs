<?php

namespace Database\Seeders;

use App\Models\Car;
use App\Models\CarPassageRule;
use App\Models\CarTag;
use App\Models\Passage;
use App\Models\Person;
use Illuminate\Database\Seeder;

class CarPassageRuleSeeder extends Seeder
{
    public function run(): void
    {
        $tags = collect([
            ['name' => 'VIP', 'short_name' => 'VIP'],
            ['name' => 'Курьерская служба', 'short_name' => 'Курьер'],
            ['name' => 'Такси', 'short_name' => 'Такси'],
            ['name' => 'Спецтранспорт', 'short_name' => 'Спец'],
            ['name' => 'Гостевой транспорт', 'short_name' => 'Гость'],
            ['name' => 'Грузовой транспорт', 'short_name' => 'Груз'],
        ])->map(fn ($tag) => CarTag::firstOrCreate(['name' => $tag['name']], $tag));

        $passages = Passage::all();
        $cars = Car::all();
        $people = Person::all();

        $rules = [
            [
                'name' => 'Разрешить VIP везде',
                'type' => CarPassageRule::TYPE_ALLOW,
                'direction' => CarPassageRule::DIRECTION_BOTH,
                'is_active' => true,
                'comment' => 'Автомобили с тегом VIP проезжают через любой КПП без ограничений',
                'tags' => ['VIP'],
            ],
            [
                'name' => 'Запретить такси на подземную парковку',
                'type' => CarPassageRule::TYPE_DENY,
                'direction' => CarPassageRule::DIRECTION_ENTRY,
                'is_active' => true,
                'comment' => 'Такси не допускаются на подземную парковку, только гостевая сверху',
                'tags' => ['Такси'],
                'passages' => ['Подземная парковка'],
            ],
            [
                'name' => 'Курьеры — только к складу',
                'type' => CarPassageRule::TYPE_ALLOW,
                'direction' => CarPassageRule::DIRECTION_ENTRY,
                'is_active' => true,
                'comment' => 'Курьерский транспорт пропускается только через грузовые ворота склада в рабочее время',
                'tags' => ['Курьерская служба'],
                'passages' => ['Склад — грузовые ворота'],
            ],
            [
                'name' => 'Грузовой транспорт — по списку',
                'type' => CarPassageRule::TYPE_ALLOW,
                'direction' => CarPassageRule::DIRECTION_BOTH,
                'is_active' => true,
                'comment' => 'Конкретные автомобили поставщиков с договором на доставку',
                'tags' => ['Грузовой транспорт'],
            ],
            [
                'name' => 'Спецтранспорт — круглосуточно',
                'type' => CarPassageRule::TYPE_ALLOW,
                'direction' => CarPassageRule::DIRECTION_BOTH,
                'is_active' => true,
                'comment' => 'Скорая, пожарные, коммунальные службы — безусловный пропуск',
                'tags' => ['Спецтранспорт'],
            ],
            [
                'name' => 'Блокировка должников',
                'type' => CarPassageRule::TYPE_DENY,
                'direction' => CarPassageRule::DIRECTION_BOTH,
                'is_active' => false,
                'comment' => 'Отключено: черновик правила для автомобилей сотрудников с задолженностью по парковке',
            ],
        ];

        foreach ($rules as $rule) {
            $model = CarPassageRule::create([
                'name' => $rule['name'],
                'type' => $rule['type'],
                'direction' => $rule['direction'],
                'is_active' => $rule['is_active'],
                'comment' => $rule['comment'],
                'created_at' => now()->subDays(rand(10, 300)),
                'updated_at' => now()->subDays(rand(1, 15)),
            ]);

            $model->carTags()->attach(
                $tags->filter(fn ($tag) => in_array($tag->name, $rule['tags'] ?? [], true))->pluck('id')
            );

            if (! empty($rule['passages'])) {
                $model->passages()->attach(
                    $passages->filter(fn ($p) => in_array($p->name, $rule['passages'], true))->pluck('id')
                );
            }
        }

        $vipRule = CarPassageRule::where('name', 'Разрешить VIP везде')->first();
        if ($vipRule !== null && $cars->isNotEmpty()) {
            $vipRule->cars()->attach($cars->random(min(3, $cars->count()))->pluck('id'));
        }

        $courierRule = CarPassageRule::where('name', 'Курьеры — только к складу')->first();
        if ($courierRule !== null && $people->isNotEmpty()) {
            $courierRule->people()->attach($people->random(min(4, $people->count()))->pluck('id'));
        }

        if ($cars->isNotEmpty()) {
            foreach ($tags as $tag) {
                $tag->cars()->attach($cars->random(min(fake()->numberBetween(2, 5), $cars->count()))->pluck('id'));
            }
        }

        $this->command->info('✅ Создано правил проезда: ' . CarPassageRule::count() . ', тегов авто: ' . CarTag::count());
    }
}
