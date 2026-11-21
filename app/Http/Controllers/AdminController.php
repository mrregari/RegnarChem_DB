<?php

namespace App\Http\Controllers;

use App\Models\EquipmentLoadout;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(): View
    {
        $pendingLoadouts = EquipmentLoadout::where('status', 'draft')->with('user')->get();
        $users = User::orderBy('name')->get();

        return view('admin.index', compact('pendingLoadouts', 'users'));
    }

    public function approveLoadout(EquipmentLoadout $loadout): RedirectResponse
    {
        $loadout->update(['status' => 'published']);

        return back()->with('success', 'Билд опубликован.');
    }

    public function rejectLoadout(EquipmentLoadout $loadout): RedirectResponse
    {
        $loadout->update(['status' => 'rejected']);

        return back()->with('success', 'Билд отклонён.');
    }

    public function changeRole(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', 'in:user,admin']]);
        abort_if($user->id === $request->user()->id && $data['role'] !== 'admin', 403);
        $user->update($data);

        return back()->with('success', 'Роль пользователя изменена.');
    }
}
