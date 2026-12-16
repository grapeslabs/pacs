<?php

namespace App\MoonShine\Resources;

use App\Jobs\MarkReportsIdentified;
use Illuminate\Support\Facades\DB;
use MoonShine\Support\Enums\Ability;
use App\Models\Person;
use App\Models\Organization;
use App\Models\Tag;
use App\Models\Stream;
use App\Models\VideoAnalyticReport;
use App\MoonShine\Fields\AvatarField;
use App\MoonShine\Fields\IconTextField;
use App\MoonShine\Fields\CustomDate;
use App\MoonShine\Fields\CustomText;
use App\MoonShine\Fields\PhotoField;
use App\MoonShine\Fields\SelectField;
use Carbon\Carbon;
use Illuminate\Contracts\Database\Eloquent\Builder;
use MoonShine\ImportExport\Contracts\HasImportExportContract;
use MoonShine\ImportExport\Traits\ImportExportConcern;
use MoonShine\Support\Enums\Action;
use MoonShine\Laravel\Handlers\Handler;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use MoonShine\Laravel\Fields\Relationships\BelongsTo;
use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Crud\JsonResponse;
use MoonShine\Support\Enums\SortDirection;
use MoonShine\Support\Enums\ToastType;
use MoonShine\Support\ListOf;
use MoonShine\UI\Components\ActionButton;
use MoonShine\UI\Components\FormBuilder;
use MoonShine\UI\Components\Layout\Column;
use MoonShine\UI\Components\Layout\Grid;
use MoonShine\UI\Fields\Date;
use MoonShine\UI\Fields\DateRange;
use MoonShine\UI\Fields\Hidden;
use MoonShine\UI\Fields\Image;
use MoonShine\UI\Fields\Select;
use MoonShine\UI\Fields\Text;
use App\MoonShine\Fields\CustomTextarea;
use MoonShine\Support\Attributes\AsyncMethod;

class UnknownReportResource extends BaseModelResource
{
    protected string $model = VideoAnalyticReport::class;
    protected string $title = 'Отчеты по неизвестным';

    public function indexSubtitle(): ?string
    {
        return 'Лица, не найденные в базе персон';
    }
    protected string $column = 'name';
    protected string $sortColumn = 'id';
    protected SortDirection $sortDirection = SortDirection::DESC;
    protected bool $detailModal = true;
    protected ?string $periodColumn = 'datetime';
    protected ?string $oldPerson = null;

    protected function modifyQueryBuilder(Builder $builder): Builder
    {
        return $builder->with(['stream'])->where('is_unknown', true);
    }

    protected function activeActions(): ListOf
    {
        return parent::activeActions()->except(Action::UPDATE, Action::CREATE, Action::VIEW, Action::DELETE, Action::MASS_DELETE);
    }

    public function indexFields(): iterable
    {
        $personIcon = $this->iconFile('person');

        return [
            Date::make('Дата и время', 'datetime')
                ->withTime()
                ->sortable(),

            AvatarField::make('Персона', 'person_photobank_id')
                ->text(fn($item) => 'Неизвестное лицо')
                ->subtext(fn($item) => $item->data['unknown_uuid'] ?? $item->person_photobank_id)
                ->icon($personIcon)
                ->sortable(),

            IconTextField::make('Камера', 'camera_id')
                ->text(fn($item) => $item->stream?->name ?? 'Камера удалена')
                ->deleted(fn($item) => $item->stream === null),

            Image::make('Фото', 'snapshot_path_display', fn($item) => basename($item->data['snapshot_path'] ?? ''))
                ->disk('analytic')
                ->dir('thumbnails')
        ];
    }

    public function rowButtons(ListOf $default): ListOf
    {
        return parent::rowButtons($default)->prepend($this->getIdentificationButton());
    }

    protected function getIdentificationButton(): ActionButton
    {
        return ActionButton::make(
            '',
            fn($item) => $this->getAsyncMethodUrl(
                method: 'getIdentifyForm',
                params: [
                    'item_id' => $item->getKey(),
                    '_component_name' => $this->getListComponentName(),
                    '_async_form' => true,
                ]
            )
        )
            ->icon($this->iconFile('user-plus'), true)
            ->class(['js-identify-button', 'ds-rowbtn'])
            ->customAttributes([
                '@click.prevent.stop' => "\$dispatch('modal-toggled', { id: '{$this->safeModalName}', title: 'Идентификация персоны' })",
            ])
            ->async(selector: "#{$this->safeModalName}_content");
    }


    public function detailModalData(\Illuminate\Database\Eloquent\Model $item): array
    {
        /** @var VideoAnalyticReport $item */
        $snapshot = $item->data['snapshot_path'] ?? null;
        $photo    = $snapshot
            ? Storage::disk('analytic')->url('thumbnails/' . basename($snapshot))
            : null;

        $uuid = $item->data['unknown_uuid'] ?? $item->person_photobank_id;

        $userPlus = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M11 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8"/><path d="M4 20a7 7 0 0 1 12.5-4.3"/><path d="M18 14v6"/><path d="M15 17h6"/></svg>';

        $identifyBtn = (string) ActionButton::make(
            'Добавить в базу',
            $this->getAsyncMethodUrl('getIdentifyForm', params: [
                'item_id' => $item->getKey(),
                '_component_name' => $this->getListComponentName(),
                '_async_form' => true,
            ], page: $this->getIndexPage())
        )
            ->icon($userPlus, true)
            ->async(selector: "#{$this->safeModalName}_content")
            ->customAttributes([
                'class' => 'dm-btn dm-btn--primary',
                '@click.prevent.stop' => "\$dispatch('modal-toggled', { id: '{$this->safeModalName}', title: 'Идентификация персоны' }); \$dispatch('modal-toggled', { id: 'detail-modal' })",
            ]);

        return [
            'title'    => 'Неопознанное лицо',
            'layout'   => 'portrait',
            'photo'    => $photo,
            'rows'     => [
                ['k' => 'Дата, время',   'v' => $item->datetime ? $item->datetime->format('d.m.Y, H:i:s') : '—', 'mono' => true],
                ['k' => 'Статус',        'badge' => ['label' => 'Неизвестное лицо', 'tone' => 'yellow']],
                ['k' => 'Идентификатор', 'v' => $uuid, 'mono' => true],
                ['k' => 'Камера',        'v' => $item->stream?->name ?? 'Камера удалена'],
            ],
            'footer'   => ['html' => $identifyBtn],
        ];
    }

    public function asyncMethodAbilities(): array
    {
        return array_merge(parent::asyncMethodAbilities(), [
            'getIdentifyForm' => Ability::UPDATE,
            'savePerson' => Ability::UPDATE,
        ]);
    }

    #[AsyncMethod]
    public function getIdentifyForm(CrudRequestContract $request): string
    {
        $itemId = $request->get('item_id');
        $item = VideoAnalyticReport::find($itemId);
        if (!$item) {
            return "Запись #{$itemId} не найдена в базе данных";
        }

        return $this->identifyFormBuilder($item)->render();
    }

    protected function identifyFormBuilder(VideoAnalyticReport $item): FormBuilder
    {
        $photoPath = $item->data['snapshot_path'] ?? null;
        $photoValue = $photoPath ? ['thumbnails/' . basename($photoPath)] : [];

        return FormBuilder::make()
            ->action($this->getAsyncMethodUrl('savePerson', null, ['item_id' => $item->getKey()]))
            ->async()
            ->fill(['photo' => $photoValue])
            ->fields([
                Hidden::make('grapesva_uuid')->default($item->person_photobank_id),
                Grid::make([
                    Column::make([
                        CustomText::make('Фамилия', 'last_name')
                            ->min(2,'Минимум 2 символа')
                            ->max(50, 'Максимум 50 символов')
                            ->pattern('/^[А-Яа-яA-Za-zЁё\s\-]+$/u', 'Допустимы только буквы, пробел и дефис')
                            ->nameFormat('Фамилия должна содержать буквы')
                            ->placeholder('Иванов')
                            ->required(),
                    ])->columnSpan(6),
                    Column::make([
                        CustomText::make('Имя', 'first_name')
                            ->min(2,'Минимум 2 символа')
                            ->max(50, 'Максимум 50 символов')
                            ->pattern('/^[А-Яа-яA-Za-zЁё\s\-]+$/u', 'Допустимы только буквы, пробел и дефис')
                            ->nameFormat()
                            ->required()
                            ->placeholder('Иван'),
                    ])->columnSpan(6),
                ]),
                Grid::make([
                    Column::make([
                        CustomText::make('Отчество', 'middle_name')
                            ->min(2,'Минимум 2 символа')
                            ->max(50, 'Максимум 50 символов')
                            ->pattern('/^[А-Яа-яA-Za-zЁё\s\-]+$/u', 'Допустимы только буквы, пробел и дефис')
                            ->nameFormat('Отчество должно содержать буквы')
                            ->placeholder('Иванович'),
                    ])->columnSpan(6),
                    Column::make([
                        CustomDate::make('Дата рождения', 'birth_date')
                            ->before(Carbon::now(), 'Дата рождения не может быть будущим')
                            ->after(Carbon::now()->subYears(120), 'Дата рождения не может быть более 120 лет назад')
                            ->format('d.m.Y')
                            ->sortable(),
                    ])->columnSpan(6),
                ]),
                Grid::make([
                    Column::make([
                        CustomText::make('Номер удостоверения', 'certificate_number')
                            ->unique('person', 'certificate_number', 'Номер удостоверения должен быть уникальным'),
                    ])->columnSpan(6),
                    Column::make([
                        SelectField::make('Организация', 'organization_id')
                            ->placeholder('Выберите организацию')
                            ->icon('magnifier')
                            ->optionsIcon('organization')
                            ->options(Organization::query()->get()->map(fn($o) => [
                                'id'      => $o->id,
                                'name'    => $o->short_name,
                                'subtext' => $o->inn ? 'ИНН ' . $o->inn : null,
                            ])->toArray())
                            ->nullable(),
                    ])->columnSpan(6),
                ]),

                PhotoField::make('Фото', 'photo')
                    ->multiple()
                    ->disk('analytic')
                    ->dir('thumbnails')
                    ->allowedExtensions(['jpg', 'png', 'jpeg', 'gif']),
                SelectField::make('Теги', 'tags')
                    ->icon('tag')
                    ->optionsIcon('tag')
                    ->placeholder('Введите тег')
                    ->options(Tag::select('id', 'name')->get())
                    ->multiple(true)
                    ->creatable(true, route('tags.store')),
                CustomTextarea::make('Комментарий', 'comment')->placeholder('Дополнительная информацию'),
                Grid::make([
                    Column::make([
                        CustomDate::make('Заморозить с', 'frozen_start')
                            ->withTime()
                            ->nullable(),
                    ])->columnSpan(6),
                    Column::make([
                        CustomDate::make('Заморозить до', 'frozen_end')
                            ->withTime()
                            ->nullable()
                    ])->columnSpan(6)
                ])
            ])
            ->submit('Сохранить', ['class' => 'js-form-sidebar-submit']);
    }

    #[AsyncMethod]
    public function savePerson(CrudRequestContract $request)
    {
        $data = $request->all();
        $report = VideoAnalyticReport::find($request->get('item_id'));
        $photos = $this->collectIdentifyPhotos($request, $report);

        $person = DB::transaction(function () use ($data, $photos, $request) {
            $person = Person::create([
                'grapesva_uuid' => $data['grapesva_uuid'] ?? null,
                'last_name' => $data['last_name'] ?? null,
                'first_name' => $data['first_name'] ?? null,
                'middle_name' => $data['middle_name'] ?? null,
                'birth_date' => $data['birth_date'] ?? null,
                'certificate_number' => $data['certificate_number'] ?? null,
                'organization_id' => $data['organization_id'] ?? null,
                'comment' => $data['comment'] ?? null,
                'frozen_start' => $data['frozen_start'] ?? null,
                'frozen_end' => $data['frozen_end'] ?? null,
                'photo' => $photos,
            ]);

            if ($request->has('tags')) {
                $person->tags()->sync($request->get('tags'));
            }

            return $person;
        });

        MarkReportsIdentified::dispatch($person->grapesva_uuid);

        return JsonResponse::make()
            ->toast('Персона успешно идентифицирована!', ToastType::SUCCESS)
            ->redirect($this->getUrl());
    }

    protected function collectIdentifyPhotos(CrudRequestContract $request, ?VideoAnalyticReport $report): array
    {
        $photos = [];

        if ($request->hasFile('photo')) {
            $files = $request->file('photo');
            $files = is_array($files) ? $files : [$files];

            foreach ($files as $file) {
                $photos[] = $file->store('person/photos', 'public');
            }
        }

        foreach ((array) $request->input('hidden_photo', []) as $filename) {
            $path = $this->copySnapshotToPersonPhotos((string) $filename);

            if ($path !== null) {
                $photos[] = $path;
            }
        }

        if ($photos === [] && ! empty($report?->data['snapshot_path'])) {
            $path = $this->copySnapshotToPersonPhotos((string) $report->data['snapshot_path']);

            if ($path !== null) {
                $photos[] = $path;
            } else {
                Log::warning('Идентификация персоны: снимок отчёта не найден на диске', [
                    'report_id'     => $report->id,
                    'snapshot_path' => $report->data['snapshot_path'],
                ]);
            }
        }

        return array_values(array_unique($photos));
    }

    protected function copySnapshotToPersonPhotos(string $filename): ?string
    {
        $basename = basename($filename);

        if ($basename === '') {
            return null;
        }

        $sourcePath = 'thumbnails/' . $basename;
        $newPath = 'person/photos/' . $basename;

        if (Storage::disk('analytic')->exists($sourcePath)) {
            Storage::disk('public')->put($newPath, Storage::disk('analytic')->get($sourcePath));

            return $newPath;
        }

        return Storage::disk('public')->exists($newPath) ? $newPath : null;
    }

    public function search(): array
    {
        return [];
    }

    public function filters(): array
    {
        return [
            DateRange::make('Период отчётности',  'datetime')->withTime(),
            SelectField::make('Видеопоток', 'camera_id')
                ->options(Stream::query()->pluck('name', 'uid')->toArray())
                ->nullable(),
        ];
    }

    public function exportFields(): iterable
    {
        return [
            Text::make('Персона', 'data')
                ->changeFill(function($item) {
                    $data = is_string($item->data) ? json_decode($item->data, true) : $item->data;

                    return empty($data['unknown_uuid']) ? 'Неизвестная персона' : $data['unknown_uuid'];
                }),

            Date::make('Дата и время', 'datetime')
                ->format('d.m.Y H:i:s'),

            Text::make('Камера', 'camera_id')
                ->changeFill(function ($item) {
                    if (empty($item->camera_id)) return 'Неизвестная камера';
                    static $cameraCache = [];

                    if (!array_key_exists($item->camera_id, $cameraCache)) {
                        $cameraCache[$item->camera_id] = Stream::where('uid', $item->camera_id)->first()?->name;
                    }

                    return $cameraCache[$item->camera_id] ?? 'Неизвестная камера';
                }),

            Text::make('Имя файла фото', 'data')
                ->changeFill(function($item) {
                    $data = is_string($item->data) ? json_decode($item->data, true) : $item->data;

                    return !empty($data['snapshot_path']) ? basename($data['snapshot_path']) : '';
                }),
        ];
    }
}
