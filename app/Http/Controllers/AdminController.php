<?php

namespace App\Http\Controllers;

use App\Models\EquipmentLoadout;
use App\Models\OrdnanceRecipe;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(): View
    {
        $pendingLoadouts = EquipmentLoadout::where('status', 'draft')->with('user')->get();
        // В модерации показываем все опубликованные составы; приватные записи здесь не раскрываются.
        $ordnanceRecipes = OrdnanceRecipe::query()->where('visibility', 'public')
            ->with('user:id,name')->withCount('ratings')->withAvg('ratings', 'rating')
            ->latest()->get();
        $users = User::orderBy('name')->get();
        $ordnanceData = json_decode(file_get_contents(resource_path('data/ordnance/stories_cm.json')), true, 512, JSON_THROW_ON_ERROR);
        $ordnanceNames = json_decode(file_get_contents(resource_path('data/ordnance/names_ru.json')), true, 512, JSON_THROW_ON_ERROR)['reagents'] ?? [];
        $ordnancePopularity = DB::table('ordnance_reagent_popularity')->get()->keyBy('upstream_id');
        $ordnanceReagents = collect($ordnanceData['reagents'])->keys()->map(function ($id) use ($ordnanceNames, $ordnancePopularity) {
            $stats = $ordnancePopularity->get($id);
            return (object) [
                'id' => $id,
                'name' => $ordnanceNames[$id] ?? $id,
                'clicks' => (int) ($stats->clicks ?? 0),
                'selections' => (int) ($stats->selections ?? 0),
                'admin_priority' => (int) ($stats->admin_priority ?? 0),
            ];
        })->sort(function ($a, $b) {
            return [$b->admin_priority, $b->selections, $b->clicks, $a->name] <=> [$a->admin_priority, $a->selections, $a->clicks, $b->name];
        })->values();

        return view('admin.index', compact('pendingLoadouts', 'ordnanceRecipes', 'users', 'ordnanceReagents', 'ordnanceNames'));
    }

    public function approveLoadout(EquipmentLoadout $loadout): RedirectResponse
    {
        abort_unless(EquipmentLoadout::whereKey($loadout->id)->where('status', 'draft')->update(['status' => 'published']) === 1, 409, 'Запись уже обработана.');

        return back()->with('success', 'Билд опубликован.');
    }

    public function rejectLoadout(EquipmentLoadout $loadout): RedirectResponse
    {
        abort_unless(EquipmentLoadout::whereKey($loadout->id)->where('status', 'draft')->update(['status' => 'rejected']) === 1, 409, 'Запись уже обработана.');

        return back()->with('success', 'Билд отклонён.');
    }

    public function setOrdnancePriority(Request $request, string $upstreamId): RedirectResponse
    {
        $data = $request->validate(['admin_priority' => ['required', 'integer', 'between:-1000,1000']]);
        $catalog = json_decode(file_get_contents(resource_path('data/ordnance/stories_cm.json')), true, 512, JSON_THROW_ON_ERROR);
        abort_unless(array_key_exists($upstreamId, $catalog['reagents']), 404);

        DB::table('ordnance_reagent_popularity')->insertOrIgnore([
            'upstream_id' => $upstreamId,
            'clicks' => 0,
            'selections' => 0,
            'admin_priority' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('ordnance_reagent_popularity')->where('upstream_id', $upstreamId)->update([
            'admin_priority' => $data['admin_priority'],
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Приоритет реагента обновлён.');
    }

    public function changeRole(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', 'in:user,admin']]);
        abort_if($user->id === $request->user()->id && $data['role'] !== 'admin', 403);
        $user->update($data);

        return back()->with('success', 'Роль пользователя изменена.');
    }
}
