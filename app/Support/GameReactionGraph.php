<?php

namespace App\Support;

use App\Models\Reaction;
use App\Models\Reagent;

/** Граф опубликованных игровых данных SS14 без изменения БД и догадок о вариантах форков. */
final class GameReactionGraph
{
    public const MAX_DEPTH = 5;
    public const MAX_NODES = 250;

    private array $reagents = [];
    private array $recipes = [];
    private array $byProduct = [];

    public static function load(?string $source): self
    {
        $source = $source === 'all' ? null : $source;
        return new self(
            Reagent::query()->where('status', 'published')->visibleInFork($source)
                ->with('category')->orderBy('name')->orderBy('id')
                ->get(['id', 'name', 'status', 'category_id', 'source_fork', 'upstream_id', 'extra_data', 'fork_status']),
            Reaction::query()->where('status', 'published')->visibleInFork($source)->orderBy('id')->get(),
            $source,
        );
    }

    /** Вызывающий код передаёт записи выбранного форка; дополнительно проверяем статус и блокировки. */
    public function __construct(iterable $reagents, iterable $reactions, private ?string $source = null)
    {
        foreach ($reagents as $reagent) {
            if ($this->visible($reagent)) {
                $this->reagents[(int) $reagent->id] = $reagent;
            }
        }
        foreach ($reactions as $reaction) {
            $product = (int) $reaction->result_reagent_id;
            if (! $this->visible($reaction) || ! isset($this->reagents[$product])) {
                continue;
            }
            $row = $this->describe($reaction);
            $this->recipes[$row['id']] = $row;
            $this->byProduct[$product][] = $row['id'];
        }
    }

    private function visible(object $record): bool
    {
        return $record->status === 'published'
            && (! $this->source || ($record->fork_status[$this->source] ?? null) !== 'blocked');
    }

    public function reagents(): array
    {
        return $this->reagents;
    }

    public function reagent(int $id): ?object
    {
        return $this->reagents[$id] ?? null;
    }

    public function recipe(int $id, int $product): ?array
    {
        $row = $this->recipes[$id] ?? null;
        return $row && $row['product_id'] === $product ? $row : null;
    }

    private static function positive(mixed $value): bool
    {
        return is_numeric($value) && is_finite((float) $value) && (float) $value > 0;
    }

    private function describe(object $reaction): array
    {
        $extra = (array) $reaction->extra_data;
        $product = $this->reagents[(int) $reaction->result_reagent_id];
        $valid = self::positive($reaction->product_amount);
        $inputs = [];
        foreach (['ingredient' => (array) $reaction->ingredients, 'catalyst' => (array) ($extra['catalysts'] ?? [])] as $role => $map) {
            foreach ($map as $id => $amount) {
                $item = ctype_digit((string) $id) ? $this->reagent((int) $id) : null;
                $available = $item !== null && self::positive($amount);
                $valid = $valid && $available;
                $inputs[] = [
                    'id' => $item ? (int) $item->id : null,
                    'name' => $item?->name ?? 'Недоступный реагент',
                    'role' => $role, 'amount' => self::positive($amount) ? (float) $amount : null,
                    'available' => $available,
                ];
            }
        }
        $modified = $this->source && ($reaction->fork_status[$this->source] ?? null) === 'modified';
        $state = $modified ? 'modified' : ($valid && $inputs !== [] ? 'available' : 'unavailable');
        $conditions = [];
        foreach (['minTemp' => 'min_temp', 'maxTemp' => 'max_temp'] as $key => $label) {
            if (is_numeric($extra[$key] ?? null) && is_finite((float) $extra[$key])) {
                $conditions[$label] = (float) $extra[$key];
            }
        }
        $mixer = array_values(array_filter((array) ($extra['mixer'] ?? []), 'is_string'));
        if ($mixer !== []) {
            $conditions['mixer'] = $mixer;
        }
        return [
            'id' => (int) $reaction->id, 'name' => (string) $reaction->name,
            'upstream_id' => $reaction->upstream_id, 'source' => $reaction->source_fork,
            'product_id' => (int) $product->id, 'product' => (string) $product->name,
            'yield' => self::positive($reaction->product_amount) ? (float) $reaction->product_amount : null,
            'inputs' => $inputs, 'conditions' => $conditions, 'state' => $state,
        ];
    }

    /** Сначала доступные рецепты, затем выбранный источник и стабильный порядок по ID. */
    public function recipesFor(int $product): array
    {
        $rows = array_map(fn ($id) => $this->recipes[$id], $this->byProduct[$product] ?? []);
        $rank = fn ($row) => [
            $row['state'] === 'available' ? 0 : 1,
            $row['source'] === $this->source ? 0 : ($row['source'] === 'vanilla' ? 1 : 2),
            $row['id'],
        ];
        usort($rows, fn ($a, $b) => $rank($a) <=> $rank($b));
        return $rows;
    }

    private static function matches(string $query, mixed ...$values): bool
    {
        foreach ($values as $value) {
            if (is_string($value) && preg_match('/'.preg_quote($query, '/').'/iu', $value) === 1) {
                return true;
            }
        }
        return false;
    }

    private function matchesReagent(string $query, int $id): bool
    {
        $item = $this->reagent($id);
        return $item && self::matches($query, $item->name, $item->upstream_id,
            $item->extra_data['name'] ?? null, $item->extra_data['nameRu'] ?? null);
    }

    /** Буквальный поиск без учёта регистра по названиям и ID видимых результатов и компонентов. */
    public function search(string $query = '', string $by = 'all'): array
    {
        $query = trim($query);
        $rows = [];
        foreach ($this->recipes as $row) {
            $match = $query === '';
            if (! $match && $by !== 'ingredient') {
                $match = $this->matchesReagent($query, $row['product_id'])
                    || ($by === 'all' && self::matches($query, $row['name'], $row['upstream_id']));
            }
            if (! $match && $by !== 'product') {
                foreach ($row['inputs'] as $input) {
                    if ($input['id'] !== null && $this->matchesReagent($query, $input['id'])) {
                        $match = true;
                        break;
                    }
                }
            }
            if ($match) {
                $rows[] = $row;
            }
        }
        usort($rows, fn ($a, $b) => strnatcasecmp($a['product'], $b['product']) ?: ($a['id'] <=> $b['id']));
        return $rows;
    }

    /** Каждая ветвь имеет собственную защиту от циклов; общие поддеревья не теряются. */
    public function tree(int $target, ?int $recipeId = null, int $maxDepth = self::MAX_DEPTH, int $maxNodes = self::MAX_NODES): array
    {
        $maxDepth = max(0, min(self::MAX_DEPTH, $maxDepth));
        $maxNodes = max(1, min(self::MAX_NODES, $maxNodes));
        $rows = [];
        $truncated = false;
        $walk = function (int $id, int $depth, array $path, ?array $input = null, ?int $explicit = null) use (&$walk, &$rows, &$truncated, $maxDepth, $maxNodes): void {
            if (count($rows) >= $maxNodes) {
                $truncated = true;
                return;
            }
            $item = $this->reagent($id);
            if (! $item) {
                return;
            }
            $alternatives = $this->recipesFor($id);
            $recipe = $explicit ? $this->recipe($explicit, $id) : ($alternatives[0] ?? null);
            $kind = $recipe['state'] ?? 'missing';
            if (isset($path[$id])) {
                $kind = 'cycle';
            } elseif ($kind === 'available') {
                $kind = $depth >= $maxDepth ? 'limit' : 'recipe';
            } elseif (! $recipe) {
                $extra = (array) $item->extra_data;
                $kind = ! empty($extra['isDispenser']) || ! empty($extra['isBase']) || ! empty($extra['obtainSources'])
                    ? 'obtainable' : 'missing';
            }
            $rows[] = [
                'id' => $id, 'name' => (string) $item->name, 'depth' => $depth, 'kind' => $kind,
                'role' => $input['role'] ?? null, 'amount' => $input['amount'] ?? null,
                'recipe' => $recipe, 'alternatives' => count($alternatives),
            ];
            if ($kind !== 'recipe') {
                return;
            }
            $path[$id] = true;
            foreach ($recipe['inputs'] as $child) {
                if (count($rows) >= $maxNodes) {
                    $truncated = true;
                    break;
                }
                if ($child['id'] !== null) {
                    $walk($child['id'], $depth + 1, $path, $child);
                }
            }
        };
        $walk($target, 0, [], null, $recipeId);
        return ['rows' => $rows, 'truncated' => $truncated];
    }
}
