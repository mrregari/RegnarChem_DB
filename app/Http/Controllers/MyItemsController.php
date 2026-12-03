<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\EquipmentLoadout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        return view('my.loadout-form', [
            'loadout' => $loadout,
            'categories' => Category::where('type', 'equipment')->orderBy('name')->get(),
        ]);
    }

    /** Владелец, изменивший опубликованный набор, отправляет его на повторную модерацию; администратор статус не меняет. */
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
        $loadout->update([...$data, 'status' => Auth::user()->isAdmin() ? $before : 'draft']);

        $message = ($before === 'published' && $loadout->status === 'draft')
            ? 'Изменения сохранены. Набор снят с публикации и отправлен на повторную модерацию.'
            : 'Изменения сохранены.';

        return redirect()->route('my.index')->with('success', $message);
    }

    public function destroyLoadout(EquipmentLoadout $loadout): RedirectResponse
    {
        $this->authorizeManage($loadout);
        $loadout->delete();

        return redirect()->route('my.index')->with('success', 'Набор снаряжения удалён.');
    }
}
