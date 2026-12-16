<?php

declare(strict_types=1);

namespace App\MoonShine\Pages;

use MoonShine\Contracts\Core\TypeCasts\DataWrapperContract;
use MoonShine\Contracts\UI\ComponentContract;
use MoonShine\Contracts\UI\FormBuilderContract;
use MoonShine\Laravel\Pages\Crud\FormPage;

class CustomFormPage extends FormPage
{
    protected function rules(DataWrapperContract $item): array
    {
        $resource = $this->getResource();

        if (! method_exists($resource, 'rules')) {
            return [];
        }

        return (array) $resource->rules($item->getOriginal());
    }

    protected function modifyFormComponent(FormBuilderContract $component): FormBuilderContract
    {
        $resource = $this->getResource();

        if (! method_exists($resource, 'modifyFormComponent')) {
            return $component;
        }

        $modified = $resource->modifyFormComponent($component);

        return $modified instanceof FormBuilderContract ? $modified : $component;
    }
}
