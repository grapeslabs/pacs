<?php

namespace App\MoonShine\Resources;

use App\Models\GuestTerminal;
use App\MoonShine\Fields\AvatarField;
use App\MoonShine\Fields\CustomText;
use App\MoonShine\Fields\SelectField;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use MoonShine\Support\Enums\Ability;
use MoonShine\Crud\JsonResponse;
use MoonShine\Contracts\Core\DependencyInjection\CrudRequestContract;
use MoonShine\Support\Enums\ToastType;
use MoonShine\UI\Components\ActionButton;
use MoonShine\UI\Fields\ID;
use MoonShine\UI\Fields\Preview;
use MoonShine\UI\Fields\Switcher;
use MoonShine\UI\Fields\Text;
use MoonShine\Support\Attributes\AsyncMethod;

class GuestTerminalResource extends BaseModelResource
{
    protected string $model = GuestTerminal::class;
    protected string $title = 'Гостевые терминалы';

    public function indexSubtitle(): ?string
    {
        return $this->countSubtitle('терминал', 'терминала', 'терминалов');
    }

    protected ?string $editModalTitle = 'Редактирование терминала';
    protected ?string $createLabel = 'Добавить терминал';
    protected string $column = 'name';
    protected bool $detailSidebar = true;
    protected bool $softDelete = false;

    public function menuGroup(): string
    {
        return 'Оборудование';
    }

    public function deleteConfirmation(Model $item): array
    {
        return [
            'title' => 'Удалить терминал?',
            'text'  => '«' . ($item->name ?: 'Терминал') . '» будет отвязан и перестанет работать.',
        ];
    }

    private function formatCode(?string $code): string
    {
        return $code ? substr($code, 0, 4) . ' ' . substr($code, 4) : '';
    }

    private function codeBadge(string $text, string $background, string $color, bool $monospace = false): HtmlString
    {
        $font = $monospace ? "font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:0.04em;" : '';

        return new HtmlString(
            '<span style="display:inline-flex;align-items:center;padding:4px 11px;'
            . 'border-radius:4px;background:' . $background . ';color:' . $color . ';font-size:12px;'
            . 'font-weight:600;white-space:nowrap;' . $font . '">' . $text . '</span>'
        );
    }

    public function indexFields(): iterable
    {
        return [
            AvatarField::make('Название', 'name')
                ->icon($this->iconFile('phone'))
                ->text(fn($item) => $item->name)
                ->subtext(fn($item) => $item->last_seen_at
                    ? 'Активность ' . $item->last_seen_at->format('d.m.y H:i')
                    : 'Ни разу не подключался')
                ->sortable(),

            Preview::make('Код привязки')
                ->changeFill(function ($item) {
                    if ($item->pairingCodeIsValid()) {
                        return $this->codeBadge($this->formatCode($item->pairing_code), '#EAEDF8', '#4E4E61', true);
                    }
                    if ($item->token_hash) {
                        return $this->codeBadge('Привязан', '#F1F2F6', '#9A9AB0');
                    }
                    if ($item->pairing_code) {
                        return $this->codeBadge('Код истёк', '#FDEDED', '#B23B3B');
                    }
                    return '-';
                }),

            Switcher::make('Активен', 'is_active')
                ->onValue(1)
                ->offValue(0)
                ->updateOnPreview()
                ->sortable(),
        ];
    }

    public function formFields(): iterable
    {
        return [
            ID::make(),

            CustomText::make('Название', 'name')
                ->max(255)
                ->required()
                ->placeholder('Например: Терминал на ресепшене'),

            SelectField::make('Статус', 'is_active')
                ->options([
                    '1' => 'Активен',
                    '0' => 'Деактивирован',
                ])
                // bool-cast модели ('' / false) не совпадает с ключами options — отдаём строку '1'/'0'
                ->changeFill(fn($item) => ($item->is_active ?? true) ? '1' : '0')
                ->default('1'),
        ];
    }

    public function detailFields(): iterable
    {
        return [
            ID::make(),
            Text::make('Название', 'name'),
            Text::make('Статус', 'is_active')
                ->setValue(fn($item) => $item->is_active ? 'Активен' : 'Деактивирован'),
            Text::make('Последняя активность', 'last_seen_at')
                ->setValue(fn($item) => $item->last_seen_at?->format('d.m.Y H:i') ?: '-'),
        ];
    }

    public function rules($item): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function search(): array
    {
        return ['name'];
    }

    public function filters(): array
    {
        return [
            Text::make('Название', 'name')
                ->placeholder('Поиск по названию'),
            Switcher::make('Активен', 'is_active')
                ->onValue(true)
                ->offValue(false),
        ];
    }

    public function detailSidebarData(Model $item): array
    {
        $icPhone = $this->iconFile('phone');
        $icGear = $this->iconFile('gear');
        $icKey = $this->iconFile('key');

        if ($item->pairingCodeIsValid()) {
            $code = e($item->pairing_code);
            $copyHandler = "((t)=>{const done=()=>window.dispatchEvent(new CustomEvent('toast',"
                . "{detail:{type:'success',text:'Код скопирован'}}));"
                . "if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(t).then(done)}"
                . "else{const ta=document.createElement('textarea');ta.value=t;ta.style.position='fixed';"
                . "ta.style.opacity='0';document.body.appendChild(ta);ta.select();"
                . "document.execCommand('copy');ta.remove();done()}})('" . $code . "')";
            $pairingValue = [
                'label' => 'Код привязки',
                'value_html' => '<div style="display:flex;align-items:center;gap:8px;">'
                    . '<span style="font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;'
                    . 'font-size:20px;font-weight:600;letter-spacing:0.08em;color:#4E4E61;">'
                    . $this->formatCode($code) . '</span>'
                    . '<button type="button" title="Скопировать" style="display:inline-flex;align-items:center;'
                    . 'justify-content:center;width:28px;height:28px;border:none;background:transparent;'
                    . 'border-radius:8px;cursor:pointer;color:#7F7F9D;" '
                    . 'onclick="' . e($copyHandler) . '">'
                    . '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M9 15C9 12.1716 9 10.7574 9.87868 9.87868C10.7574 9 12.1716 9 15 9L16 9C18.8284 9 20.2426 9 21.1213 9.87868C22 10.7574 22 12.1716 22 15V16C22 18.8284 22 20.2426 21.1213 21.1213C20.2426 22 18.8284 22 16 22H15C12.1716 22 10.7574 22 9.87868 21.1213C9 20.2426 9 18.8284 9 16L9 15Z"></path><path d="M16.9999 9C16.9975 6.04291 16.9528 4.51121 16.092 3.46243C15.9258 3.25989 15.7401 3.07418 15.5376 2.90796C14.4312 2 12.7875 2 9.5 2C6.21252 2 4.56878 2 3.46243 2.90796C3.25989 3.07417 3.07418 3.25989 2.90796 3.46243C2 4.56878 2 6.21252 2 9.5C2 12.7875 2 14.4312 2.90796 15.5376C3.07417 15.7401 3.25989 15.9258 3.46243 16.092C4.51121 16.6999 6.04291 16.9975 9 16.9999"></path></svg>'
                    . '</button></div>'
                    . '<div style="font-size:12px;color:#9A9AB0;margin-top:4px;">Действует до '
                    . $item->pairing_code_expires_at->format('d.m H:i') . '</div>',
            ];
        } elseif ($item->token_hash) {
            $pairingValue = ['label' => 'Привязка', 'value' => 'Устройство привязано'];
        } elseif ($item->pairing_code) {
            $pairingValue = ['label' => 'Привязка', 'value' => 'Код истёк - перевыпустите его'];
        } else {
            $pairingValue = ['label' => 'Привязка', 'value' => '-'];
        }

        $footer = [];

        if (!$item->token_hash) {
            $footer[] = [
                'html' => (string) ActionButton::make(
                    '',
                    fn () => $this->getAsyncMethodUrl(
                        method: 'regeneratePairingCode',
                        page: $this->getIndexPage(),
                        params: ['item_id' => $item->getKey()],
                    )
                )
                    ->icon('arrow-path')
                    ->async()
                    ->customAttributes(['class' => 'ds-fbtn', 'title' => 'Перевыпустить код привязки']),
            ];
        }

        $footer[] = ['spacer' => true];
        $footer[] = ['html' => $this->detailEditButtonHtml($item)];

        return [
            'title' => 'Карточка терминала',
            'subtitle' => 'Гостевой терминал',
            'hero' => [
                'title' => $item->name,
                'subtitle' => $item->is_active ? 'Активен' : 'Деактивирован',
                'icon' => $icPhone,
                'badges' => [
                    $item->is_active
                        ? ['text' => 'Активен']
                        : ['text' => 'Деактивирован', 'tone' => 'muted'],
                ],
            ],
            'sections' => [
                [
                    'icon' => $icGear,
                    'title' => 'Параметры',
                    'fields' => [
                        ['label' => 'Добавлен', 'value' => $item->created_at?->format('d.m.Y H:i')],
                        ['label' => 'Обновлён', 'value' => $item->updated_at?->format('d.m.Y H:i')],
                        ['label' => 'Последняя активность', 'value' => $item->last_seen_at?->format('d.m.Y H:i') ?: '-'],
                    ],
                ],
                [
                    'icon' => $icKey,
                    'title' => 'Привязка',
                    'fields' => [$pairingValue],
                ],
            ],
            'footer' => $footer,
        ];
    }

    public function asyncMethodAbilities(): array
    {
        return array_merge(parent::asyncMethodAbilities(), [
            'regeneratePairingCode' => Ability::UPDATE,
        ]);
    }

    #[AsyncMethod]
    public function regeneratePairingCode(CrudRequestContract $request): JsonResponse
    {
        $device = GuestTerminal::find($request->get('item_id'));

        if (!$device) {
            return JsonResponse::make()->toast('Терминал не найден', ToastType::ERROR);
        }

        if ($device->token_hash) {
            return JsonResponse::make()->toast('Устройство уже привязано - код привязки не нужен', ToastType::ERROR);
        }

        $device->assignPairingCode();
        $device->save();

        return JsonResponse::make()->toast(
            'Новый код привязки: ' . $this->formatCode($device->pairing_code)
            . ' (действует ' . GuestTerminal::PAIRING_CODE_TTL_HOURS . ' ч)',
            ToastType::SUCCESS
        );
    }
}
