<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Reaction;
use App\Models\Reagent;
use App\Support\ForkContext;
use App\Support\ReagentCatalog;
use App\Support\ReagentClassifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReagentController extends Controller
{
    public function index(Request $request): View
    {
        $purposes = ReagentClassifier::labels();
        $effectLabels = ReagentCatalog::effectLabels();
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'purpose' => ['nullable', 'string', Rule::in(array_keys($purposes))],
            'effect' => ['nullable', 'string', Rule::in(array_keys($effectLabels))],
            'source' => ['nullable', 'string', 'max:255'],
            'unique_only' => ['nullable', 'boolean'],
            'show_empty' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'in:priority,name,effects,category'],
            'direction' => ['nullable', 'in:asc,desc'],
        ]);

        $selectedSource = ForkContext::selected($request);
        $reactionQuery = Reaction::query()->where('status', 'published');
        $visibleIds = $selectedSource
            ? array_fill_keys((clone $reactionQuery)->visibleInFork($selectedSource)->pluck('id')->all(), true)
            : null;
        $reactionIndex = ReagentCatalog::reactionIndex(
            $reactionQuery->get(['id', 'status', 'result_reagent_id', 'ingredients', 'extra_data', 'fork_status']),
            $visibleIds, $selectedSource
        );
        $sort = $filters['sort'] ?? 'priority';
        $direction = $filters['direction'] ?? 'asc';
        $purpose = $filters['purpose'] ?? null;
        $effect = $filters['effect'] ?? null;
        $showEmpty = (bool) ($filters['show_empty'] ?? false);
        $uniqueOnly = (bool) ($filters['unique_only'] ?? false) && $selectedSource && $selectedSource !== 'vanilla';

        $search = (string) ($filters['q'] ?? '');
        $reagentsQuery = Reagent::where('status', 'published')->with('category')
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category_id', $category))
            ->visibleInFork($selectedSource);

        // Scan only candidates admitted by publication, source and category filters.
        // Bounded eager-loaded batches avoid one query per reagent. No writes or migrations.
        $ids = [];
        $ranks = [[], [], []];
        (clone $reagentsQuery)->chunkById(250, function ($batch) use (
            $reactionIndex, $selectedSource, $purpose, $effect, $showEmpty, $uniqueOnly, $sort, $search, &$ids, &$ranks
        ) {
            foreach ($batch as $reagent) {
                if ($selectedSource && ($reagent->fork_status[$selectedSource] ?? null) === 'blocked') {
                    continue;
                }
                if (! ReagentCatalog::matchesSearch($reagent, $search)) {
                    continue;
                }
                $effects = ReagentCatalog::effects($reagent);
                if (! $showEmpty && ! ReagentCatalog::useful($reagent, $reactionIndex, $effects)) {
                    continue;
                }
                if ($uniqueOnly && ! ReagentCatalog::ownOrModified($reagent, $reactionIndex, $selectedSource)) {
                    continue;
                }
                $purposes = ($purpose || $sort === 'priority') ? ReagentClassifier::classify($reagent) : [];
                if (($purpose && ! isset($purposes[$purpose])) || ($effect && ! isset($effects[$effect]))) {
                    continue;
                }
                $id = (int) $reagent->id;
                $ids[] = $id;
                if ($sort === 'priority') {
                    $rank = ReagentCatalog::priority($reagent, $purposes, $effects);
                    if ($rank < 3) {
                        $ranks[$rank][] = $id;
                    }
                }
            }
        });
        $reagentsQuery->whereIntegerInRaw('id', $ids);
        if ($sort === 'priority') {
            $cases = [];
            foreach ($ranks as $rank => $rankIds) {
                if ($rankIds !== []) {
                    // IDs originate from the database and were cast to integers above.
                    $cases[] = 'WHEN id IN ('.implode(',', $rankIds).') THEN '.$rank;
                }
            }
            if ($cases !== []) {
                $reagentsQuery->orderByRaw('CASE '.implode(' ', $cases).' ELSE 3 END');
            }
        }
        $reagents = $reagentsQuery
            ->when($selectedSource, fn ($query, $source) => $query->orderByRaw('CASE WHEN source_fork = ? THEN 0 WHEN source_fork = ? THEN 1 ELSE 2 END', [$source, 'vanilla']))
            ->orderBy(match ($sort) { 'category' => 'category_id', 'effects' => 'effects', default => 'name' }, $direction)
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
        $reactionCounts = Reaction::query()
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

        return view('reagents.index', compact('reagents', 'categories', 'sources', 'selectedSource', 'selectedSourceLabel', 'purposes', 'effectLabels', 'reactionIndex'));
    }

    public function show(Reagent $reagent): View
    {
        abort_unless($reagent->status === 'published' || Auth::user()?->isAdmin() || Auth::id() === $reagent->user_id, 404);

        $source = ForkContext::selected(request());
        if (ForkContext::context(request()) === 'botany' && $source) {
            abort_if(($reagent->fork_status[$source] ?? null) === 'blocked', 404);
        }
        $ordnancePanel = request()->boolean('ordnance_panel');
        if ($ordnancePanel && $reagent->status === 'published') {
            // Ordnance cards are tied to the SS14 dataset and may refer to a reagent
            // outside the independently selected chemistry fork. Keep the detail public-only.
            $source = $reagent->source_fork ?: $source;
        } else {
            abort_unless(Reagent::query()->where('status', 'published')->visibleInFork($source)->whereKey($reagent->id)->exists() || Auth::user()?->isAdmin() || Auth::id() === $reagent->user_id, 404);
        }
        $reagent->load(['category', 'user', 'comments.user', 'reactions' => fn ($query) => $query->where('status', 'published')->visibleInFork($source)]);
        if ($source) {
            $reagent->setRelation('reactions', $reagent->reactions->reject(fn ($reaction) => ($reaction->fork_status[$source] ?? null) === 'blocked')->values());
        }
        $ingredientNames = Reagent::where('status', 'published')->visibleInFork($source)
            ->whereIn('id', $reagent->reactions->flatMap(fn ($reaction) => array_keys($reaction->ingredients ?? []))->unique())
            ->pluck('name', 'id');
        $recipeIngredientNames = Reagent::query()->where('status', 'published')->visibleInFork($source)
            ->whereIn('upstream_id', array_keys($reagent->recipe_data['reactants'] ?? []))->pluck('name', 'upstream_id');
        $reactionIndex = ReagentCatalog::reactionIndex(
            $reagent->reactions()->where('status', 'published')->get(),
            array_fill_keys($reagent->reactions->pluck('id')->all(), true), $source
        );

        $selectedSource = $source;
        // Боковая панель каталога запрашивает только содержимое карточки, без layout.
        if (request()->boolean('panel')) {
            return view('reagents.partials.detail', compact('reagent', 'ingredientNames', 'recipeIngredientNames', 'selectedSource', 'reactionIndex'));
        }
        return view('reagents.show', compact('reagent', 'ingredientNames', 'recipeIngredientNames', 'selectedSource', 'reactionIndex'));
    }
}
