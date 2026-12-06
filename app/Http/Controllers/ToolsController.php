<?php

namespace App\Http\Controllers;

use App\Support\ForkContext;
use App\Support\CatalogSources;
use App\Support\EquipmentCatalog;
use App\Support\GameReactionGraph;

use App\Models\Reaction;
use App\Models\Reagent;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ToolsController extends Controller
{
    private function baseReagents(Request $request)
    {
        return Reagent::query()->where('status', 'published')->visibleInFork(ForkContext::selected($request));
    }

    public function botany(Request $request): View
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $q = trim((string) ($data['q'] ?? ''));
        $source = ForkContext::selected($request, 'botany');
        $query = CatalogSources::botany(Reagent::query()->where('status', 'published')->visibleInFork($source)->with('category'));
        if ($source) {
            // Общие правила видимости ранее пропускали заблокированные родительские записи.
            $query->where(fn ($w) => $w->whereNull('fork_status->'.$source)->orWhere('fork_status->'.$source, '!=', 'blocked'));
        }
        if ($q !== '') {
            $pattern = EquipmentCatalog::pattern($q);
            $query->where(function ($w) use ($pattern) {
                $w->whereRaw("LOWER(name) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(effects) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(description) LIKE LOWER(?) ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(".\App\Support\Db::text('extra_data').") LIKE LOWER(?) ESCAPE '!'", [$pattern]);
            });
        }
        $reagents = $query->orderBy('name')->orderBy('id')->paginate(24)->withQueryString();
        return view('tools.botany', compact('reagents', 'q'));
    }

    public function medbay(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $reagents = $this->baseReagents($request)->with('category')
            ->where(function ($query) {
                $query->whereHas('category', fn ($c) => $c->where('name', 'like', '%medicine%'))
                    ->orWhere('effects', 'like', '%heal%')->orWhere('effects', 'like', '%brute%')
                    ->orWhere('effects', 'like', '%burn%')->orWhere('effects', 'like', '%poison%');
            })
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('effects', 'like', "%{$q}%")))
            ->orderBy('name')->paginate(24)->withQueryString();
        return view('tools.medbay', compact('reagents', 'q'));
    }

    public function trees(Request $request): View
    {
        $data = $request->validate([
            'reagent' => ['nullable', 'integer', 'min:1'],
            'recipe' => ['nullable', 'integer', 'min:1'],
        ]);
        $source = ForkContext::selected($request, 'chemistry');
        $graph = GameReactionGraph::load($source);
        $reagents = collect($graph->reagents())->values();
        $selected = isset($data['reagent']) ? $graph->reagent((int) $data['reagent']) : null;
        abort_if(isset($data['reagent']) && ! $selected, 404);
        $recipeId = isset($data['recipe']) ? (int) $data['recipe'] : null;
        $requestedRecipe = $selected && $recipeId ? $graph->recipe($recipeId, (int) $selected->id) : null;
        // В общем каталоге строим дерево по одному конкретному игровому источнику.
        $treeSource = $source ?: ($requestedRecipe['source'] ?? $selected?->source_fork);
        $treeGraph = $treeSource && $treeSource !== $source ? GameReactionGraph::load($treeSource) : $graph;
        $alternatives = $selected ? $treeGraph->recipesFor((int) $selected->id) : [];
        $chosen = $selected && $recipeId ? $treeGraph->recipe($recipeId, (int) $selected->id) : null;
        $recipeUnavailable = $recipeId !== null && $chosen === null;
        $chosen ??= $alternatives[0] ?? null;
        $result = $selected ? $treeGraph->tree((int) $selected->id, $chosen['id'] ?? null) : ['rows' => [], 'truncated' => false];
        $tree = $result['rows'];
        $truncated = $result['truncated'];
        return view('tools.trees', compact('reagents', 'selected', 'tree', 'truncated', 'alternatives', 'chosen', 'treeSource', 'recipeUnavailable'));
    }

    public function maps(): View
    {
        return view('tools.maps');
    }

    /**
     * Данные калькулятора Ordnance (корпуса, реагенты, формулы, цели) + русские названия реагентов из базы.
     * Исходный JSON не изменяется; названия добавляются отдельным ключом names.
     */
    public function ordnanceData(): \Illuminate\Http\JsonResponse
    {
        $data = \Illuminate\Support\Facades\Cache::remember('ordnance_stories_cm_v1', 3600, function () {
            $json = file_get_contents(resource_path('data/ordnance/stories_cm.json'));
            return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        });
        $ingredientCosts = $this->ordnanceIngredientCosts(array_keys($data['reagents']));
        $popularity = \Illuminate\Support\Facades\DB::table('ordnance_reagent_popularity')
            ->whereIn('upstream_id', array_keys($data['reagents']))
            ->get(['upstream_id', 'clicks', 'selections', 'admin_priority'])
            ->mapWithKeys(fn ($row) => [$row->upstream_id => [
                'clicks' => (int) $row->clicks,
                'selections' => (int) $row->selections,
                'adminPriority' => (int) $row->admin_priority,
            ]])->all();
        $dbReagents = Reagent::query()->whereIn('upstream_id', array_keys($data['reagents']))
            ->orderByRaw("CASE WHEN source_fork LIKE '%stories%' OR source_fork LIKE '%marine%' THEN 1 ELSE 0 END")
            ->orderBy('id')->get(['id', 'name', 'upstream_id', 'color', 'source_fork']);
        $names = $dbReagents->pluck('name', 'upstream_id')->all();
        $reagentMeta = $dbReagents->mapWithKeys(fn ($reagent) => [$reagent->upstream_id => [
            'id' => $reagent->id,
            'name' => $reagent->name,
            'color' => is_string($reagent->color) && preg_match('/^#[0-9a-fA-F]{6}$/', $reagent->color)
                ? $reagent->color
                : (($data['reagents'][$reagent->upstream_id]['color'] ?? null) ?: null),
            'source_fork' => $reagent->source_fork,
        ]])->all();
        // Словарь русских названий (resources/data/ordnance/names_ru.json) важнее названий из базы.
        $dict = \Illuminate\Support\Facades\Cache::remember('ordnance_names_ru_v1', 3600, function () {
            return json_decode(file_get_contents(resource_path('data/ordnance/names_ru.json')), true, 512, JSON_THROW_ON_ERROR);
        });

        $craft = \Illuminate\Support\Facades\Cache::remember('ordnance_craft_v1', 3600, function () {
            return json_decode(file_get_contents(resource_path('data/ordnance/recipes_stories_cm.json')), true, 512, JSON_THROW_ON_ERROR);
        });

        return response()->json($data + [
            'craft' => $craft,
            'names' => array_merge($names, $dict['reagents'] ?? []),
            'reagentMeta' => $reagentMeta,
            'targetNames' => $dict['targets'] ?? [],
            'structureNames' => $dict['structures'] ?? [],
            'phoronPerUnit' => $ingredientCosts['phoronPerUnit'],
            'ingredientsPerUnit' => $ingredientCosts['ingredientsPerUnit'],
            'ingredientNames' => $ingredientCosts['ingredientNames'],
            'popularity' => $popularity,
        ]);
    }

    public function trackOrdnanceReagent(Request $request): \Illuminate\Http\Response
    {
        $validated = $request->validate([
            'upstream_id' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9_]+$/'],
            'action' => ['required', 'in:click,selection'],
        ]);
        $data = json_decode(file_get_contents(resource_path('data/ordnance/stories_cm.json')), true, 512, JSON_THROW_ON_ERROR);
        abort_unless(array_key_exists($validated['upstream_id'], $data['reagents']), 404);

        $table = \Illuminate\Support\Facades\DB::table('ordnance_reagent_popularity');
        $table->insertOrIgnore([
            'upstream_id' => $validated['upstream_id'],
            'clicks' => 0,
            'selections' => 0,
            'admin_priority' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $column = $validated['action'] === 'selection' ? 'selections' : 'clicks';
        $table->where('upstream_id', $validated['upstream_id'])->increment($column);

        return response()->noContent();
    }

    /**
     * Раскладывает реагенты калькулятора до базовых компонентов по data.json.
     * Катализаторы не расходуются; циклические и неизвестные ветки остаются базовыми компонентами.
     */
    private function ordnanceIngredientCosts(array $reagentIds): array
    {
        $path = base_path('data.json');
        $stamp = is_file($path) ? (string) filemtime($path) : 'missing';

        return \Illuminate\Support\Facades\Cache::remember('ordnance_ingredient_costs_v2_' . $stamp, 3600, function () use ($reagentIds, $path) {
            if (! is_file($path)) {
                return [
                    'phoronPerUnit' => array_fill_keys($reagentIds, null),
                    'ingredientsPerUnit' => array_fill_keys($reagentIds, null),
                    'ingredientNames' => [],
                ];
            }

            $chemistry = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $byProduct = [];
            $priority = [];
            foreach (($chemistry['reactions'] ?? []) as $reaction) {
                $source = strtolower((string) ($reaction['source'] ?? ''));
                $rank = str_contains($source, 'stories') ? 0 : (str_contains($source, 'rmc14') ? 1 : 2);
                foreach (($reaction['products'] ?? []) as $productId => $amount) {
                    if (! isset($priority[$productId]) || $rank < $priority[$productId]) {
                        $byProduct[$productId] = $reaction;
                        $priority[$productId] = $rank;
                    }
                }
            }

            $expand = function (string $id, float $quantity = 1.0, array $stack = []) use (&$expand, $byProduct): array {
                if ($quantity <= 0) return [];
                if ($id === 'RMCPhoron') return ['RMCPhoron' => $quantity];
                if (isset($stack[$id])) return [$id => $quantity];
                $reaction = $byProduct[$id] ?? null;
                $productAmount = (float) ($reaction['products'][$id] ?? 0);
                if (! $reaction || $productAmount <= 0) return [$id => $quantity];

                $stack[$id] = true;
                $totals = [];
                foreach (($reaction['reactants'] ?? []) as $ingredientId => $ingredient) {
                    if (! empty($ingredient['catalyst'])) continue;
                    $amount = (float) ($ingredient['amount'] ?? 0);
                    if ($amount <= 0) continue;
                    foreach ($expand((string) $ingredientId, $quantity * $amount / $productAmount, $stack) as $baseId => $baseAmount) {
                        $totals[$baseId] = ($totals[$baseId] ?? 0.0) + $baseAmount;
                    }
                }
                return $totals ?: [$id => $quantity];
            };

            $ingredientsPerUnit = [];
            $phoronPerUnit = [];
            foreach ($reagentIds as $id) {
                $breakdown = $expand((string) $id);
                foreach ($breakdown as $baseId => $amount) $breakdown[$baseId] = round($amount, 6);
                $ingredientsPerUnit[$id] = $breakdown;
                $phoronPerUnit[$id] = round((float) ($breakdown['RMCPhoron'] ?? 0), 6);
            }

            $ingredientNames = [];
            foreach (($chemistry['reagents'] ?? []) as $id => $reagent) {
                $ingredientNames[$id] = $reagent['nameRu'] ?? $reagent['name'] ?? $id;
            }

            return compact('phoronPerUnit', 'ingredientsPerUnit', 'ingredientNames');
        });
    }

    public function ordnance(Request $request): View
    {
        $data = $request->validate(['reagent' => ['nullable', 'integer'], 'amount' => ['nullable', 'numeric', 'min:0.01', 'max:100000']]);
        $reagents = $this->baseReagents($request)->with('category')
            ->where(function ($q) {
                $q->whereHas('category', fn ($c) => $c->where('name', 'like', '%pyrotechnic%'))
                    ->orWhere('name', 'like', '%ANFO%')->orWhere('name', 'like', '%octogen%')
                    ->orWhere('name', 'like', '%cyclonite%')->orWhere('name', 'like', '%explos%');
            })->orderBy('name')->get();
        $selected = isset($data['reagent']) ? $reagents->firstWhere('id', (int) $data['reagent']) : null;
        $amount = (float) ($data['amount'] ?? 1);
        $savedRecipe = null;
        if ($request->filled('recipe')) {
            $savedRecipe = \App\Models\OrdnanceRecipe::findOrFail($request->integer('recipe'));
            abort_unless($savedRecipe->visibility === 'public' || $savedRecipe->user_id === $request->user()?->id, 404);
        }
        $plan = [];
        $steps = [];
        if ($selected) {
            $this->expandRecipe($selected->id, $amount, $request, $plan, $steps, [], 0);
        }
        return view('tools.ordnance', compact('reagents', 'selected', 'amount', 'plan', 'steps', 'savedRecipe'));
    }

    private function expandRecipe(int $reagentId, float $needed, Request $request, array &$plan, array &$steps, array $path, int $depth): void
    {
        if ($depth > 12 || in_array($reagentId, $path, true)) {
            $item = Reagent::find($reagentId);
            if ($item) $plan[$item->name] = ($plan[$item->name] ?? 0) + $needed;
            return;
        }
        $recipe = Reaction::where('status', 'published')->where('result_reagent_id', $reagentId)->visibleInFork(ForkContext::selected($request))->first();
        $item = Reagent::find($reagentId);
        if (! $item || ! $recipe || (float) $recipe->product_amount <= 0) {
            if ($item) $plan[$item->name] = ($plan[$item->name] ?? 0) + $needed;
            return;
        }
        $steps[] = ['product' => $item->name, 'needed' => $needed, 'recipe' => $recipe->name];
        $path[] = $reagentId;
        foreach ($recipe->ingredients ?? [] as $ingredientId => $perProduct) {
            $this->expandRecipe((int) $ingredientId, $needed * (float) $perProduct / (float) $recipe->product_amount, $request, $plan, $steps, $path, $depth + 1);
        }
    }

    public function antag(Request $request): View
    {
        $reagents = $this->baseReagents($request)->with('category')
            ->where(function ($q) {
                $q->whereHas('category', fn ($c) => $c->whereIn('name', ['Toxins', 'Narcotics', 'Pyrotechnic']))
                    ->orWhere('effects', 'like', '%poison%')->orWhere('effects', 'like', '%toxin%');
            })->orderBy('name')->paginate(24)->withQueryString();
        return view('tools.antag', compact('reagents'));
    }
}
