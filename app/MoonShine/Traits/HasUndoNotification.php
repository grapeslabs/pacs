<?php

namespace App\MoonShine\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use MoonShine\Crud\JsonResponse;
use MoonShine\Support\AlpineJs;
use MoonShine\Support\Enums\JsEvent;
use MoonShine\Support\Enums\ToastType;
use MoonShine\Support\Attributes\AsyncMethod;

trait HasUndoNotification
{
    protected array $massDeletedIds = [];
    public function notifyDeletedWithUndo(mixed $item): void
    {
        if (! $item instanceof Model) {
            return;
        }

        $undoUrl = $this->getAsyncMethodUrl('restoreWithUndo', params: ['resourceItem' => $item->getKey()]);

        session()->flash('moonshine_custom_toast', [
            'message' => 'Запись успешно удалена',
            'undoUrl' => $undoUrl
        ]);
    }

    #[AsyncMethod]
    public function restoreWithUndo(Request $request): JsonResponse
    {
        $id = $request->input('resourceItem');

        if ($id) {
            $item = $this->getModel()->withTrashed()->find($id);

            if ($item) {
                $item->restore();
            }
        }

        return JsonResponse::make()
            ->toast('Запись успешно восстановлена', ToastType::SUCCESS)
            ->events([
                AlpineJs::event(JsEvent::TABLE_UPDATED, $this->getListComponentName())
            ]);
    }

    protected function afterMassDeleted(array $ids): void
    {
        if ($this->softDelete) {
            $this->massDeletedIds = array_values($ids);
        }
    }

    public function modifyMassDeleteResponse(JsonResponse $response): JsonResponse
    {
        if ($this->softDelete && ! empty($this->massDeletedIds)) {
            $response->merge([
                'message' => 'Записи успешно удалены',
                'undoUrl' => $this->getAsyncMethodUrl(
                    'restoreMassWithUndo',
                    params: ['ids' => $this->massDeletedIds],
                ),
            ]);
        }

        return $response;
    }

    #[AsyncMethod]
    public function restoreMassWithUndo(Request $request): JsonResponse
    {
        $ids = (array) $request->input('ids', []);

        if (! empty($ids)) {
            $this->getModel()
                ->withTrashed()
                ->whereIn($this->getModel()->getKeyName(), $ids)
                ->restore();
        }

        return JsonResponse::make()
            ->toast('Записи успешно восстановлены', ToastType::SUCCESS)
            ->events([
                AlpineJs::event(JsEvent::TABLE_UPDATED, $this->getListComponentName())
            ]);
    }
}
