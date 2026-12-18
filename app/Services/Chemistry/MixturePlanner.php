<?php

namespace App\Services\Chemistry;

use App\Models\Reaction;
use App\Models\Reagent;
use App\Support\ForkContext;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Строит игровой план синтеза SS14 по опубликованным рецептам выбранного форка. */
final class MixturePlanner
{
    private const MAX_DEPTH = 18;
    private const MAX_NODES = 1200;

    private Collection $reagents;
    private array $recipes = [];
    private array $dispenserIds = [];
    private int $nodes = 0;
    private array $processedCatalysts = [];

    public function plan(Request $request, array $targets, float $totalVolume, ?float $doseVolume = null): array
    {
        $source = ForkContext::selected($request, 'chemistry');
        $this->reagents = Reagent::query()
            ->where('status', 'published')
            ->visibleInFork($source)
            ->get(['id', 'name', 'upstream_id', 'source_fork', 'effects', 'extra_data', 'fork_status']);

        $byId = $this->reagents->keyBy('id');
        $targetIds = collect($targets)->pluck('reagent_id')->map(fn ($id) => (int) $id)->unique();
        abort_if($targetIds->isEmpty() || $targetIds->contains(fn ($id) => ! $byId->has($id)), 422, 'Один из целевых реагентов недоступен в выбранном форке.');

        $this->recipes = Reaction::query()
            ->where('status', 'published')
            ->visibleInFork($source)
            ->whereIn('result_reagent_id', $this->reagents->modelKeys())
            ->get(['id', 'name', 'ingredients', 'result_reagent_id', 'product_amount', 'source_fork', 'extra_data'])
            ->filter(fn ($recipe) => is_array($recipe->ingredients) && $recipe->ingredients !== [] && (float) $recipe->product_amount > 0)
            ->groupBy('result_reagent_id')->all();

        $this->dispenserIds = $this->dispenserReagentIds($source);
        $ratioTotal = array_sum(array_map(fn ($row) => (float) $row['ratio'], $targets));
        abort_if($ratioTotal <= 0, 422, 'Сумма пропорций должна быть больше нуля.');

        $components = [];
        $baseTotals = [];
        $catalystBaseTotals = [];
        $catalystRequirements = [];
        $this->processedCatalysts = [];
        $warnings = [];
        foreach ($targets as $target) {
            $reagent = $byId->get((int) $target['reagent_id']);
            $amount = $totalVolume * ((float) $target['ratio'] / $ratioTotal);
            $this->nodes = 0;
            $node = $this->expand($reagent, $amount, [], 0, $byId);
            $components[] = [
                'reagent_id' => $reagent->id,
                'name' => $reagent->name,
                'ratio' => (float) $target['ratio'],
                'amount' => round($amount, 4),
                'tree' => $node,
            ];
            $this->collectTotals($node, $baseTotals, $catalystBaseTotals, $catalystRequirements, $warnings);
        }

        $base = [];
        foreach ($baseTotals as $id => $amount) {
            $item = $byId->get((int) $id);
            $base[] = [
                'reagent_id' => (int) $id,
                'name' => $item?->name ?? 'Неизвестный реагент',
                'amount' => round($amount, 4),
                'available_in_dispenser' => isset($this->dispenserIds[$item?->upstream_id ?? '']),
            ];
        }
        usort($base, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        $catalystBase = $this->formatTotals($catalystBaseTotals, $byId);
        $catalystList = [];
        foreach ($catalystRequirements as $id => $amount) {
            $item = $byId->get((int) $id);
            $catalystList[] = ['reagent_id' => (int) $id, 'name' => $item?->name ?? 'Неизвестный реагент', 'amount' => round($amount, 4), 'available_in_dispenser' => isset($this->dispenserIds[$item?->upstream_id ?? ''])];
        }
        usort($catalystList, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return [
            'source' => $source ?: 'all',
            'total_volume' => round($totalVolume, 4),
            'dose' => MixtureDose::estimate($targets, $byId, $doseVolume ?? min(10.0, $totalVolume), $source),
            'components' => $components,
            'base_ingredients' => $base,
            'catalyst_requirements' => $catalystList,
            'catalyst_base_ingredients' => $catalystBase,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private function formatTotals(array $totals, Collection $byId): array
    {
        $rows = [];
        foreach ($totals as $id => $amount) {
            $item = $byId->get((int) $id);
            $rows[] = ['reagent_id' => (int) $id, 'name' => $item?->name ?? 'Неизвестный реагент', 'amount' => round($amount, 4), 'available_in_dispenser' => isset($this->dispenserIds[$item?->upstream_id ?? ''])];
        }
        usort($rows, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
        return $rows;
    }

    private function expand(Reagent $reagent, float $amount, array $stack, int $depth, Collection $byId): array
    {
        $this->nodes++;
        if ($depth >= self::MAX_DEPTH || $this->nodes > self::MAX_NODES) {
            return $this->leaf($reagent, $amount, 'limit');
        }
        if (isset($stack[$reagent->id])) {
            return $this->leaf($reagent, $amount, 'cycle');
        }

        $upstreamId = (string) ($reagent->upstream_id ?? '');
        if ($upstreamId !== '' && isset($this->dispenserIds[$upstreamId])) {
            return $this->leaf($reagent, $amount, 'dispenser');
        }

        $candidates = $this->recipes[$reagent->id] ?? [];
        if ($candidates === []) {
            return $this->leaf($reagent, $amount, 'missing');
        }

        $stack[$reagent->id] = true;
        $plans = [];
        foreach ($candidates as $recipe) {
            $children = [];
            $catalysts = [];
            $score = 0.0;
            $valid = true;
            foreach ($recipe->ingredients as $ingredientId => $ingredientAmount) {
                $ingredient = $byId->get((int) $ingredientId);
                $ingredientAmount = (float) $ingredientAmount;
                if (! $ingredient || $ingredientAmount <= 0) { $valid = false; break; }
                $needed = $amount * $ingredientAmount / (float) $recipe->product_amount;
                $child = $this->expand($ingredient, $needed, $stack, $depth + 1, $byId);
                $children[] = $child;
                $score += $this->score($child);
            }
            foreach ((array) data_get($recipe->extra_data, 'catalysts', []) as $catalystId => $catalystAmount) {
                $catalyst = $byId->get((int) $catalystId);
                if (! $catalyst || (float) $catalystAmount <= 0) { $valid = false; break; }
                // Игровые катализаторы должны присутствовать, но не расходуются и не масштабируются с объёмом продукта.
                $catalystNode = $this->expand($catalyst, (float) $catalystAmount, $stack, $depth + 1, $byId);
                $catalysts[] = $catalystNode;
                $score += $this->score($catalystNode);
            }
            if ($valid && $children !== []) {
                $plans[] = ['score' => $score, 'recipe' => $recipe, 'children' => $children, 'catalysts' => $catalysts];
            }
        }

        if ($plans === []) return $this->leaf($reagent, $amount, 'missing');
        usort($plans, fn ($a, $b) => $a['score'] <=> $b['score']);
        $chosen = $plans[0];
        return [
            'reagent_id' => $reagent->id,
            'name' => $reagent->name,
            'amount' => round($amount, 4),
            'kind' => 'reaction',
            'recipe' => $chosen['recipe']->name,
            'source' => $chosen['recipe']->source_fork,
            'requirements' => [
                'min_temp' => data_get($chosen['recipe']->extra_data, 'minTemp'),
                'max_temp' => data_get($chosen['recipe']->extra_data, 'maxTemp'),
                'mixer' => data_get($chosen['recipe']->extra_data, 'mixer', []),
            ],
            'product_amount' => (float) $chosen['recipe']->product_amount,
            'children' => $chosen['children'],
            'catalysts' => $chosen['catalysts'],
            'alternatives' => max(0, count($plans) - 1),
        ];
    }

    private function leaf(Reagent $reagent, float $amount, string $kind): array
    {
        return [
            'reagent_id' => $reagent->id,
            'name' => $reagent->name,
            'amount' => round($amount, 4),
            'kind' => $kind,
            'children' => [],
        ];
    }

    private function score(array $node): float
    {
        if ($node['kind'] === 'dispenser') return 0.0;
        if ($node['kind'] !== 'reaction') return 1000000.0;
        $score = 1.0;
        foreach ($node['children'] as $child) $score += $this->score($child);
        foreach (($node['catalysts'] ?? []) as $catalyst) $score += $this->score($catalyst);
        return $score;
    }

    private function collectTotals(array $node, array &$baseTotals, array &$catalystBaseTotals, array &$catalystRequirements, array &$warnings, bool $catalystSupply = false): void
    {
        if ($node['kind'] === 'dispenser') {
            if (! $catalystSupply) {
                $id = (int) $node['reagent_id'];
                $baseTotals[$id] = ($baseTotals[$id] ?? 0) + (float) $node['amount'];
            }
            return;
        }
        if ($node['kind'] !== 'reaction') {
            $warnings[] = match ($node['kind']) {
                'cycle' => 'Обнаружен цикл рецептов: '.$node['name'].'. Ветка оставлена нераскрытой.',
                'limit' => 'Достигнут лимит глубины или размера дерева: '.$node['name'].'.',
                default => 'Не найден рецепт или реагент отсутствует в раздатчиках: '.$node['name'].'.',
            };
            return;
        }
        foreach ($node['children'] as $child) {
            if ($catalystSupply) {
                $this->collectCatalystSupply($child, $catalystBaseTotals, $catalystRequirements, $warnings);
            } else {
                $this->collectTotals($child, $baseTotals, $catalystBaseTotals, $catalystRequirements, $warnings);
            }
        }
        foreach (($node['catalysts'] ?? []) as $catalyst) {
            $id = (int) $catalyst['reagent_id'];
            $catalystRequirements[$id] = max($catalystRequirements[$id] ?? 0, (float) $catalyst['amount']);
            if (! isset($this->processedCatalysts[$id])) {
                $this->processedCatalysts[$id] = true;
                $this->collectCatalystSupply($catalyst, $catalystBaseTotals, $catalystRequirements, $warnings);
            }
        }
    }

    private function collectCatalystSupply(array $node, array &$catalystBaseTotals, array &$catalystRequirements, array &$warnings): void
    {
        if ($node['kind'] === 'dispenser') return;
        if ($node['kind'] !== 'reaction') {
            $warnings[] = match ($node['kind']) {
                'cycle' => 'Цикл при получении катализатора '.$node['name'].'.',
                'limit' => 'Достигнут лимит дерева при получении катализатора '.$node['name'].'.',
                default => 'Не найден рецепт катализатора или он отсутствует в раздатчиках: '.$node['name'].'.',
            };
            return;
        }
        foreach ($node['children'] as $child) {
            if ($child['kind'] === 'dispenser') {
                $id = (int) $child['reagent_id'];
                $catalystBaseTotals[$id] = ($catalystBaseTotals[$id] ?? 0) + (float) $child['amount'];
            } else {
                $this->collectCatalystSupply($child, $catalystBaseTotals, $catalystRequirements, $warnings);
            }
        }
        foreach (($node['catalysts'] ?? []) as $nested) {
            $id = (int) $nested['reagent_id'];
            $catalystRequirements[$id] = max($catalystRequirements[$id] ?? 0, (float) $nested['amount']);
            if (! isset($this->processedCatalysts[$id])) {
                $this->processedCatalysts[$id] = true;
                $this->collectCatalystSupply($nested, $catalystBaseTotals, $catalystRequirements, $warnings);
            }
        }
    }

    private function dispenserReagentIds(?string $source): array
    {
        $registry = config('game_sources', []);
        $sources = [];
        if ($source && isset($registry[$source])) {
            $cursor = $source;
            $seen = [];
            while ($cursor && isset($registry[$cursor]) && ! isset($seen[$cursor])) {
                $seen[$cursor] = true;
                $sources[] = $cursor;
                $cursor = $registry[$cursor]['parent_fork'] ?? null;
            }
            if (! in_array('vanilla', $sources, true) && isset($registry['vanilla'])) $sources[] = 'vanilla';
        } else {
            $sources = array_keys($registry);
        }

        $ids = [];
        foreach ($sources as $key) {
            foreach (($registry[$key]['dispenser_chemicals'] ?? []) as $id) $ids[(string) $id] = true;
        }
        return $ids;
    }
}
