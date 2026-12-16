<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use App\Models\ActuatorDevice;
use App\Models\GrapeslabsSkudController;
use App\Models\GrapeslabsSkudEvent;
use App\Models\Person;
use App\Models\Stream;
use App\Models\Trigger;
use App\Models\VideoAnalyticReport;
use App\MoonShine\Components\Dashboard\EventsPanel;
use App\MoonShine\Components\Dashboard\InstructionCard;
use App\MoonShine\Components\Dashboard\QuickActions;
use App\MoonShine\Components\Dashboard\RecognitionPanel;
use App\MoonShine\Components\Dashboard\StatCards;
use App\MoonShine\Components\Dashboard\SystemStatus;
use App\MoonShine\Components\Dashboard\WelcomeHero;
use App\MoonShine\Resources\EventReportResource;
use App\MoonShine\Resources\KeyResource;
use App\MoonShine\Resources\PersonResource;
use App\MoonShine\Resources\SkudEventResource;
use App\MoonShine\Resources\TriggerResource;
use App\MoonShine\Resources\VideoStreamResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use MoonShine\Laravel\Pages\Page;
use MoonShine\UI\Components\Layout\Column;
use MoonShine\UI\Components\Layout\Grid;

class Dashboard extends Page
{
    protected string $title = 'Главная';

    private ?int $streamsCount = null;

    private ?int $aiStreamsCount = null;

    private ?int $recognitionsToday = null;

    protected function components(): iterable
    {
        $vaEnabled = (bool) config('services.va.enabled');
        $msEnabled = (bool) config('services.ms.enabled');

        $personUrl = app(PersonResource::class)->getUrl();
        $keyUrl = app(KeyResource::class)->getUrl();
        $streamUrl = app(VideoStreamResource::class)->getUrl();
        $triggerUrl = app(TriggerResource::class)->getUrl();
        $skudUrl = app(SkudEventResource::class)->getUrl();
        $eventReportUrl = app(EventReportResource::class)->getUrl();

        $user = auth('moonshine')->user();
        $rawName = trim((string) ($user->name ?? ''));
        if ($rawName === '' || mb_strtolower($rawName) === 'default') {
            $rawName = $user ? (string) strstr((string) $user->email, '@', true) : '';
        }
        $firstName = preg_split('/\s+/u', $rawName)[0] ?? '';

        $recognition = $this->recognition($vaEnabled);

        return [
            Grid::make([
                Column::make([
                    WelcomeHero::make(
                        greeting: $this->greeting(),
                        name: $firstName,
                        today: $this->todayLabel(),
                        streamsUrl: $msEnabled ? $streamUrl : null,
                    ),
                ])->columnSpan(6),
                Column::make([
                    QuickActions::make(array_values(array_filter([
                        ['label' => 'Добавить персону', 'url' => $personUrl, 'icon' => (string) file_get_contents(public_path('icons/person.svg'))],
                        ['label' => 'Добавить ключ', 'url' => $keyUrl, 'icon' => (string) file_get_contents(public_path('icons/btn-addkey.svg'))],
                        $msEnabled ? ['label' => 'Добавить камеру', 'url' => $streamUrl, 'icon' => (string) file_get_contents(public_path('icons/camera.svg'))] : null,
                        $vaEnabled ? ['label' => 'Добавить триггер', 'url' => $triggerUrl, 'icon' => (string) file_get_contents(public_path('icons/lightning.svg'))] : null,
                    ]))),
                ])->columnSpan(6),
            ])->style('margin-bottom: 40px;'),

            StatCards::make($this->stats($msEnabled, $vaEnabled, $streamUrl, $personUrl, $triggerUrl, $skudUrl, $eventReportUrl)),

            Grid::make([
                Column::make($vaEnabled ? [
                    EventsPanel::make($this->events($vaEnabled), $eventReportUrl),
                ] : [])->columnSpan(4),
                Column::make([
                    ...($vaEnabled ? [RecognitionPanel::make(
                        $recognition['items'],
                        $recognition['camerasCount'],
                        $recognition['total'],
                    )] : []),
                    InstructionCard::make(
                        description: 'Как настроить видеопотоки и распознавание лиц, вести базу СКУД, подключать ботов и оборудование, формировать отчёты.',
                        btnUrl: 'https://grapeslabs.ru/projects',
                    ),
                ])->columnSpan(4),
                Column::make([
                    SystemStatus::make($this->system($vaEnabled)),
                ])->columnSpan(4),
            ])->customAttributes(['style' => 'margin-top:20px;']),
        ];
    }

    private function stats(bool $msEnabled, bool $vaEnabled, string $streamUrl, string $personUrl, string $triggerUrl, string $skudUrl, string $eventReportUrl): array
    {
        $recToday = $vaEnabled ? $this->recognitionsToday() : 0;
        $recYesterday = $vaEnabled ? VideoAnalyticReport::whereBetween('datetime', [today()->subDay()->startOfDay(), today()->subDay()->endOfDay()])->count() : 0;

        $skudToday = GrapeslabsSkudEvent::whereBetween('datetime', [today()->startOfDay(), today()->endOfDay()])->count();
        $skudYesterday = GrapeslabsSkudEvent::whereBetween('datetime', [today()->subDay()->startOfDay(), today()->subDay()->endOfDay()])->count();

        return array_values(array_filter([
            ! $msEnabled ? null : ['label' => 'Камеры онлайн', 'value' => $this->streamsCount(), 'url' => $streamUrl,
                'trend' => $this->delta(Stream::whereBetween('created_at', [today()->startOfDay(), today()->endOfDay()])->count())],
            ! $vaEnabled ? null : ['label' => 'Распознавания за сутки', 'value' => $recToday, 'url' => $eventReportUrl,
                'trend' => $this->pctDelta($recToday, $recYesterday)],
            ['label' => 'События СКУД сегодня', 'value' => $skudToday, 'url' => $skudUrl,
                'trend' => $this->pctDelta($skudToday, $skudYesterday)],
            ['label' => 'Персоны в базе', 'value' => Person::count(), 'url' => $personUrl,
                'trend' => $this->delta(Person::whereBetween('created_at', [today()->startOfDay(), today()->endOfDay()])->count())],
            ! $vaEnabled ? null : ['label' => 'Активные триггеры', 'value' => Trigger::where('is_active', true)->count(), 'url' => $triggerUrl,
                'trend' => ['dir' => 'none', 'text' => 'без изменений']],
        ]));
    }

    private function delta(int $n): array
    {
        return $n > 0 ? ['dir' => 'up', 'text' => "+{$n} за сутки"] : ['dir' => 'none', 'text' => 'без изменений'];
    }

    private function pctDelta(int $today, int $yesterday): array
    {
        if ($yesterday <= 0) {
            return $today > 0 ? ['dir' => 'up', 'text' => '+100% за сутки'] : ['dir' => 'none', 'text' => 'без изменений'];
        }
        $pct = (int) round(($today - $yesterday) / $yesterday * 100);
        if ($pct === 0) {
            return ['dir' => 'none', 'text' => 'без изменений'];
        }

        return ['dir' => $pct > 0 ? 'up' : 'down', 'text' => ($pct > 0 ? '+' : '') . "{$pct}% за сутки"];
    }

    private function events(bool $vaEnabled): array
    {
        if (! $vaEnabled) {
            return [];
        }

        $reports = VideoAnalyticReport::query()
            ->orderByDesc('datetime')
            ->limit(15)
            ->get();

        $persons = Person::query()
            ->select(['id', 'grapesva_uuid', 'last_name', 'first_name', 'middle_name'])
            ->whereIn('grapesva_uuid', $reports->reject(fn ($r) => $r->is_unknown)->pluck('person_photobank_id')->filter()->unique())
            ->get()
            ->keyBy('grapesva_uuid');

        $streams = Stream::query()
            ->select(['id', 'uid', 'name'])
            ->whereIn('uid', $reports->pluck('camera_id')->filter()->unique())
            ->get()
            ->keyBy('uid');

        return $reports
            ->map(function (VideoAnalyticReport $r) use ($persons, $streams) {
                $person = $r->is_unknown ? null : $persons->get($r->person_photobank_id);
                $snapshot = $r->data['snapshot_path'] ?? null;

                return [
                    'is_unknown' => (bool) $r->is_unknown,
                    'title' => $r->is_unknown ? 'Неопознанное лицо' : 'Распознан: ' . ($person?->getFullName() ?: 'неизвестно'),
                    'location' => $streams->get($r->camera_id)?->name ?: 'Камера',
                    'time' => optional($r->datetime)->format('H:i:s'),
                    'avatar' => $snapshot ? Storage::disk('analytic')->url('thumbnails/' . basename($snapshot)) : null,
                    'status' => $r->is_unknown ? 'Неизвестен' : 'Опознан',
                ];
            })
            ->all();
    }

    private function recognition(bool $vaEnabled): array
    {
        if (! $vaEnabled) {
            return ['items' => [], 'camerasCount' => 0, 'total' => 0];
        }

        $rows = VideoAnalyticReport::whereBetween('datetime', [today()->startOfDay(), today()->endOfDay()])
            ->selectRaw('camera_id, count(*) as cnt')
            ->groupBy('camera_id')
            ->orderByDesc('cnt')
            ->limit(6)
            ->get();

        $streams = Stream::whereIn('uid', $rows->pluck('camera_id')->filter())->get()->keyBy('uid');

        $items = $rows->map(function ($row) use ($streams) {
            $stream = $streams->get($row->camera_id);
            $aiOn = (bool) ($stream?->va_options['global_enable'] ?? false);

            return [
                'camera' => $stream?->name ?: 'Камера',
                'location' => ($stream?->location ?: 'Объект') . ' · распознавание ' . ($aiOn ? 'вкл.' : 'выкл.'),
                'count' => (int) $row->cnt,
            ];
        })->all();

        return [
            'items' => $items,
            'camerasCount' => $this->aiEnabledStreamsCount(),
            'total' => $this->recognitionsToday(),
        ];
    }

    private function system(bool $vaEnabled): array
    {
        $camerasTotal = $this->streamsCount();
        $aiCameras = $vaEnabled ? $this->aiEnabledStreamsCount() : 0;
        $equipmentTotal = ActuatorDevice::count() + GrapeslabsSkudController::count();

        return [
            'equipment' => ['online' => $equipmentTotal, 'total' => $equipmentTotal],
            'ai' => ['cameras_on' => $aiCameras, 'cameras_total' => $camerasTotal, 'working' => $aiCameras > 0],
            'cameras' => ['online' => $camerasTotal, 'not_responding' => 0],
            'storages' => $this->storages(),
        ];
    }

    private function storages(): array
    {
        $paths = [
            'Архив видео и медиа' => storage_path('app/public'),
            'Базы данных' => '/mnt/pacs-db',
            'Система' => storage_path(),
        ];

        $groups = [];
        foreach ($paths as $label => $path) {
            $stat = @stat($path);
            $total = @disk_total_space($path) ?: 0;
            if ($stat === false || $total <= 0) {
                continue;
            }
            $dev = (string) $stat['dev'];
            if (isset($groups[$dev])) {
                $groups[$dev]['labels'][] = $label;
                continue;
            }
            $free = @disk_free_space($path);
            if ($free === false) {
                continue;
            }
            $used = $total - $free;
            $groups[$dev] = [
                'labels' => [$label],
                'used' => $used,
                'total' => $total,
                'pct' => (int) round($used / $total * 100),
            ];
        }

        $groups = array_values($groups);
        if (count($groups) === 1) {
            $groups[0]['title'] = 'Хранилище архива';
            return $groups;
        }

        return array_map(function (array $group) {
            $rest = array_map('mb_strtolower', array_slice($group['labels'], 1));
            $group['title'] = implode(', ', [$group['labels'][0], ...$rest]);
            return $group;
        }, $groups);
    }

    private function streamsCount(): int
    {
        return $this->streamsCount ??= Stream::count();
    }

    private function aiEnabledStreamsCount(): int
    {
        return $this->aiStreamsCount ??= Stream::whereRaw("(va_options->>'global_enable') in ('1', 'true')")->count();
    }

    private function recognitionsToday(): int
    {
        return $this->recognitionsToday ??= VideoAnalyticReport::whereBetween(
            'datetime',
            [today()->startOfDay(), today()->endOfDay()],
        )->count();
    }

    private function greeting(): string
    {
        $h = (int) now()->format('G');
        if ($h < 6) return 'Доброй ночи';
        if ($h < 12) return 'Доброе утро';
        if ($h < 18) return 'Добрый день';
        return 'Добрый вечер';
    }

    private function todayLabel(): string
    {
        Carbon::setLocale('ru');

        return now()->locale('ru')->isoFormat('D MMMM, dddd');
    }
}
