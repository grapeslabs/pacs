<?php

namespace App\MoonShine\Resources;

use App\Models\Car;
use Illuminate\Validation\Rule;
use App\Models\CarBrand;
use App\Models\CarColor;
use App\Models\Organization;
use App\Models\Person;
use App\Models\CarTag;
use App\Models\CarPassageRule;
use App\MoonShine\Fields\SelectField;
use App\MoonShine\Fields\TagsField;
use App\MoonShine\Resources\CarBrandResource;
use App\MoonShine\Resources\CarColorResource;
use App\MoonShine\Resources\OrganizationResource;
use MoonShine\Laravel\Fields\Relationships\BelongsTo;
use MoonShine\Laravel\Fields\Relationships\BelongsToMany;
use MoonShine\UI\Components\Layout\Column;
use MoonShine\UI\Components\Layout\Grid;
use MoonShine\UI\Components\Badge;
use MoonShine\Laravel\Pages\Crud\IndexPage;
use MoonShine\Laravel\Resources\ModelResource;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Text;
use MoonShine\UI\Fields\Select;
use App\MoonShine\Fields\ColorSwatchField;
use App\MoonShine\Fields\CustomText;
use App\MoonShine\Fields\CustomTextarea;
use App\MoonShine\Fields\LicensePlateField;
use App\MoonShine\Fields\NameListField;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Contracts\Database\Eloquent\Builder;
use MoonShine\UI\Fields\Textarea;
use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Contracts\Core\DependencyInjection\FieldsContract;

class CarResource extends BaseModelResource
{
    protected string $model = Car::class;
    protected string $title = 'Автомобили';

    public function indexSubtitle(): ?string
    {
        return $this->countSubtitle('автомобиль', 'автомобиля', 'автомобилей');
    }
    protected ?string $editModalTitle = 'Редактирование автомобиля';
    protected bool $detailSidebar = true;
    protected ?string $createLabel = 'Добавить автомобиль';


    public function detailSidebarData(Model $item): array
    {
        $item->loadMissing(['brand', 'color', 'organization', 'people', 'tags']);

        $icPerson = $this->iconFile('person');
        $icCar = $this->iconFile('car');

        $sections = [
            [
                'icon' => $icCar,
                'title' => 'Данные',
                'fields' => [
                    ['label' => 'Марка', 'value' => $item->brand?->name],
                    ['label' => 'Цвет', 'value_html' => ColorSwatchField::swatchHtml($item->color?->name)],
                    ['label' => 'Организация', 'value' => $item->organization?->short_name],
                ],
            ],
        ];

        if ($item->people->isNotEmpty()) {
            $personRes = app(PersonResource::class);
            $sections[] = [
                'icon' => $icPerson,
                'title' => 'Персоны',
                'items' => $item->people->map(fn($p) => [
                    'title' => trim($p->last_name . ' ' . $p->first_name . ' ' . ($p->middle_name ?? '')),
                    'actions' => [$this->detailChevronTo($personRes, $p->getKey())],
                ])->all(),
            ];
        }

        if (! blank($item->comment)) {
            $sections[] = [
                'icon' => $this->iconFile('comment'),
                'title' => 'Комментарий',
                'text' => $item->comment,
            ];
        }

        return [
            'title' => 'Карточка автомобиля',
            'subtitle' => $item->brand?->name,
            'hero' => [
                'title' => $item->brand?->name ?: $item->license_plate,
                'plate' => $this->parsePlate((string) $item->license_plate),
                'icon' => $icCar,
                'tags' => $item->tags->pluck('name')->all(),
            ],
            'sections' => $sections,
            'footer' => [
                ['spacer' => true],
                ['html' => $this->detailEditButtonHtml($item)],
            ],
        ];
    }

    private function parsePlate(string $plate): ?array
    {
        if (trim($plate) === '') {
            return null;
        }
        $normalized = mb_strtoupper(preg_replace('/\s+/u', '', $plate) ?? '');
        $letters = 'АВЕКМНОРСТУХABEKMHOPCTYX';
        if (preg_match('/^([' . $letters . '])(\d{3})([' . $letters . ']{2})(\d{2,3})$/u', $normalized, $m)) {
            return ['main' => $m[1] . ' ' . $m[2] . ' ' . $m[3], 'region' => $m[4]];
        }

        return ['main' => trim($plate), 'region' => ''];
    }

    /**
     * Переопределяем сохранение для синхронизации с Pingate
     */
    public function save(DataWrapperContract $item, ?FieldsContract $fields = null): DataWrapperContract
    {
        $data = request()->all();
        $personIds = $data['people_ids'] ?? [];
        $ruleIds = $data['rule_ids'] ?? [];

        if (isset($data['license_plate'])) {
            $data['license_plate'] = $this->cleanLicensePlate($data['license_plate']);
        }

        unset($data['people_ids'], $data['rule_ids']);

        $originalRequest = request()->duplicate();
        request()->replace($data);

        try {
            $savedItem = parent::save($item, $fields);

            $model = $savedItem->getOriginal();

            if ($model instanceof Model && $model->id) {
                // Синхронизируем привязанных людей
                $model->people()->sync($personIds);

                $model->rules()->sync($ruleIds);

                // Отправляем автомобиль в Pingate контроллеры
                $this->syncCarWithPingateControllers($model);
            }

            return $savedItem;
        } finally {
            request()->replace($originalRequest->all());
        }
    }

    /**
     * Синхронизация автомобиля с Pingate контроллерами
     */
    public function syncCarWithPingateControllers(Car $car): void
    {
        try {
            // Получаем все Pingate контроллеры
            $controllers = \GrapesLabs\PinvideoSkud\Models\SkudController::where('type', 'pingate')->get();

            if ($controllers->isEmpty()) {
                Log::info('No Pingate controllers found for car sync', ['car_id' => $car->id]);
                return;
            }

            $licensePlate = $this->cleanLicensePlate($car->license_plate);

            if (empty($licensePlate)) {
                Log::warning('Car has empty license plate, skipping SKUD sync', ['car_id' => $car->id]);
                return;
            }

            foreach ($controllers as $controller) {
                try {
                    // Отправляем номер на контроллер
                    $result = \GrapesLabs\PinvideoSkud\Controllers\PinGateController\PingateOutputPacketProcessor::add_cars(
                        $controller->id,
                        [$licensePlate]
                    );

                    Log::info('Car sent to Pingate controller', [
                        'car_id' => $car->id,
                        'license_plate' => $licensePlate,
                        'controller_id' => $controller->id,
                        'controller_sn' => $controller->serial_number,
                        'result' => $result,
                    ]);

                } catch (\Exception $e) {
                    Log::error('Error sending car to Pingate controller', [
                        'car_id' => $car->id,
                        'controller_id' => $controller->id,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString(),
                    ]);
                }
            }

            session()->flash('message', 'Автомобиль добавлен во все Pingate контроллеры');

        } catch (\Exception $e) {
            Log::error('Pingate sync failed for car', [
                'car_id' => $car->id ?? 'new',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            session()->flash('error', 'Ошибка добавления автомобиля в СКУД: ' . $e->getMessage());
        }
    }

    /**
     * Переопределение удаление для удаления из Pingate
     */
    public function delete($item, ?\MoonShine\Contracts\Core\DependencyInjection\FieldsContract $fields = null): bool
    {
        // Удаляем номер из Pingate контроллеров
        $car = $item instanceof DataWrapperContract ? $item->getOriginal() : $item;
        $this->removeCarFromPingateControllers($car);
        return parent::delete($item, $fields);
    }

    /**
     * Удаление автомобиля из Pingate контроллеров
     */
    protected function removeCarFromPingateControllers(Car $car): void
    {
        try {
            $controllers = \GrapesLabs\PinvideoSkud\Models\SkudController::where('type', 'pingate')->get();

            if ($controllers->isEmpty()) {
                return;
            }

            $licensePlate = $this->cleanLicensePlate($car->license_plate);

            if (empty($licensePlate)) {
                return;
            }

            foreach ($controllers as $controller) {
                try {
                    // Удаляем номер из контроллера
                    $result = \GrapesLabs\PinvideoSkud\Controllers\PinGateController\PingateOutputPacketProcessor::del_cars(
                        $controller->id,
                        [$licensePlate]
                    );

                    Log::info('Car removed from Pingate controller', [
                        'car_id' => $car->id,
                        'license_plate' => $licensePlate,
                        'controller_id' => $controller->id,
                        'result' => $result,
                    ]);

                } catch (\Exception $e) {
                    Log::error('Error removing car from Pingate controller', [
                        'car_id' => $car->id,
                        'controller_id' => $controller->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

        } catch (\Exception $e) {
            Log::error('Pingate removal failed for car', [
                'car_id' => $car->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Переопределение массового удаления для удаления из Pingate
     */
    public function massDelete(array $ids): void
    {
        // Сначала получаем автомобили для удаления из Pingate
        $cars = Car::whereIn('id', $ids)->get();

        // Удаляем каждый автомобиль из Pingate контроллеров
        foreach ($cars as $car) {
            $this->removeCarFromPingateControllers($car);
        }

        // Теперь выполняем массовое удаление из БД
        parent::massDelete($ids);
    }


    protected function licensePlateMaskJs(): string
    {
        return <<<'JS'
        const el = $event.target;
        const LAT = { A: "А", B: "В", E: "Е", K: "К", M: "М", H: "Н", O: "О", P: "Р", C: "С", T: "Т", Y: "У", X: "Х" };
        const LETTERS = "АВЕКМНОРСТУХ";
        const raw = el.value.toUpperCase();
        const caretAt = el.selectionStart === null ? raw.length : el.selectionStart;
        const typedBefore = raw.slice(0, caretAt).replace(/\s+/g, "").length;
        const chars = raw.replace(/\s+/g, "").split("").map(ch => LAT[ch] || ch);
        const out = [];
        for (const ch of chars) {
            if (out.length >= 9) break;
            const pos = out.length;
            if (pos === 0 || pos === 4 || pos === 5) {
                if (LETTERS.indexOf(ch) !== -1) out.push(ch);
            } else if (/[0-9]/.test(ch)) {
                out.push(ch);
            }
        }
        let formatted = out.slice(0, 1).join("");
        if (out.length > 1) formatted += " " + out.slice(1, 4).join("");
        if (out.length > 4) formatted += " " + out.slice(4, 6).join("");
        if (out.length > 6) formatted += " " + out.slice(6, 9).join("");
        let caret = 0;
        let seen = 0;
        while (caret < formatted.length && seen < typedBefore) {
            if (formatted[caret] !== " ") seen++;
            caret++;
        }
        value = formatted;
        el.value = formatted;
        $nextTick(() => el.setSelectionRange(caret, caret));
        JS;
    }

    /**
     * Очистка номера от пробелов и форматирование
     */
    protected function cleanLicensePlate(string $licensePlate): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', '', $licensePlate) ?? '');
    }

    public function deleteConfirmation(\Illuminate\Database\Eloquent\Model $item): array
    {
        $brand = $item->brand?->name;
        return [
            'title' => 'Удалить автомобиль?',
            'text'  => 'Автомобиль «' . ($item->license_plate ?: '—') . '»'
                . ($brand ? ' (' . $brand . ')' : '')
                . ' будет удалён из базы. Привязка к персонам снимется, а ранее зафиксированные проезды останутся в журнале событий.',
        ];
    }

    public function indexFields(): iterable
    {
        return [
            LicensePlateField::make('ГРЗ', 'license_plate')->sortable(),
            BelongsTo::make('Марка', 'brand', 'name', resource: CarBrandResource::class)
                ->sortable(),
            ColorSwatchField::make('Цвет', 'color', fn($item) => $item->color?->name),
            NameListField::make('Персоны', 'people', fn($item) => $item->people
                ->map(fn($p) => trim(($p->last_name ?? '') . ' ' . ($p->first_name ?? '') . ' ' . ($p->middle_name ?? '')))
                ->filter()
                ->values()
                ->all())
                ->sortable(function (
                    Builder $query,
                    string $column,
                    string $direction,
                ) {
                    return $query->orderBy(
                        DB::raw("(SELECT last_name FROM person WHERE person.id IN (SELECT person_id FROM car_person WHERE car_person.car_id = cars.id) ORDER BY last_name {$direction} LIMIT 1)"),
                        $direction,
                    );
                }),
            TagsField::make('Теги', 'tags', fn($item) => $item->tags->pluck('name')->all()),

            Text::make('Распознаваний', 'passage_events_count')
                ->sortable('passage_events_count'),
            BelongsTo::make('Организация', 'organization', fn($item) => $item->short_name, resource: OrganizationResource::class)
                ->nullable()
                ->sortable(),
            Text::make('Комментарий', 'comment')
                ->sortable(),
        ];
    }

    public function formFields(): iterable
    {
        $personIds = [];
        $ruleIds = [];
        if ($this->getItem() && $this->getItem()->exists) {
            $personIds = $this->getItem()->people->pluck('id')->toArray();
            $ruleIds = $this->getItem()->rules->pluck('id')->toArray();
        }

        return [
            CustomText::make('Госномер (ГРЗ)', 'license_plate')
                ->required()
                ->customAttributes([
                    'x-on:input' => $this->licensePlateMaskJs(),
                    'maxlength' => '12',
                ])
                ->placeholder('А 000 АА 777')
                ->hint('Буквы А, В, Е, К, М, Н, О, Р, С, Т, У, Х и цифры')
                ->unique('cars', 'license_plate', 'Данный ГРЗ уже зарегистрирован в системе', 'license_plate', 8),
            Grid::make([
                Column::make([
                    SelectField::make('Марка', 'brand_id')
                        ->required()
                        ->placeholder('Выберите марку')
                        ->options(CarBrand::query()->pluck('name', 'id')->toArray()),
                ])->columnSpan(6),
                Column::make([
                    SelectField::make('Цвет', 'color_id')
                        ->required()
                        ->placeholder('Выберите цвет')
                        ->options(CarColor::query()->pluck('name', 'id')->toArray()),
                ])->columnSpan(6),
            ]),
            SelectField::make('Персоны', 'people_ids')
                ->icon('magnifier')
                ->optionsIcon('person')
                ->placeholder('Выберите персоны')
                ->options(Person::query()->get()->map(fn($p) => [
                    'id'   => $p->id,
                    'name' => trim(($p->last_name ?? '') . ' ' . ($p->first_name ?? '') . ' ' . ($p->middle_name ?? '')),
                ])->toArray())
                ->multiple()
                ->default($personIds),

            SelectField::make('Организация', 'organization_id')
                ->icon('magnifier')
                ->optionsIcon('organization')
                ->placeholder('Выберите организацию')
                ->options(Organization::query()->get()->map(fn($o) => [
                    'id'      => $o->id,
                    'name'    => $o->short_name,
                    'subtext' => $o->inn ? 'ИНН ' . $o->inn : null,
                ])->toArray())
                ->nullable(),

            SelectField::make('Теги авто', 'tags')
                ->icon('tag')
                ->optionsIcon('tag')
                ->placeholder('Выберите или создайте теги')
                ->options(CarTag::select('id', 'name')->get())
                ->multiple(true)
                ->creatable(true, route('car-tags.store')),
            CustomTextarea::make('Комментарий', 'comment')
                ->placeholder('Дополнительная информация')
                ->nullable(),
            SelectField::make('Правила проезда', 'rule_ids')
                ->placeholder('Выберите правила проезда')
                ->options(CarPassageRule::query()->pluck('name', 'id')->toArray())
                ->multiple()
                ->nullable()
                ->default($ruleIds),
        ];
    }

    public function detailFields(): iterable
    {
        return [
            ID::make(),
            Text::make('ГРЗ', 'license_plate'),
            Select::make('Марка', 'brand_id')
                ->options(CarBrand::query()->pluck('name', 'id')->toArray()),
            Select::make('Цвет', 'color_id')
                ->options(CarColor::query()->pluck('name', 'id')->toArray()),
            Select::make('Организация', 'organization_id')
                ->options(Organization::query()->pluck('short_name', 'id')->toArray()),
            Textarea::make('Комментарий', 'comment')->placeholder('Дополнительная информацию'),
        ];
    }

    public function prepareForValidation(): void
    {
        if (request()->has('license_plate')) {
            request()->merge([
                'license_plate' => $this->cleanLicensePlate((string) request()->input('license_plate')),
            ]);
        }
    }

    public function rules($item): array
    {
        return [
            'license_plate' => ['required', 'string', 'max:20', Rule::unique('cars', 'license_plate')->ignore($item?->id)->withoutTrashed()],
            'brand_id' => ['required', 'exists:car_brands,id'],
            'color_id' => ['required', 'exists:car_colors,id'],
            'organization_id' => ['nullable', 'exists:organizations,id'],
            'people_ids' => ['nullable', 'array'],
            'people_ids.*' => ['exists:person,id'],
            'rule_ids' => ['nullable', 'array'],
            'rule_ids.*' => ['exists:car_passage_rules,id'],
            'comment' => ['nullable', 'string'],
        ];
    }

    public function search(): array
    {
        return ['license_plate', 'organization.short_name', 'brand.name', 'color.name', 'people.last_name', 'tags.name', 'comment'];
    }

    public function filters(): array
    {
        return [
            CustomText::make('ГРЗ', 'license_plate')
                ->customAttributes([
                    'x-on:input' => $this->licensePlateMaskJs(),
                    'placeholder' => 'Фильтрация по ГРЗ',
                    'maxlength' => '12',
                ]),
            SelectField::make('Марка', 'brand_id')
                ->placeholder('Фильтрация по марке')
                ->options(CarBrand::query()->pluck('name', 'id')->toArray())
                ->nullable(),
            SelectField::make('Цвет', 'color_id')
                ->placeholder('Фильтрация по цвету')
                ->options(CarColor::query()->pluck('name', 'id')->toArray())
                ->nullable(),
            SelectField::make('Организация', 'organization_id')
                ->icon('magnifier')
                ->optionsIcon('organization')
                ->placeholder('Фильтрация по организации')
                ->options(Organization::query()->get()->map(fn($o) => [
                    'id'      => $o->id,
                    'name'    => $o->short_name,
                    'subtext' => $o->inn ? 'ИНН ' . $o->inn : null,
                ])->toArray())
                ->nullable(),
            SelectField::make('Персоны', 'people_filter')
                ->placeholder('Фильтрация по персонам')
                ->options(Person::query()->pluck('last_name', 'id')->toArray())
                ->multiple()
                ->nullable()
                ->onApply(function (Builder $query, $value) {
                    if (empty($value)) {
                        return $query;
                    }

                    return $query->whereHas('people', function ($q) use ($value) {
                        $q->whereIn('person.id', (array)$value);
                    });
                }),
            SelectField::make('Теги авто', 'tags_filter')
                ->icon('tag')
                ->optionsIcon('tag')
                ->placeholder('Фильтрация по тегам авто')
                ->options(CarTag::query()->pluck('name', 'id')->toArray())
                ->multiple()
                ->nullable()
                ->onApply(function (Builder $query, $value) {
                    if (empty($value)) {
                        return $query;
                    }

                    return $query->whereHas('tags', function ($q) use ($value) {
                        $q->whereIn('car_tags.id', (array)$value);
                    });
                }),
            SelectField::make('Тип добавления', 'source')
                ->options(Car::SOURCES)
                ->placeholder('Все')
                ->nullable(),
            Text::make('Комментарий', 'comment')
                ->placeholder('Фильтрация по комментарию'),
        ];
    }

    protected function modifyQueryBuilder(Builder $builder): Builder
    {
        return $builder
            ->with(['brand', 'color', 'organization', 'people', 'tags'])
            ->withCount('passageEvents');
    }
}
