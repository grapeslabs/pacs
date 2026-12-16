<?php

namespace App\MoonShine\Resources;

use App\Models\Car;
use App\Models\CarPassageRule;
use App\Models\CarTag;
use App\Models\Passage;
use App\Models\Person;
use App\MoonShine\Fields\ColoredSelectField;
use App\MoonShine\Fields\CustomText;
use App\MoonShine\Fields\CustomTextarea;
use App\MoonShine\Fields\SelectField;
use Closure;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use MoonShine\Crud\JsonResponse;
use MoonShine\Laravel\TypeCasts\ModelDataWrapper;
use MoonShine\Support\Enums\ToastType;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Switcher;
use MoonShine\UI\Fields\Text;

class CarPassageRuleResource extends BaseModelResource
{
    protected string $model = CarPassageRule::class;
    protected string $title = 'Правила проезда';
    protected array $with = ['carTags', 'people', 'cars', 'passages'];
    protected ?string $editModalTitle = 'Редактирование правила проезда';
    protected string $column = 'name';
    protected bool $detailSidebar = true;

    private const TYPE_OPTIONS = [
        CarPassageRule::TYPE_ALLOW => ['label' => 'Разрешить', 'color' => 'green'],
        CarPassageRule::TYPE_DENY  => ['label' => 'Запретить', 'color' => 'red'],
    ];

    private const DIRECTION_OPTIONS = [
        CarPassageRule::DIRECTION_ENTRY => ['label' => 'Въезд',            'color' => 'green'],
        CarPassageRule::DIRECTION_EXIT  => ['label' => 'Выезд',            'color' => 'blue'],
        CarPassageRule::DIRECTION_BOTH  => ['label' => 'Оба направления',  'color' => 'purple'],
    ];


    public function deleteConfirmation(Model $item): array
    {
        $item->loadMissing('passages');
        $passages = $item->passages->pluck('name')->implode(', ');

        return [
            'title' => 'Удалить правило проезда?',
            'text'  => 'Правило «' . ($item->name ?: 'Без наименования') . '»'
                . ($passages ? ' для проездов: ' . $passages : '')
                . ' перестанет действовать: указанные автомобили и персоны потеряют это условие проезда. '
                . 'Зафиксированные ранее проезды останутся в журнале событий.',
        ];
    }


    public function detailSidebarData(Model $item): array
    {
        $item->loadMissing(['carTags', 'people', 'cars', 'passages']);

        $isAllow = $item->type === CarPassageRule::TYPE_ALLOW;

        $tagItems = fn (array $tags): array => $tags ?: ['—'];

        return [
            'title' => 'Правило проезда',
            'hero' => [
                'title' => $item->name,
                'icon' => $this->iconFile('plate'),
                'badges' => [
                    [
                        'text' => self::TYPE_OPTIONS[$item->type]['label'] ?? $item->type,
                        'icon' => $isAllow ? $this->iconFile('accept') : $this->iconFile('deny'),
                    ],
                    ['text' => self::DIRECTION_OPTIONS[$item->direction]['label'] ?? $item->direction],
                    ['text' => $item->is_active ? 'Активно' : 'Отключено'],
                ],
            ],
            'banner' => $item->is_active ? null : [
                'tone' => 'warn',
                'icon' => $this->iconFile('warning'),
                'text' => 'Правило отключено и не влияет на проезд автотранспорта.',
            ],
            'sections' => [
                [
                    'icon' => $this->iconFile('tag'),
                    'title' => 'Теги автомобилей',
                    'tags' => $tagItems($item->carTags->pluck('name')->all()),
                ],
                [
                    'icon' => $this->iconFile('person'),
                    'title' => 'Персоны',
                    'items' => $item->people->isNotEmpty()
                        ? $item->people->map(fn (Person $p): array => [
                            'icon' => $this->iconFile('person'),
                            'title' => $p->getFullName(),
                            'subtitle' => $p->organization?->short_name ?: 'Персона',
                        ])->all()
                        : [['icon' => $this->iconFile('person'), 'title' => 'Не заданы', 'subtitle' => 'Правило без персонального списка']],
                ],
                [
                    'icon' => $this->iconFile('car'),
                    'title' => 'Автомобили',
                    'items' => $item->cars->isNotEmpty()
                        ? $item->cars->map(fn (Car $c): array => [
                            'icon' => $this->iconFile('car'),
                            'title' => $c->license_plate,
                            'subtitle' => trim(($c->brand?->name ?? '') . ' ' . ($c->color?->name ?? '')) ?: 'Автомобиль',
                        ])->all()
                        : [['icon' => $this->iconFile('car'), 'title' => 'Не заданы', 'subtitle' => 'Отбор по тегам и персонам']],
                ],
                [
                    'icon' => $this->iconFile('route'),
                    'title' => 'Проезды',
                    'items' => $item->passages->isNotEmpty()
                        ? $item->passages->map(fn (Passage $p): array => [
                            'icon' => $this->iconFile('route'),
                            'title' => $p->name,
                            'subtitle' => 'Проезд',
                        ])->all()
                        : [['icon' => $this->iconFile('route'), 'title' => 'Все проезды', 'subtitle' => 'Ограничение по проездам не задано']],
                ],
                [
                    'icon' => $this->iconFile('comment'),
                    'title' => 'Комментарий',
                    'single' => true,
                    'text' => $item->comment ?: '—',
                ],
            ],
            'footer' => [
                ['spacer' => true],
                ['html' => $this->detailEditButtonHtml($item)],
            ],
        ];
    }

    public function indexFields(): iterable
    {
        return [
            ID::make()->sortable(),

            Text::make('Наименование', 'name')->sortable(),

            Text::make('Теги', 'carTags', fn($item) => $item->carTags->pluck('name')->implode(', ') ?: '—'),

            Text::make('Персоны', 'people', fn($item) => $item->people
                ->map(fn(Person $p) => $p->getFullName())->implode(', ') ?: '—'),

            Text::make('Номера автомобилей', 'cars', fn($item) => $item->cars->pluck('license_plate')->implode(', ') ?: '—'),

            Text::make('Проезды', 'passages', fn($item) => $item->passages->pluck('name')->implode(', ') ?: '—'),

            ColoredSelectField::make('Направление', 'direction')->options(self::DIRECTION_OPTIONS),

            ColoredSelectField::make('Тип правила', 'type')->options(self::TYPE_OPTIONS),

            Text::make('Комментарий', 'comment'),
        ];
    }


    public function formFields(): iterable
    {
        return [
            CustomText::make('Наименование', 'name')
                ->max(255, "Наименование не может содержать более 255 символов")
                ->placeholder('Введите наименование правила')
                ->required(),

            SelectField::make('Теги авто', 'carTags')
                ->icon('tag')
                ->optionsIcon('tag')
                ->multiple()
                ->placeholder('Выберите теги авто')
                ->options(CarTag::query()->pluck('name', 'id')->toArray()),

            SelectField::make('Персоны (ФИО)', 'people')
                ->multiple()
                ->placeholder('Выберите персоны')
                ->options($this->personOptions()),

            SelectField::make('Номера автомобилей', 'cars')
                ->multiple()
                ->placeholder('Выберите номера автомобилей')
                ->options(Car::query()->pluck('license_plate', 'id')->toArray()),

            SelectField::make('Проезды', 'passages')
                ->multiple()
                ->required()
                ->placeholder('Выберите проезды')
                ->options(Passage::query()->pluck('name', 'id')->toArray()),

            SelectField::make('Направление', 'direction')
                ->required()
                ->default(CarPassageRule::DIRECTION_BOTH)
                ->placeholder('Выберите направление')
                ->options(CarPassageRule::DIRECTIONS),

            SelectField::make('Тип правила', 'type')
                ->required()
                ->default(CarPassageRule::TYPE_ALLOW)
                ->placeholder('Выберите тип правила')
                ->options(CarPassageRule::TYPES),

            Switcher::make('Активно', 'is_active')->default(true),

            CustomTextarea::make('Комментарий', 'comment')->placeholder('Дополнительная информация')->nullable(),
        ];
    }


    public function detailFields(): iterable
    {
        return [
            ID::make(),
            Text::make('Наименование', 'name'),
            Text::make('Теги авто', 'carTags', fn($item) => $item->carTags->pluck('name')->implode(', ') ?: '—'),
            Text::make('Персоны', 'people', fn($item) => $item->people->map(fn(Person $p) => $p->getFullName())->implode(', ') ?: '—'),
            Text::make('Номера автомобилей', 'cars', fn($item) => $item->cars->pluck('license_plate')->implode(', ') ?: '—'),
            Text::make('Проезды', 'passages', fn($item) => $item->passages->pluck('name')->implode(', ') ?: '—'),
            ColoredSelectField::make('Направление', 'direction')->options(self::DIRECTION_OPTIONS),
            ColoredSelectField::make('Тип правила', 'type')->options(self::TYPE_OPTIONS),
            Switcher::make('Активно', 'is_active'),
            Text::make('Комментарий', 'comment'),
        ];
    }


    public function rules($item): array
    {
        return [
            'name'       => ['required', 'string', 'max:255'],
            'type'       => ['required', 'in:' . CarPassageRule::TYPE_ALLOW . ',' . CarPassageRule::TYPE_DENY],
            'direction'  => ['required', 'in:' . implode(',', array_keys(CarPassageRule::DIRECTIONS))],
            'comment'    => ['nullable', 'string'],
            'carTags'    => ['nullable', 'array'],
            'carTags.*'  => ['exists:car_tags,id'],
            'people'     => ['nullable', 'array'],
            'people.*'   => ['exists:person,id'],
            'cars'       => ['nullable', 'array'],
            'cars.*'     => ['exists:cars,id'],
            'passages'   => ['required', 'array', 'min:1'],
            'passages.*' => ['exists:passages,id'],
        ];
    }

    public function modifySaveResponse(JsonResponse $response): JsonResponse
    {
        $item = $this->getItem();

        if (! $item instanceof Model) {
            return $response;
        }
        $item->load('passages');
        $missing = $this->missingControllers($item);

        if (!empty($missing)) {
            $response->toast(
                'Сохранено. Внимание: для направления «' . CarPassageRule::DIRECTIONS[$item->direction] . '» '
                . 'не настроены контроллеры в проездах: ' . implode('; ', $missing),
                ToastType::WARNING,
            );
        }

        return $response;
    }

    private function missingControllers(Model $item): array
    {
        $item->loadMissing('passages');
        $direction = $item->direction;
        $missing = [];

        foreach ($item->passages as $passage) {
            if (in_array($direction, [CarPassageRule::DIRECTION_ENTRY, CarPassageRule::DIRECTION_BOTH], true)
                && ! $passage->hasEntryActuatorDevice()) {
                $missing[] = "«{$passage->name}» - нет устройства въезда";
            }
            if (in_array($direction, [CarPassageRule::DIRECTION_EXIT, CarPassageRule::DIRECTION_BOTH], true)
                && ! $passage->hasExitActuatorDevice()) {
                $missing[] = "«{$passage->name}» - нет устройства выезда";
            }
        }

        return $missing;
    }

    public function trAttributes(): ?Closure
    {
        $parent = parent::trAttributes() ?? fn() => [];

        return function (mixed $item, int $index) use ($parent): array {
            $attributes = $parent($item, $index);

            if ($item === null) {
                return $attributes;
            }

            $model = $item instanceof ModelDataWrapper ? $item->getOriginal() : $item;

            if ($model instanceof Model) {
                $missing = $this->missingControllers($model);

                if (! empty($missing)) {
                    $attributes['class'] = trim(($attributes['class'] ?? '') . ' passage-misconfigured');
                }
            }

            return $attributes;
        };
    }

    public function search(): array
    {
        return [
            'name',
            'comment',
            'carTags.name',
            'people.last_name',
            'people.first_name',
            'cars.license_plate',
            'passages.name',
        ];
    }

    public function filters(): array
    {
        return [
            CustomText::make('Наименование', 'name')
                ->placeholder('Фильтрация по наименованию'),

            SelectField::make('Теги авто', 'car_tags_filter')
                ->icon('tag')
                ->optionsIcon('tag')
                ->multiple()->nullable()
                ->placeholder('Фильтрация по тегам авто')
                ->options(CarTag::query()->pluck('name', 'id')->toArray())
                ->onApply($this->relationFilter('carTags', 'car_tags.id')),

            SelectField::make('Персоны', 'people_filter')
                ->multiple()->nullable()
                ->placeholder('Фильтрация по персонам')
                ->options($this->personOptions())
                ->onApply($this->relationFilter('people', 'person.id')),

            SelectField::make('Номера автомобилей', 'cars_filter')
                ->multiple()->nullable()
                ->placeholder('Фильтрация по номеру автомобиля')
                ->options(Car::query()->pluck('license_plate', 'id')->toArray())
                ->onApply($this->relationFilter('cars', 'cars.id')),

            SelectField::make('Проезды', 'passages_filter')
                ->multiple()->nullable()
                ->placeholder('Фильтрация по проездам')
                ->options(Passage::query()->pluck('name', 'id')->toArray())
                ->onApply($this->relationFilter('passages', 'passages.id')),

            SelectField::make('Направление', 'direction')
                ->nullable()
                ->placeholder('Фильтрация по направлению')
                ->options(CarPassageRule::DIRECTIONS),

            SelectField::make('Тип правила', 'type')
                ->nullable()
                ->placeholder('Фильтрация по типу правила')
                ->options(CarPassageRule::TYPES),

            CustomText::make('Комментарий', 'comment')
                ->placeholder('Фильтрация по комментарию'),
        ];
    }

    private function relationFilter(string $relation, string $qualifiedKey): \Closure
    {
        return function (Builder $query, $value) use ($relation, $qualifiedKey) {
            if (empty($value)) {
                return $query;
            }
            return $query->whereHas($relation, fn($q) => $q->whereIn($qualifiedKey, (array) $value));
        };
    }

    private function personOptions(): array
    {
        return Person::query()
            ->get()
            ->mapWithKeys(fn(Person $p) => [$p->id => $p->getFullName() ?: ('ID ' . $p->id)])
            ->toArray();
    }
}
