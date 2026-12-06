<?php

namespace App\Http\Controllers;

use App\Support\ForkContext;
use App\Support\ReagentClassifier;
use App\Models\Category;
use App\Models\Reagent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReagentController extends Controller
{
    public function index(Request $request): View
    {
        $purposes = ReagentClassifier::labels();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'purpose' => ['nullable', 'string', Rule::in(array_keys($purposes))],
            'source' => ['nullable', 'string', 'max:255'],
            'unique_only' => ['nullable', 'boolean'],
            'show_empty' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'in:name,effects,category'],
            'direction' => ['nullable', 'in:asc,desc'],
        ]);

        $selectedSource = ForkContext::selected($request);
        $reagentsQuery = Reagent::where('status', 'published')->with('category')
            ->when($filters['q'] ?? null, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('description', 'like', '%'.$search.'%')
                        ->orWhere('effects', 'like', '%'.$search.'%');
                });
            })
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category_id', $category))
            ->visibleInFork($selectedSource)
            ->when(! ($filters['show_empty'] ?? false), fn ($query) => $query->useful())
            ->when(($filters['unique_only'] ?? false) && $selectedSource && $selectedSource !== 'vanilla', function ($query) use ($selectedSource) {
                // Показываем только записи, принадлежащие выбранному форку,
                // а не унаследованные vanilla/родительские реагенты.
                $query->where('source_fork', $selectedSource);
            });
        if ($purpose = $filters['purpose'] ?? null) {
            // Apply classification only to records already allowed by the other filters.
            // Eager-load categories in batches and do not rewrite imported data.
            $ids = [];
            (clone $reagentsQuery)->chunkById(250, function ($batch) use ($purpose, &$ids) {
                foreach ($batch as $reagent) {
                    if (array_key_exists($purpose, ReagentClassifier::classify($reagent))) {
                        $ids[] = (int) $reagent->id;
                    }
                }
            });
            $reagentsQuery->whereIntegerInRaw('id', $ids);
        }

        $sort = $filters['sort'] ?? 'name';
        $direction = $filters['direction'] ?? 'asc';
        $reagents = $reagentsQuery
            ->when($selectedSource, fn ($query, $source) => $query->orderByRaw('CASE WHEN source_fork = ? THEN 0 WHEN source_fork = ? THEN 1 ELSE 2 END', [$source, 'vanilla']))
            ->orderBy($sort === 'category' ? 'category_id' : $sort, $direction)
            ->orderBy('id')->paginate(12)->withQueryString();

        $categories = Category::where('type', 'reagent')->orderBy('name')->get();

        // Build a source directory from the imported catalog. The database can contain
        // either a registry key (e.g. "vanilla") or the display name from data.json.
        $registry = config('game_sources', []);
        $sourceLabels = [];
        $sourceColors = [];
        foreach ($registry as $key => $definition) {
            $label = is_array($definition) && is_string($definition['name'] ?? null)
                ? $definition['name']
                : ucfirst((string) $key);
            $sourceLabels[(string) $key] = $label;
            $sourceLabels[$label] = $label;
            $sourceColors[(string) $key] = is_string($definition['color'] ?? null) ? $definition['color'] : '#7bd6df';
            $sourceColors[$label] = $sourceColors[(string) $key];
        }

        $reagentCounts = Reagent::query()
            ->where('status', 'published')->whereNotNull('source_fork')
            ->selectRaw('source_fork, COUNT(*) as total')
            ->groupBy('source_fork')->pluck('total', 'source_fork');
        $reactionCounts = \App\Models\Reaction::query()
            ->where('status', 'published')->whereNotNull('source_fork')
            ->selectRaw('source_fork, COUNT(*) as total')
            ->groupBy('source_fork')->pluck('total', 'source_fork');

        $sourceKeys = $reagentCounts->keys()->merge($reactionCounts->keys())->unique()->sort()->values();
        // Счётчики показывают количество записей, принадлежащих каждому форку.
        // Используем уже сгруппированные результаты вместо двух COUNT на каждый источник.
        $sources = $sourceKeys->map(function ($source) use ($sourceLabels, $sourceColors, $reagentCounts, $reactionCounts) {
            $label = $sourceLabels[$source] ?? $source;
            return [
                'key' => $source,
                'label' => $label,
                'reagents' => (int) ($reagentCounts[$source] ?? 0),
                'reactions' => (int) ($reactionCounts[$source] ?? 0),
                'color' => $sourceColors[$source] ?? '#7bd6df',
            ];
        })->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $selectedSourceLabel = $selectedSource ? ($sourceLabels[$selectedSource] ?? $selectedSource) : null;

        return view('reagents.index', compact('reagents', 'categories', 'sources', 'selectedSource', 'selectedSourceLabel', 'purposes'));
    }

    public function show(Reagent $reagent): View
    {
        abort_unless($reagent->status === 'published' || Auth::user()?->isAdmin() || Auth::id() === $reagent->user_id, 404);

        $source = ForkContext::selected(request());
        $ordnancePanel = request()->boolean('ordnance_panel');
        if ($ordnancePanel && $reagent->status === 'published') {
            // Ordnance cards are tied to the SS14 dataset and may refer to a reagent
            // outside the independently selected chemistry fork. Keep the detail public-only.
            $source = $reagent->source_fork ?: $source;
        } else {
            abort_unless(Reagent::query()->where('status', 'published')->visibleInFork($source)->whereKey($reagent->id)->exists() || Auth::user()?->isAdmin() || Auth::id() === $reagent->user_id, 404);
        }
        $reagent->load(['category', 'user', 'comments.user', 'reactions' => fn ($query) => $query->where('status', 'published')->visibleInFork($source)->with('resultReagent')]);
        $ingredientNames = Reagent::whereIn('id', $reagent->reactions->flatMap(fn ($reaction) => array_keys($reaction->ingredients ?? []))->unique())
            ->pluck('name', 'id');
        $recipeIngredientNames = Reagent::query()->whereIn('upstream_id', array_keys($reagent->recipe_data['reactants'] ?? []))->pluck('name', 'upstream_id');

        $selectedSource = $source;
        // Боковая панель каталога запрашивает только содержимое карточки, без layout.
        if (request()->boolean('panel')) {
            return view('reagents.partials.detail', compact('reagent', 'ingredientNames', 'recipeIngredientNames', 'selectedSource'));
        }
        return view('reagents.show', compact('reagent', 'ingredientNames', 'recipeIngredientNames', 'selectedSource'));
    }
}
