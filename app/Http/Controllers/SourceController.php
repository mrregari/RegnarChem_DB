<?php

namespace App\Http\Controllers;

use App\Support\ForkContext;
use App\Support\CatalogSources;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SourceController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'context' => ['nullable', Rule::in(['chemistry', 'equipment', 'botany'])],
            'source' => ['nullable', 'string', 'max:255'],
            'return_route' => ['nullable', 'string', 'max:100'],
        ]);
        $context = $data['context'] ?? ForkContext::context($request);
        $available = CatalogSources::directory($context)->pluck('key')->all();
        $request->validate(['source' => ['nullable', Rule::in(array_merge(['all'], $available))]]);
        $key = ForkContext::sessionKey($context);
        if (($data['source'] ?? 'all') === 'all') $request->session()->forget($key);
        else $request->session()->put($key, $data['source']);
        // Смена форка может сделать выбранную запись или номер страницы недоступными.
        // Переходим на разрешённый маршрут того же раздела вместо устаревшего адреса.
        $routes = match ($context) {
            'equipment' => ['equipment-items.index', 'loadouts.index', 'loadouts.create'],
            'botany' => ['tools.botany'],
            default => ['reagents.index', 'home', 'reactions.index', 'tools.trees', 'tools.mixture', 'tools.medbay'],
        };
        $target = $data['return_route'] ?? null;
        return redirect()->route(in_array($target, $routes, true) ? $target : $routes[0]);
    }
}
