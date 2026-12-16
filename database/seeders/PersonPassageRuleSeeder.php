<?php

namespace Database\Seeders;

use App\Models\Key;
use App\Models\Person;
use App\Models\PersonPassageRule;
use App\Models\Tag;
use GrapesLabs\PinvideoSkud\Models\SkudController;
use Illuminate\Database\Seeder;

class PersonPassageRuleSeeder extends Seeder
{
    public function run(): void
    {
        $people = Person::all();
        $tags = Tag::all();
        $keys = Key::all();
        $controllers = SkudController::all();

        $rules = [
            [
                'name' => 'Сотрудники — свободный проход',
                'type' => PersonPassageRule::TYPE_ALLOW,
                'is_active' => true,
                'comment' => 'Постоянный персонал проходит по картам через все турникеты и калитки',
                'tags' => true,
                'controllers' => true,
            ],
            [
                'name' => 'Блокировка уволенных',
                'type' => PersonPassageRule::TYPE_DENY,
                'is_active' => true,
                'comment' => 'Карты уволенных сотрудников автоматически блокируются при увольнении',
                'people' => 3,
            ],
            [
                'name' => 'Заморозка за задолженность',
                'type' => PersonPassageRule::TYPE_DENY,
                'is_active' => true,
                'comment' => 'Временная блокировка прохода при задолженности перед организацией',
                'keys' => 4,
            ],
            [
                'name' => 'ИТ-отдел — машинное помещение',
                'type' => PersonPassageRule::TYPE_ALLOW,
                'is_active' => true,
                'comment' => 'Доступ только для сотрудников ИТ-отдела в серверную и машинное помещение',
                'people' => 5,
                'controllers' => true,
            ],
            [
                'name' => 'Ночные смены — склад',
                'type' => PersonPassageRule::TYPE_ALLOW,
                'is_active' => false,
                'comment' => 'Отключено: график ночных смен на складе согласуется вручную охраной',
            ],
        ];

        foreach ($rules as $rule) {
            $model = PersonPassageRule::create([
                'name' => $rule['name'],
                'type' => $rule['type'],
                'is_active' => $rule['is_active'],
                'comment' => $rule['comment'],
                'created_at' => now()->subDays(rand(10, 300)),
                'updated_at' => now()->subDays(rand(1, 15)),
            ]);

            if (! empty($rule['tags']) && $tags->isNotEmpty()) {
                $model->personTags()->attach($tags->random(min(2, $tags->count()))->pluck('id'));
            }

            if (! empty($rule['people']) && $people->isNotEmpty()) {
                $model->people()->attach($people->random(min($rule['people'], $people->count()))->pluck('id'));
            }

            if (! empty($rule['keys']) && $keys->isNotEmpty()) {
                $model->keys()->attach($keys->random(min($rule['keys'], $keys->count()))->pluck('id'));
            }

            if (! empty($rule['controllers']) && $controllers->isNotEmpty()) {
                $model->controllers()->attach($controllers->random(min(2, $controllers->count()))->pluck('id'));
            }
        }

        $this->command->info('✅ Создано правил прохода: ' . PersonPassageRule::count());
    }
}
