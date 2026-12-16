<?php

namespace App\MoonShine\Resources;

use MoonShine\Support\Enums\Ability;
use App\Models\Bot;
use App\Models\Stream;
use App\Models\Tag;
use App\Models\Trigger;
use App\MoonShine\Fields\ColoredSelectField;
use App\MoonShine\Fields\CustomText;
use App\MoonShine\Fields\AvatarField;
use App\MoonShine\Fields\SelectField;
use App\MoonShine\Fields\TriggerContentField;
use Closure;
use GrapesLabs\PinvideoSkud\Models\SkudController;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use MoonShine\UI\Components\ActionButton;
use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Crud\JsonResponse;
use MoonShine\Support\Enums\ToastType;
use MoonShine\Contracts\UI\ActionButtonContract;
use MoonShine\Contracts\UI\Collection\TableRowsContract;
use MoonShine\Support\Enums\Action;
use MoonShine\Laravel\Fields\Relationships\BelongsTo;
use MoonShine\Laravel\Fields\Relationships\BelongsToMany;
use MoonShine\Laravel\Resources\ModelResource;
use MoonShine\Support\ListOf;
use MoonShine\UI\Components\Layout\Box;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Switcher;
use MoonShine\UI\Fields\Text;
use MoonShine\UI\Fields\Select;
use MoonShine\UI\Fields\Checkbox;
use MoonShine\UI\Fields\Json;
use MoonShine\Support\Attributes\AsyncMethod;

class TriggerResource extends BaseModelResource
{
    protected string $model = Trigger::class;
    protected string $title = 'Триггеры';

    public function indexSubtitle(): ?string
    {
        return $this->countSubtitle('триггер', 'триггера', 'триггеров');
    }
    protected ?string $editModalTitle = 'Редактирование триггера';
    protected string $column = 'name';
    protected bool $detailSidebar = true;
    protected ?string $createLabel = 'Добавить триггер';

    protected function activeActions(): ListOf
    {
        return parent::activeActions()->except(Action::VIEW);
    }

    public function rowButtons(ListOf $default): ListOf
    {
        return parent::rowButtons($default)->prepend($this->testMessageButton());
    }

    /** Кнопка-иконка «Отправить тестовое сообщение» через бота триггера. */
    protected function testMessageButton(): \MoonShine\Contracts\UI\ActionButtonContract
    {
        $plane = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none"><path d="M21 4 3 11l6 2 2 6 4-6 6-9z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>';

        return ActionButton::make('', fn($item) => $this->getAsyncMethodUrl('sendTest', params: ['item_id' => $item->getKey()]))
            ->icon($plane, true)
            ->class(['js-test-button', 'ds-rowbtn'])
            ->customAttributes([
                'title' => 'Отправить тестовое сообщение',
                '@click.stop' => '',
            ])
            ->async()
            ->canSee(fn($item) => (bool) $item->bot_id);
    }

    public function asyncMethodAbilities(): array
    {
        return array_merge(parent::asyncMethodAbilities(), [
            'sendTest' => Ability::UPDATE,
        ]);
    }

    #[AsyncMethod]
    public function sendTest(CrudRequestContract $request): JsonResponse
    {
        $trigger = Trigger::query()->with('bot')->find($request->get('item_id'));

        if (! $trigger || ! $trigger->bot) {
            return JsonResponse::make()->toast('Бот не привязан к триггеру', ToastType::ERROR);
        }

        try {
            $trigger->bot->sendBroadcast('Тестовое сообщение от триггера «' . $trigger->name . '»');

            return JsonResponse::make()->toast('Тестовое сообщение отправлено', ToastType::SUCCESS);
        } catch (\Throwable $e) {
            return JsonResponse::make()->toast('Ошибка отправки: ' . $e->getMessage(), ToastType::ERROR);
        }
    }

    public function detailSidebarData(Model $item): array
    {
        $item->loadMissing('bot');

        $icBolt = $this->iconFile('lightning');
        $icBot = $this->iconFile('bot');
        $icGear = $this->iconFile('gear');

        $deviceLabel = $this->deviceTypeLabel($item->device_type);
        $deviceExists = $item->device_type === Trigger::DEVICE_CAMERA
            ? (bool) Stream::find($item->device_id)
            : (bool) SkudController::find($item->device_id);
        $deviceName = match ($item->device_type) {
            Trigger::DEVICE_CAMERA => Stream::find($item->device_id)?->name,
            default => SkudController::find($item->device_id)?->serial_number,
        } ?? 'Устройство удалено';

        $active = (bool) $item->is_active;

        $deviceValue = $deviceExists ? trim($deviceName . ' · ' . $deviceLabel) : $deviceName;

        $sections = [
            [
                'icon' => $icGear,
                'title' => 'Конфигурация',
                'single' => true,
                'fields' => [
                    ['label' => 'Устройство', 'full' => true, 'value' => $deviceValue],
                    ['label' => 'Событие', 'full' => true, 'value' => $this->eventLabel($item->event_type)],
                    ['label' => 'Бот', 'full' => true, 'value' => $item->bot?->name ?? '—'],
                ],
            ],
        ];

        $badges = [
            $active
                ? ['text' => 'Включён']
                : ['text' => 'Выключен', 'tone' => 'muted'],
        ];
        if ($item->bot) {
            $badges[] = [
                'text' => $item->bot->name,
                'icon' => $icBot,
                'url' => $this->filteredIndexUrl(app(BotResource::class), ['name' => $item->bot->name]),
            ];
        }

        return [
            'title' => 'Карточка триггера',
            'subtitle' => 'Триггер · ' . $deviceLabel,
            'hero' => [
                'title' => $item->name,
                'subtitle' => 'Триггер · ' . $deviceLabel,
                'icon' => $icBolt,
                'badges' => $badges,
            ],
            'sections' => $sections,
            'footer' => [
                ['spacer' => true],
                ['html' => $this->detailEditButtonHtml($item)],
            ],
        ];
    }

    private function deviceTypeLabel(?string $type): string
    {
        return [
            Trigger::DEVICE_CAMERA => 'Камера',
            Trigger::DEVICE_TERMINAL => 'Терминал доступа',
            Trigger::DEVICE_BARIER => 'Шлагбаум',
            Trigger::DEVICE_CONTROLLER => 'Контроллер СКУД',
        ][$type] ?? (string) $type;
    }

    private function eventLabel(?string $type): string
    {
        return [
            Trigger::EVENT_KNOWED => 'Появление известного лица',
            Trigger::EVENT_UNKNOWED => 'Появление неизвестного лица',
            Trigger::EVENT_INCOME => 'Вход',
            Trigger::EVENT_OUTCOME => 'Выход',
            Trigger::EVENT_MANUAL => 'Открыто вручную',
            Trigger::EVENT_DENIED => 'Отказано',
            Trigger::EVENT_CROSSING => 'Пересечение линии',
        ][$type] ?? (string) $type;
    }

    public function deleteConfirmation(\Illuminate\Database\Eloquent\Model $item): array
    {
        return [
            'title' => 'Удалить триггер?',
            'text'  => '«' . ($item->name ?: 'Триггер') . '» будет удалён.',
        ];
    }

    public function indexFields(): iterable
    {
        return [
            Text::make('Название', 'name')
                ->sortable(),

            AvatarField::make('Устройство', 'device_id')
                ->icon(fn($item) => $this->deviceIconSvg($item->device_type))
                ->text(fn($item) => $this->resolveDevice($item)['name'] ?: ('Устройство #' . $item->device_id))
                ->subtext(fn($item) => $this->resolveDevice($item)['exists'] ? $this->deviceTypeLabel($item->device_type) : 'Устройство удалено')
                ->deleted(fn($item) => ! $this->resolveDevice($item)['exists']),

            ColoredSelectField::make('Событие', 'event_type', fn($item) => $item->event_type)
                ->options([
                    Trigger::EVENT_KNOWED   => ['label' => 'Появление известного лица', 'color' => 'green'],
                    Trigger::EVENT_UNKNOWED => ['label' => 'Появление неизвестного лица', 'color' => 'yellow'],
                    Trigger::EVENT_CROSSING => ['label' => 'Пересечение линии', 'color' => 'orange'],
                    Trigger::EVENT_INCOME   => ['label' => 'Вход', 'color' => 'gray'],
                    Trigger::EVENT_OUTCOME  => ['label' => 'Выход', 'color' => 'gray'],
                    Trigger::EVENT_MANUAL   => ['label' => 'Открыто вручную', 'color' => 'blue'],
                    Trigger::EVENT_DENIED   => ['label' => 'Отказано', 'color' => 'red'],
                ])
                ->sortable(fn (Builder $query, string $column, string $direction) => $query->orderByRaw("
                        CASE $column
                            WHEN '" . Trigger::EVENT_INCOME . "' THEN 'Вход'
                            WHEN '" . Trigger::EVENT_OUTCOME . "' THEN 'Выход'
                            WHEN '" . Trigger::EVENT_DENIED . "' THEN 'Отказано'
                            WHEN '" . Trigger::EVENT_MANUAL . "' THEN 'Открыто вручную'
                            WHEN '" . Trigger::EVENT_CROSSING . "' THEN 'Пересечение линии'
                            WHEN '" . Trigger::EVENT_KNOWED . "' THEN 'Появление известного лица'
                            WHEN '" . Trigger::EVENT_UNKNOWED . "' THEN 'Появление неизвестного лица'
                            ELSE $column
                        END $direction
                    ")),

            AvatarField::make('Бот', 'bot_id')
                ->icon($this->iconFile('bot'))
                ->text(fn($item) => $item->bot?->name ?? '—'),

            Switcher::make('Активность', 'is_active')
                ->updateOnPreview()
                ->sortable(),
        ];
    }

    private array $deviceCache = [];

    private function resolveDevice($item): array
    {
        $key = $item->device_type . ':' . $item->device_id;
        if (! isset($this->deviceCache[$key])) {
            if ($item->device_type === Trigger::DEVICE_CAMERA) {
                $model = Stream::find($item->device_id);
                $name = $model?->name;
            } else {
                $model = SkudController::find($item->device_id);
                $name = $model?->serial_number;
            }
            $this->deviceCache[$key] = ['exists' => (bool) $model, 'name' => $name];
        }

        return $this->deviceCache[$key];
    }

    private function deviceIconSvg(?string $type): string
    {
        $file = match ($type) {
            Trigger::DEVICE_CAMERA   => 'menu-video.svg',
            Trigger::DEVICE_TERMINAL => 'terminal.svg',
            Trigger::DEVICE_BARIER   => 'gate.svg',
            default                  => 'controller.svg',
        };

        return @file_get_contents(public_path('icons/' . $file)) ?: '';
    }

    public function formFields(): iterable
    {
        $item = $this->getItem();
        $magnifierIcon = file_get_contents(public_path('icons/magnifier.svg'));

        return [
            ID::make(),

            CustomText::make('Название', 'name')
                ->unique('triggers', 'name', 'Название триггера должно быть уникальным')
                ->required(),

            SelectField::make('Тип устройства', 'device_type')
                ->options([
                    Trigger::DEVICE_CAMERA => 'Камера',
//                    Trigger::DEVICE_TERMINAL => 'Терминал доступа',
//                    Trigger::DEVICE_BARIER => 'Шлагбаум',
//                    Trigger::DEVICE_CONTROLLER => 'Контроллер СКУД',
                ])
                ->customAttributes([
                    '@change' => "
                        let evType = document.querySelector('select[name=\"event_type\"]');
                        let evTypeCam = document.querySelector('select[name=\"event_type_camera\"]');
                        if(evType) { evType.value = ''; evType.dispatchEvent(new Event('change')); }
                        if(evTypeCam) { evTypeCam.value = ''; evTypeCam.dispatchEvent(new Event('change')); }
                    "
                ])
                ->required('Выберите тип устройства'),

            SelectField::make('Устройство', 'device_id_camera')
                ->options(Stream::query()->pluck('name', 'id')->toArray())
                ->showWhen('device_type', '=', Trigger::DEVICE_CAMERA)
                ->onApply(function ($item, $value) {
                    if ($value) {
                        $item->device_id = $value;
                    }
                    return $item;
                })
                ->setValue($item->device_id ?? null)
                ->icon($magnifierIcon)
                ->required('Выберите камеру'),

            SelectField::make('Устройство', 'device_id_terminal')
                ->options(SkudController::query()->where('type', 'pinterm')->pluck('serial_number', 'id')->toArray())
                ->showWhen('device_type', '=', Trigger::DEVICE_TERMINAL)
                ->onApply(function ($item, $value) {
                    if ($value) {
                        $item->device_id = $value;
                    }
                    return $item;
                })
                ->setValue($item->device_id ?? null)
                ->icon($magnifierIcon)
                ->required('Выберите устройство'),

            SelectField::make('Устройство', 'device_id_barier')
                ->options(SkudController::query()->where('type', 'pingate')->pluck('serial_number', 'id')->toArray())
                ->showWhen('device_type', '=', Trigger::DEVICE_BARIER)
                ->onApply(function ($item, $value) {
                    if ($value) {
                        $item->device_id = $value;
                    }
                    return $item;
                })
                ->setValue($item->device_id ?? null)
                ->icon($magnifierIcon)
                ->required('Выберите устройство'),

            SelectField::make('Устройство', 'device_id_controller')
                ->options(SkudController::query()->whereIn('type', ['z5rweb', 'ironlogic'])->pluck('serial_number', 'id')->toArray())
                ->showWhen('device_type', '=', Trigger::DEVICE_CONTROLLER)
                ->onApply(function ($item, $value) {
                    if ($value) {
                        $item->device_id = $value;
                    }
                    return $item;
                })
                ->setValue($item->device_id ?? null)
                ->icon($magnifierIcon)
                ->required('Выберите устройство'),


            SelectField::make('Событие', 'event_type')
                ->options([
                    Trigger::EVENT_INCOME => 'Вход',
                    Trigger::EVENT_OUTCOME => 'Выход',
                    Trigger::EVENT_MANUAL => 'Открыто вручную',
                    Trigger::EVENT_DENIED => 'Отказано',
                ])
                ->showWhen('device_type', '!=', Trigger::DEVICE_CAMERA)
                ->onApply(function ($item, $value) {
                    if (request('device_type') != Trigger::DEVICE_CAMERA && $value) {
                        $item->event_type = $value;
                    }
                    return $item;
                })
                ->required('Выберите событие'),

            SelectField::make('Событие', 'event_type_camera')
                ->options([
                    Trigger::EVENT_KNOWED => 'Появление известного лица',
                    Trigger::EVENT_UNKNOWED => 'Появление неизвестного лица',
                    Trigger::EVENT_CROSSING => 'Пересечение линии',
                ])
                ->showWhen('device_type', '=', Trigger::DEVICE_CAMERA)
                ->onApply(function ($item, $value) {
                    if (request('device_type') == Trigger::DEVICE_CAMERA && $value) {
                        $item->event_type = $value;
                    }
                    return $item;
                })
                ->setValue($item->event_type ?? null)
                ->required('Выберите событие'),

            SelectField::make('Теги', 'tags')
                ->icon('tag')
                ->optionsIcon('tag')
                ->placeholder('Введите тег')
                ->options(Tag::select('id', 'name')->get())
                ->multiple(true)
                ->showWhen('event_type_camera', '!=', Trigger::EVENT_CROSSING)
                ->onAfterApply(function ($item) {
                    if (request('device_type') == Trigger::DEVICE_CAMERA && request('event_type_camera') === Trigger::EVENT_CROSSING) {
                        $item->tags()->detach();
                    }
                    return $item;
                }),

            SelectField::make('Бот', 'bot_id')
                ->options(Bot::query()->pluck('name', 'id')->toArray())
                ->required()
                ->icon($magnifierIcon),

            TriggerContentField::make('Содержимое уведомления', 'data')
                ->withoutWrapper()
                ->onApply(function ($item) {
                    $data = TriggerContentField::normalize(request('data', []));

                    $eventType = request('device_type') == Trigger::DEVICE_CAMERA
                        ? request('event_type_camera')
                        : request('event_type');

                    if ($eventType === Trigger::EVENT_UNKNOWED || $eventType === Trigger::EVENT_CROSSING) {
                        $data = TriggerContentField::withoutPersonOnly($data);
                    }

                    $item->data = $data;

                    return $item;
                }),
        ];
    }

    public function rules($item): array
    {
        $deviceTypes = [
            Trigger::DEVICE_CAMERA,
            Trigger::DEVICE_TERMINAL,
            Trigger::DEVICE_BARIER,
            Trigger::DEVICE_CONTROLLER,
        ];

        return [
            'name' => ['required', 'string', 'max:255'],
            'device_type' => ['required', 'in:' . implode(',', $deviceTypes)],
            'device_id_camera' => ['required_if:device_type,' . Trigger::DEVICE_CAMERA, 'nullable', 'exists:streams,id'],
            'device_id_terminal' => ['required_if:device_type,' . Trigger::DEVICE_TERMINAL, 'nullable', 'integer'],
            'device_id_barier' => ['required_if:device_type,' . Trigger::DEVICE_BARIER, 'nullable', 'integer'],
            'device_id_controller' => ['required_if:device_type,' . Trigger::DEVICE_CONTROLLER, 'nullable', 'integer'],
            'event_type_camera' => [
                'required_if:device_type,' . Trigger::DEVICE_CAMERA,
                'nullable',
                'in:' . implode(',', [Trigger::EVENT_KNOWED, Trigger::EVENT_UNKNOWED, Trigger::EVENT_CROSSING]),
            ],
            'event_type' => [
                Rule::requiredIf(fn() => request('device_type') && request('device_type') !== Trigger::DEVICE_CAMERA),
                'nullable',
                'in:' . implode(',', [Trigger::EVENT_INCOME, Trigger::EVENT_OUTCOME, Trigger::EVENT_MANUAL, Trigger::EVENT_DENIED]),
            ],
            'bot_id' => ['required', 'exists:bots,id'],
        ];
    }

    public function validationMessages(): array
    {
        return [
            'name.required' => 'Укажите название триггера',
            'device_type.required' => 'Выберите тип устройства',
            'device_id_camera.required_if' => 'Выберите камеру',
            'device_id_terminal.required_if' => 'Выберите устройство',
            'device_id_barier.required_if' => 'Выберите устройство',
            'device_id_controller.required_if' => 'Выберите устройство',
            'event_type_camera.required_if' => 'Выберите событие',
            'event_type.required' => 'Выберите событие',
            'bot_id.required' => 'Выберите бота',
        ];
    }

    public function search(): array
    {
        return [
            'id',
            'name',
            'bot.name'
        ];
    }

    public function filters(): array
    {
        return [
            ID::make(),
            Text::make('Название', 'name')
                ->placeholder('Фильтрация по названию')
                ->nullable(),

            SelectField::make('Тип устройства', 'device_type')
                ->placeholder('Фильтрация по типу устройства')
                ->nullable()
                ->options([
                    Trigger::DEVICE_CAMERA => 'Камера',
                    Trigger::DEVICE_TERMINAL => 'Терминал доступа',
                    Trigger::DEVICE_BARIER => 'Шлагбаум',
                    Trigger::DEVICE_CONTROLLER => 'Контроллер СКУД',
                ]),

            Switcher::make('Активность', 'is_active'),

            SelectField::make('Бот', 'bot_id')
                ->options(Bot::query()->pluck('name', 'id')->toArray())
                ->placeholder('Фильтрация по боту')
                ->nullable(),

            SelectField::make('Событие', 'event_type')
                ->options([
                    Trigger::EVENT_UNKNOWED => 'Неизвестное лицо',
                    Trigger::EVENT_KNOWED => 'Известное лицо',
                    Trigger::EVENT_CROSSING => 'Пересечение линии',
                    Trigger::EVENT_INCOME => 'Вход',
                    Trigger::EVENT_OUTCOME => 'Выход',
                    Trigger::EVENT_MANUAL => 'Открыто вручную',
                    Trigger::EVENT_DENIED => 'Отказано',
                ])
                ->placeholder('Фильтрация по типу')
                ->nullable(),

            SelectField::make('Теги', 'tags')
                ->icon('tag')
                ->optionsIcon('tag')
                ->placeholder('Введите тег')
                ->options(Tag::select('id', 'name')->get())
                ->multiple(true)
        ];
    }
}
