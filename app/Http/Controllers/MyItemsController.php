<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\EquipmentLoadout;
use App\Models\Reaction;
use App\Models\Reagent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Личный кабинет: список своих записей, их редактирование и удаление.
 * Администратор может изменять и удалять любые пользовательские записи.
 * Данные, загруженные из игры (upstream_id заполнен), не редактируются: их перезапишет импорт.
 */
class MyItemsController extends Controller
{
    public function index(): View
    {
        $user = Auth::user();
        $own = fn ($query) => $query->where('user_id', $user->id)->whereNull('upstream_id');

        return view('my.index', [
            'reagents' => $own(Reagent::query())->orderByDesc('id')->get(),
            'reactions' => $own(Reaction::query())->with('resultReagent')->orderByDesc('id')->get(),
            'loadouts' => EquipmentLoadout::where('user_id', $user->id)->orderByDesc('id')->get(),
        ]);
    }

    /** Проверка права управлять записью: владелец или администратор, и только пользовательские данные. */
    private function authorizeManage(object $model): void
    {
        abort_if(! empty($model->upstream_id), 403, 'Игровые данные нельзя изменять вручную.');
        abort_unless(Auth::user()->isAdmin() || Auth::id() === $model->user_id, 403);
    }

    /** Владелец, изменивший опубликованную запись, отправляет её на повторную модерацию; администратор статус не меняет. */
    private function statusAfterEdit(string $current): string
    {
        return Auth::user()->isAdmin() ? $current : 'draft';
    }

    private function savedMessage(string $before, string $after): string
    {
        return ($before === 'published' && $after === 'draft')
            ? 'Изменения сохранены. Запись снята с публикации и отправлена на повторную модерацию.'
            : 'Изменения сохранены.';
    }

    // ───────── реагенты ─────────

    public function editReagent(Reagent $reagent): View
    {
        $this->authorizeManage($reagent);

        return view('my.reagent-form', [
            'reagent' => $reagent,
            'categories' => Category::where('type', 'reagent')->orderBy('name')->get(),
        ]);
    }

    public function updateReagent(Request $request, Reagent $reagent): RedirectResponse
    {
        $this->authorizeManage($reagent);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'effects' => ['nullable', 'string', 'max:5000'],
            'category_id' => ['required', Rule::exists('categories', 'id')->where('type', 'reagent')],
        ]);
        $before = $reagent->status;
        $reagent->update([...$data, 'status' => $this->statusAfterEdit($before)]);

        return redirect()->route('my.index')->with('success', $this->savedMessage($before, $reagent->status));
    }

    public function destroyReagent(Reagent $reagent): RedirectResponse
    {
        $this->authorizeManage($reagent);
        $reagent->delete();

        return redirect()->route('my.index')->with('success', 'Реагент удалён.');
    }

    // ───────── реакции ─────────

    public function editReaction(Reaction $reaction): View
    {
        $this->authorizeManage($reaction);

        return view('my.reaction-form', [
            'reaction' => $reaction,
            'reagents' => Reagent::where('status', 'published')->orderBy('name')->get(),
        ]);
    }

    public function updateReaction(Request $request, Reaction $reaction): RedirectResponse
    {
        $this->authorizeManage($reaction);
        if (is_array($request->input('ingredients'))) {
            $request->merge(['ingredients' => array_filter($request->input('ingredients'), fn ($value) => $value !== null && $value !== '')]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'result_reagent_id' => ['required', Rule::exists('reagents', 'id')->where('status', 'published')],
            'ingredients' => ['required', 'array', 'min:1', 'max:20'],
            'ingredients.*' => ['required', 'numeric', 'gt:0', 'max:10000'],
        ]);
        $ids = array_keys($data['ingredients']);
        $valid = collect($ids)->every(fn ($id) => ctype_digit((string) $id) && (int) $id >= 1)
            && count($ids) === Reagent::where('status', 'published')->whereIn('id', $ids)->count();
        if (! $valid) {
            return back()->withErrors(['ingredients' => 'Выберите только опубликованные ингредиенты.'])->withInput();
        }
        $before = $reaction->status;
        $reaction->update([...$data, 'status' => $this->statusAfterEdit($before)]);

        return redirect()->route('my.index')->with('success', $this->savedMessage($before, $reaction->status));
    }

    public function destroyReaction(Reaction $reaction): RedirectResponse
    {
        $this->authorizeManage($reaction);
        $reaction->delete();

        return redirect()->route('my.index')->with('success', 'Рецепт удалён.');
    }

    // ───────── наборы снаряжения (название, описание, роль, категория; состав задаётся при создании) ─────────

    public function editLoadout(EquipmentLoadout $loadout): View
    {
        $this->authorizeManage($loadout);

        return view('my.loadout-form', [
            'loadout' => $loadout,
            'categories' => Category::where('type', 'equipment')->orderBy('name')->get(),
        ]);
    }

    public function updateLoadout(Request $request, EquipmentLoadout $loadout): RedirectResponse
    {
        $this->authorizeManage($loadout);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'role' => ['required', 'string', 'max:100'],
            'category_id' => ['required', Rule::exists('categories', 'id')->where('type', 'equipment')],
        ]);
        $before = $loadout->status;
        $loadout->update([...$data, 'status' => $this->statusAfterEdit($before)]);

        return redirect()->route('my.index')->with('success', $this->savedMessage($before, $loadout->status));
    }

    public function destroyLoadout(EquipmentLoadout $loadout): RedirectResponse
    {
        $this->authorizeManage($loadout);
        $loadout->delete();

        return redirect()->route('my.index')->with('success', 'Набор снаряжения удалён.');
    }
}
