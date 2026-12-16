<?php

declare(strict_types=1);

namespace App\MoonShine\Layouts;

use App\MoonShine\Components\CustomDeleteModal;
use App\MoonShine\Components\CustomSidebar;
use App\MoonShine\Components\HeaderBar;
use App\MoonShine\Components\FormSidebar;
use App\MoonShine\Components\UnsavedChangesModal;
use MoonShine\AssetManager\Css;
use MoonShine\AssetManager\Js;
use MoonShine\Crud\Components\Fragment;
use MoonShine\Laravel\Layouts\AppLayout;
use MoonShine\Contracts\ColorManager\ColorManagerContract;
use MoonShine\UI\Components\Layout\Body;
use MoonShine\UI\Components\Layout\Content;
use MoonShine\UI\Components\Layout\Div;
use MoonShine\UI\Components\Layout\Favicon;
use MoonShine\UI\Components\Layout\Flash;
use MoonShine\UI\Components\Layout\Html;
use MoonShine\UI\Components\Layout\Layout;
use MoonShine\UI\Components\Layout\Sidebar;
use MoonShine\UI\Components\Layout\Wrapper;
use MoonShine\UI\Components\Link;

final class MoonShineLayout extends AppLayout
{
    protected string $safeModalName = 'universal-safe-modal';

    public function boot(): void
    {
        parent::boot();
        $this->app->singleton(MoonShineLayoutContract::class, function () {
            $layout = parent::resolveLayout();
            $layout->forceLightTheme();
            return $layout;
        });
    }
    protected function assets(): array
    {
        return [
            ...parent::assets(),
            Css::make('/css/moonshine-custom.css?u=2026121501'),
            Js::make('/js/force-light.js'),
            Js::make('/js/alpine-collapse.js?u=2026121601'),
        ];
    }

    protected function isAlwaysDark(): bool
    {
        return false;
    }

    protected function getSidebarComponent(): Sidebar
    {
        return Sidebar::make([
            CustomSidebar::make(),
        ]);
    }

    protected function colors(ColorManagerContract $colorManager): void
    {
        parent::colors($colorManager);
        $colorManager->primary('#7E92F8');
        $colorManager->secondary('#7E92F8');
        $colorManager->errorBg('#B3372E');
    }

    protected function withTitle(): bool
    {
        return false;
    }

    protected function getFooterCopyright(): string
    {
        return '';
    }

    protected function getFooterMenu(): array
    {
        return [];
    }

    protected function getFaviconComponent(): Favicon
    {
        return parent::getFaviconComponent()->customAssets([
            'apple-touch' => asset('images/logo_small.svg'),
            '32' => asset('images/logo_small.svg'),
            '16' => asset('images/logo_small.svg'),
            'safari-pinned-tab' => asset('images/logo_small.svg'),
            'web-manifest' => asset('images/logo_small.svg'),
        ]);
    }

    public function build(): Layout
    {
        return Layout::make([
            Html::make([
                $this->getHeadComponent(),
                Body::make([
                    CustomDeleteModal::make(),
                    Div::make()->customView('components.error-notification'),
                    Div::make()->customView('components.export-driver'),
                    Div::make()->customView('components.detail-sidebar'),
                    Div::make()->customView('components.detail-modal'),
                    FormSidebar::make(title: fn () => 'Редактирование', subtitle: '', async: true)->name($this->safeModalName),
                    UnsavedChangesModal::make(),
                    HeaderBar::make(
                        $this->getHomeUrl(),
                        $this->getPage()->getBreadcrumbs(),
                    ),
                    Wrapper::make([
                        $this->getSidebarComponent(),
                        Div::make([
                            Fragment::make([
                                Flash::make(),
                                Content::make($this->getContentComponents()),
                                $this->getFooterComponent(),
                            ])->class('layout-page')->name(self::CONTENT_FRAGMENT_NAME),
                        ])->class('flex grow overflow-auto')->customAttributes(['id' => self::CONTENT_ID]),
                    ]),
                ])->customAttributes(['class' => 'pacs-shell']),
            ])
                ->customAttributes([
                    'lang' => $this->getHeadLang(),
                ])
                ->withAlpineJs()
                ->withThemes($this->isAlwaysDark()),
        ]);
    }
}
