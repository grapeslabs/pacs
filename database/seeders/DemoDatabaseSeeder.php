<?php
// database/seeders/DemoDatabaseSeeder.php

namespace Database\Seeders;

use App\Models\CarPassageEvent;
use App\Models\VideoAnalyticReport;
use Illuminate\Database\Seeder;

class DemoDatabaseSeeder extends Seeder
{
    const ORGANIZATIONS_COUNT = 15;
    const PERSONS_COUNT = 50;
    const BOTS_COUNT = 5;

    public function run(): void
    {
        $this->command->info('🚀 Начинаем наполнение базы демо-данными...');

        // Сначала независимые таблицы
        $this->command->info('📋 Шаг 1/18: Создание тегов...');
        $this->callWith(TagSeeder::class, ['command' => $this->command]);

        $this->command->info('📋 Шаг 2/18: Создание марок автомобилей...');
        $this->callWith(CarBrandSeeder::class, ['command' => $this->command]);

        $this->command->info('📋 Шаг 3/18: Создание цветов автомобилей...');
        $this->callWith(CarColorSeeder::class, ['command' => $this->command]);

        // Организации
        $this->command->info('📋 Шаг 4/18: Создание организаций...');
        $this->callWith(OrganizationSeeder::class, [
            'count' => self::ORGANIZATIONS_COUNT,
            'command' => $this->command
        ]);

        // Персоны
        $this->command->info('📋 Шаг 5/18: Создание персон...');
        $this->callWith(PersonSeeder::class, [
            'count' => self::PERSONS_COUNT,
            'command' => $this->command
        ]);

        // Автомобили
        $this->command->info('📋 Шаг 6/18: Создание автомобилей...');
        $this->callWith(CarSeeder::class, ['command' => $this->command]);

        // Контроллеры СКУД
        $this->command->info('📋 Шаг 7/18: Создание контроллеров СКУД...');
        $this->callWith(SkudControllerSeeder::class, ['command' => $this->command]);

        // Ключи
        $this->command->info('📋 Шаг 8/18: Создание ключей...');
        $this->callWith(KeySeeder::class, ['command' => $this->command]);

        // Видеопотоки и стены
        $this->command->info('📋 Шаг 9/18: Создание видеопотоков...');
        $this->callWith(StreamSeeder::class, ['command' => $this->command]);

        $this->command->info('📋 Шаг 10/18: Создание видеостен...');
        $this->callWith(VideoWallSeeder::class, ['command' => $this->command]);

        // Исполнительные устройства и проезды
        $this->command->info('📋 Шаг 11/18: Создание исполнительных устройств...');
        $this->callWith(ActuatorDeviceSeeder::class, ['command' => $this->command]);

        $this->command->info('📋 Шаг 12/18: Создание проездов...');
        $this->callWith(PassageSeeder::class, ['command' => $this->command]);

        // Правила проезда и прохода
        $this->command->info('📋 Шаг 13/18: Создание правил проезда...');
        $this->callWith(CarPassageRuleSeeder::class, ['command' => $this->command]);

        $this->command->info('📋 Шаг 14/18: Создание правил прохода...');
        $this->callWith(PersonPassageRuleSeeder::class, ['command' => $this->command]);

        // Гостевые терминалы и гости
        $this->command->info('📋 Шаг 15/18: Создание гостевых терминалов...');
        $this->callWith(GuestTerminalSeeder::class, ['command' => $this->command]);

        $this->command->info('📋 Шаг 16/18: Создание гостей...');
        $this->callWith(GuestSeeder::class, ['command' => $this->command]);

        // Боты
        $this->command->info('📋 Шаг 17/18: Создание ботов...');
        $this->callWith(BotSeeder::class, [
            'count' => self::BOTS_COUNT,
            'command' => $this->command
        ]);

        // Триггеры
        $this->command->info('📋 Шаг 18/18: Создание триггеров...');
        $this->callWith(TriggerSeeder::class, ['command' => $this->command]);

        // Api
        $this->command->info('📋 Создание API ключей...');
        $this->callWith(ApiKeySeeder::class, ['command' => $this->command]);

        // События СКУД (после создания всех данных)
        $this->command->info('📋 Завершение: Создание событий СКУД...');
        $this->callWith(SkudEventSeeder::class, ['command' => $this->command]);

        $this->command->info('📋 Создание событий проезда автомобилей...');
        $this->callWith(CarPassageEventSeeder::class, ['command' => $this->command]);

        $this->command->info('📋 Создание событий аналитики лиц...');
        $this->callWith(VideoAnalyticReportSeeder::class, ['command' => $this->command]);

        $this->command->info('📋 Создание уведомлений...');
        $this->callWith(NotificationSeeder::class, ['command' => $this->command]);

        $this->command->info('✅ Все демо-данные успешно созданы!');

        // Показываем статистику
        try {
            $this->showStatistics();
        } catch (\Throwable $e) {
            $this->command->warn('⚠️ Не удалось собрать статистику: ' . $e->getMessage());
        }
    }

    /**
     * Показать статистику созданных записей
     */
    private function showStatistics(): void
    {
        $this->command->newLine();
        $this->command->info('📊 Статистика демо-данных:');

        $tables = [
            'Организации' => \App\Models\Organization::count(),
            'Теги' => \App\Models\Tag::count(),
            'Персоны' => \App\Models\Person::count(),
            'Связи персон с тегами' => \DB::table('person_tag')->count(),
            'Ключи' => \App\Models\Key::count(),
            'Марки авто' => \App\Models\CarBrand::count(),
            'Цвета авто' => \App\Models\CarColor::count(),
            'Автомобили' => \App\Models\Car::count(),
            'Связи авто с людьми' => \DB::table('car_person')->count(),
            'Видеопотоки' => \App\Models\Stream::count(),
            'Видеостены' => \App\Models\VideoWall::count(),
            'Проезды' => \App\Models\Passage::count(),
            'Правила проезда' => \App\Models\CarPassageRule::count(),
            'Теги автомобилей' => \App\Models\CarTag::count(),
            'Правила прохода' => \App\Models\PersonPassageRule::count(),
            'Гости' => \App\Models\Guest::count(),
            'Гостевые терминалы' => \App\Models\GuestTerminal::count(),
            'Исполнительные устройства' => \App\Models\ActuatorDevice::count(),
            'Контроллеры СКУД' => \GrapesLabs\PinvideoSkud\Models\SkudController::count(),
            'Боты' => \App\Models\Bot::count(),
            'Триггеры' => \App\Models\Trigger::count(),
            'Api-ключи' => \App\Models\ApiKey::count(),
            'События СКУД' => \GrapesLabs\PinvideoSkud\Models\SkudEvent::count(),
            'События автомобилей' => CarPassageEvent::count(),
            'События аналитики лиц' => $this->analyticCount(),
            'Уведомления' => \DB::table('notifications')->count(),
        ];

        foreach ($tables as $name => $count) {
            $this->command->line("   {$name}: {$count}");
        }
        $this->command->newLine();
    }

    private function analyticCount(): int
    {
        try {
            return VideoAnalyticReport::count();
        } catch (\Throwable) {
            return 0;
        }
    }
}
