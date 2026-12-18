<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\EquipmentLoadout;
use App\Support\EquipmentCatalog;
use App\Support\ForkContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Личный кабинет: свои наборы снаряжения (билды), их редактирование и удаление.
 * Администратор может изменять и удалять любые наборы.
 * Реагенты и рецепты пользователи не добавляют: они загружаются из данных игры.
 */
class MyItemsController extends Controller
{
    public function index(): View
    {
        return view('my.index', [
            'loadouts' => EquipmentLoadout::where('user_id', Auth::id())->orderByDesc('id')->get(),
        ]);
    }

    /** Право управлять набором: владелец или администратор. */
    private function authorizeManage(EquipmentLoadout $loadout): void
    {
        abort_unless(Auth::user()->isAdmin() || Auth::id() === $loadout->user_id, 403);
    }

    public function editLoadout(EquipmentLoadout $loadout): View
    {
        $this->authorizeManage($loadout);

        $loadout->load('items.equipmentItem');
        return view('my.loadout-form', [
            'loadout' => $loadout,
            'editorRows' => $this->editorRows($loadout),
            'equipmentSource' => ForkContext::selected(request(), 'equipment'),
            'categories' => Category::where('type', 'equipment')->orderBy('name')->get(),
        ]);
    }

    /** Восстанавливаем введённые позиции после ошибки, но не доверяем присланным названиям. */
    private function editorRows(EquipmentLoadout $loadout): array
    {
        $current = $loadout->items->keyBy('id');
        $rows = $current->map(fn ($item) => [
            'id' => $item->id, 'equipment_item_id' => $item->equipment_item_id,
            'name' => $item->item_name, 'slot' => $item->slot,
            'quantity' => $item->quantity, 'notes' => $item->notes,
        ])->values()->all();
        $old = session()->getOldInput('items');
        if (!is_array($old)) return $rows;
        $old = array_values(array_filter(array_slice($old, 0, 20), 'is_array'));
        $ids = collect($old)->pluck('equipment_item_id')->filter(fn ($v) => is_scalar($v) && ctype_digit((string) $v))->unique();
        $catalog = EquipmentCatalog::query(ForkContext::selected(request(), 'equipment'))->whereIn('id', $ids)->get()->keyBy('id');
        $result = [];
        foreach ($old as $row) {
            $rowId = is_scalar($row['id'] ?? null) ? (int) $row['id'] : null;
            $equipmentId = is_scalar($row['equipment_item_id'] ?? null) && (int) $row['equipment_item_id'] > 0 ? (int) $row['equipment_item_id'] : null;
            $saved = $current->get($rowId);
            $item = $catalog->get($equipmentId);
            if ($saved && ($saved->equipment_item_id === null ? $equipmentId === null : (int) $saved->equipment_item_id === $equipmentId)) {
                $name = $saved->item_name;
            } elseif ($item) {
                $name = $item->name.' ['.$item->prototype_id.']';
            } else {
                continue;
            }
            $result[] = [
                'id' => $saved?->id, 'equipment_item_id' => $equipmentId, 'name' => $name,
                'slot' => is_string($row['slot'] ?? null) ? mb_substr($row['slot'], 0, 100) : 'utility',
                'quantity' => is_numeric($row['quantity'] ?? null) ? max(1, min(100, (int) $row['quantity'])) : 1,
                'notes' => is_string($row['notes'] ?? null) ? mb_substr($row['notes'], 0, 1000) : '',
            ];
        }
        return $result;
    }

    /** Владелец, изменивший опубликованный набор, отправляет его на повторную модерацию; администратор статус не меняет. */
    public function updateLoadout(Request $request, EquipmentLoadout $loadout): RedirectResponse
    {
        $this->authorizeManage($loadout);
        $editItems = $request->boolean('items_present') || $request->has('items');
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'role' => ['required', 'string', 'max:100'],
            'category_id' => ['required', Rule::exists('categories', 'id')->where('type', 'equipment')],
            'items_present' => ['nullable', 'boolean'],
        ];
        if ($editItems) {
            $rules += [
                'items' => ['required', 'array', 'min:1', 'max:20'],
                'items.*' => ['required', 'array'],
                'items.*.id' => ['nullable', 'integer', 'min:1', 'distinct'],
                'items.*.equipment_item_id' => ['nullable', 'integer', 'min:1'],
                'items.*.slot' => ['required', 'string', 'max:100'],
                'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
                'items.*.notes' => ['nullable', 'string', 'max:1000'],
            ];
        }
        $data = $request->validate($rules);
        $source = ForkContext::selected($request, 'equipment');
        $before = DB::transaction(function () use ($loadout, $data, $editItems, $source): string {
            $locked = EquipmentLoadout::query()->lockForUpdate()->findOrFail($loadout->id);
            $this->authorizeManage($locked);
            $previous = $locked->status;
            if ($editItems) {
                $this->updateComposition($locked, $data['items'], $source);
            }
            $locked->update(Arr::only($data, ['name', 'description', 'role', 'category_id']) + [
                'status' => Auth::user()->isAdmin() ? $previous : 'draft',
            ]);
            return $previous;
        });
        $loadout->refresh();

        $message = ($before === 'published' && $loadout->status === 'draft')
            ? 'Изменения сохранены. Набор снят с публикации и отправлен на повторную модерацию.'
            : 'Изменения сохранены.';

        return redirect()->route('my.index')->with('success', $message);
    }

    /** Обновляем только позиции данного набора. Имена новых предметов берём из каталога. */
    private function updateComposition(EquipmentLoadout $loadout, array $items, ?string $source): void
    {
        $existing = $loadout->items()->lockForUpdate()->get()->keyBy('id');
        $newIds = collect($items)->pluck('equipment_item_id')->filter()->unique()->values();
        $available = EquipmentCatalog::query($source)->whereIn('id', $newIds)->get()->keyBy('id');
        $kept = [];
        foreach ($items as $index => $item) {
            $rowId = $item['id'] ?? null;
            $row = $rowId === null ? null : $existing->get((int) $rowId);
            if ($rowId !== null && $row === null) {
                throw ValidationException::withMessages(['items' => 'Позиция не принадлежит редактируемому набору.']);
            }
            $equipmentId = isset($item['equipment_item_id']) ? (int) $item['equipment_item_id'] : null;
            $same = $row !== null && ($row->equipment_item_id === null ? $equipmentId === null : (int) $row->equipment_item_id === $equipmentId);
            // Существующие позиции сохраняются после смены форка; новые проходят проверку видимости.
            if ($same) {
                $name = $row->item_name;
            } else {
                $catalog = $equipmentId === null ? null : $available->get($equipmentId);
                if (!$catalog) {
                    throw ValidationException::withMessages(['items' => 'Новый предмет не найден в выбранном источнике.']);
                }
                $name = mb_substr($catalog->name.' ['.$catalog->prototype_id.']', 0, 255);
            }
            $fields = [
                'equipment_item_id' => $equipmentId,
                'item_name' => $name,
                'slot' => $item['slot'],
                'quantity' => $item['quantity'],
                'notes' => $item['notes'] ?? null,
            ];
            if ($row) {
                $row->update($fields);
            } else {
                $row = $loadout->items()->create($fields);
            }
            $kept[] = $row->id;
        }
        // Удаляем только позиции текущего набора, исключённые владельцем из формы.
        $loadout->items()->whereNotIn('id', $kept)->delete();
    }

    public function destroyLoadout(EquipmentLoadout $loadout): RedirectResponse
    {
        $this->authorizeManage($loadout);
        $loadout->delete();

        return redirect()->route('my.index')->with('success', 'Набор снаряжения удалён.');
    }
}
