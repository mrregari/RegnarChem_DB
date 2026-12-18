<?php

namespace App\Http\Controllers;

use App\Support\ForkContext;
use App\Support\CatalogSources;
use App\Support\EquipmentCatalog;
use App\Support\GameReactionGraph;
use App\Support\ReagentEffectPresenter;

use App\Models\Reaction;
use App\Models\Reagent;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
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
        $data = $request->validate([
            'damage' => ['nullable', 'string', 'max:80'],
            'species' => ['nullable', 'string', 'max:80'],
        ]);
        $source = ForkContext::selected($request, 'chemistry');
        $damage = trim((string) ($data['damage'] ?? ''));
        $species = trim((string) ($data['species'] ?? ''));

        $query = Reagent::query()->where('status', 'published')
            ->visibleInFork($source)->with('category');
        if ($source) {
            $query->where(fn ($w) => $w->whereNull('fork_status->'.$source)
                ->orWhere('fork_status->'.$source, '!=', 'blocked'));
        }

        $records = $query->orderBy('name')->orderBy('id')->get();
        $rows = [];
        $damageOptions = [];
        $knownOrgans = [];

        foreach ($records as $reagent) {
            $effects = ReagentEffectPresenter::forReagent($reagent);
            $heals = [];
            foreach ($effects['sections'] as $section) {
                foreach ($section['items'] as $item) {
                    foreach ($item['details'] as $detail) {
                        if (($detail['mode'] ?? null) !== 'Heals'
                            || ! isset($detail['type']) || ! is_numeric($detail['amount'] ?? null)) {
                            continue;
                        }
                        $type = (string) $detail['type'];
                        $amount = (float) $detail['amount'];
                        if (! isset($heals[$type])) {
                            $heals[$type] = ['type' => $type, 'label' => (string) ($detail['label'] ?? $type), 'amount' => 0.0];
                        }
                        $heals[$type]['amount'] += $amount;
                        $damageOptions[$type] = (string) ($detail['label'] ?? $type);
                    }
                }
            }
            if ($heals === []) {
                continue;
            }

            $extra = is_array($reagent->extra_data) ? $reagent->extra_data : [];
            $rate = is_numeric($extra['metabolismRate'] ?? null) && (float) $extra['metabolismRate'] > 0
                ? (float) $extra['metabolismRate'] : 0.5;
            $speciesEffects = is_array($extra['speciesEffects'] ?? null) ? $extra['speciesEffects'] : [];
            foreach (array_keys($speciesEffects) as $organ) {
                $knownOrgans[(string) $organ] = true;
            }

            foreach ($heals as &$heal) {
                $heal['perUnit'] = $heal['amount'] / $rate;
                // Экстрактор определяет metabolismRate как расход за цикл около 1 секунды.
                $heal['perSecond'] = $heal['amount'];
            }
            unset($heal);

            $rows[] = [
                'reagent' => $reagent,
                'heals' => $heals,
                'efficiency' => array_sum(array_column($heals, 'perUnit')),
                'rate' => $rate,
                'overdose' => $extra['overdose'] ?? null,
                'criticalOverdose' => $extra['criticalOverdose'] ?? null,
                'accessibility' => $extra['accessibility'] ?? null,
                'obtainSources' => $extra['obtainSources'] ?? [],
                'speciesEffects' => $speciesEffects,
                'sourceId' => (string) ($reagent->source_fork ?? ''),
            ];
        }

        // Species physiology is cached from the same extractor JSON during chemistry:sync.
        // Match only explicit organ identifiers; missing data is never treated as compatibility.
        $physiology = \Illuminate\Support\Facades\Cache::get('medbay_species_physiology', []);
        $speciesOrgans = [];
        $collectOrgans = function ($node, string $speciesId) use (&$collectOrgans, &$speciesOrgans, $knownOrgans): void {
            if (! is_array($node)) {
                return;
            }
            foreach ($node as $key => $value) {
                $key = (string) $key;
                if (isset($knownOrgans[$key])) {
                    $speciesOrgans[$speciesId][$key] = true;
                }
                if (is_string($value) && isset($knownOrgans[$value])) {
                    $speciesOrgans[$speciesId][$value] = true;
                } elseif (is_array($value)) {
                    $collectOrgans($value, $speciesId);
                }
            }
        };
        if (is_array($physiology)) {
            foreach ($physiology as $speciesId => $profile) {
                if (is_array($profile)) {
                    $collectOrgans($profile, (string) $speciesId);
                }
            }
        }
        $speciesOptions = [];
        foreach ($speciesOrgans as $speciesId => $organs) {
            $profile = $physiology[$speciesId] ?? [];
            $speciesOptions[$speciesId] = is_array($profile) && is_string($profile['name'] ?? null)
                ? $profile['name'] : ucfirst(str_replace('_', ' ', (string) $speciesId));
        }
        asort($speciesOptions, SORT_NATURAL | SORT_FLAG_CASE);

        // Build the complete real damage list first, then validate/apply the selected filter.
        asort($damageOptions, SORT_NATURAL | SORT_FLAG_CASE);
        if ($damage !== '' && ! array_key_exists($damage, $damageOptions)) {
            $damage = '';
        }
        if ($damage !== '') {
            $rows = array_values(array_filter($rows, fn ($row) => isset($row['heals'][$damage])));
            foreach ($rows as &$row) {
                $row['efficiency'] = $row['heals'][$damage]['perUnit'];
            }
            unset($row);
        }
        if ($species !== '' && isset($speciesOrgans[$species])) {
            $requiredOrgans = $speciesOrgans[$species];
            $rows = array_values(array_filter($rows, function ($row) use ($requiredOrgans) {
                foreach (array_keys($row['speciesEffects']) as $organ) {
                    if (isset($requiredOrgans[$organ])) {
                        return true;
                    }
                }
                return false;
            }));
        } else {
            $species = '';
        }

        usort($rows, fn ($a, $b) => $b['efficiency'] <=> $a['efficiency']
            ?: strcasecmp($a['reagent']->name, $b['reagent']->name));

        $total = count($rows);
        $perPage = 30;
        $page = max(1, LengthAwarePaginator::resolveCurrentPage());
        $items = array_slice($rows, ($page - 1) * $perPage, $perPage);
        $reagents = new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        $sourceConfig = $source ? config('game_sources.'.$source, []) : [];
        $sourceName = is_array($sourceConfig) && is_string($sourceConfig['name'] ?? null)
            ? $sourceConfig['name'] : ($source ?: 'Все источники');
        $sourceColor = is_array($sourceConfig) && is_string($sourceConfig['color'] ?? null)
            ? $sourceConfig['color'] : null;

        return view('tools.medbay', compact(
            'reagents', 'damage', 'damageOptions', 'species', 'speciesOptions',
            'sourceName', 'sourceColor', 'total'
        ));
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
