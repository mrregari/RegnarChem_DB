<?php

namespace App\Support;

use App\Models\EquipmentItem;
use Illuminate\Database\Eloquent\Builder;

/** Общие правила видимости экипировки для поиска, счётчиков и проверки наборов. */
final class EquipmentCatalog
{
    public static function forks(?string $source, array $registry): ?array
    {
        if (!$source || $source === 'all') return null;
        if (!isset($registry[$source])) return [$source];
        $forks = [];
        $cursor = $source;
        while (is_string($cursor) && $cursor !== '' && !in_array($cursor, $forks, true)) {
            $forks[] = $cursor;
            $cursor = $registry[$cursor]['parent_fork'] ?? null;
        }
        if (!in_array('vanilla', $forks, true)) $forks[] = 'vanilla';
        return $forks;
    }

    public static function query(?string $source, bool $collapse = true): Builder
    {
        $forks = self::forks($source, config('game_sources', []));
        return EquipmentItem::query()
            ->when($forks !== null, fn ($q) => $q->whereIn('source_fork', $forks))
            // «Все форки»: одинаковые предметы (тот же prototype_id и отпечаток) показываем один раз.
            ->when($forks === null && $collapse, fn ($q) => $q->whereNotExists(function ($sub): void {
                $sub->from('equipment_items as dup')->selectRaw('1')
                    ->whereColumn('dup.prototype_id', 'equipment_items.prototype_id')
                    ->whereColumn('dup.content_hash', 'equipment_items.content_hash')
                    ->whereColumn('dup.id', '<', 'equipment_items.id');
            }));
    }

    public static function pattern(string $term): string
    {
        // Явный ESCAPE одинаково обрабатывает спецсимволы в SQLite, PostgreSQL и MySQL.
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($term)).'%';
    }

    public static function filter(Builder $query, array $filters, ?string $source): Builder
    {
        $term = trim((string) ($filters['q'] ?? ''));
        $category = $filters['category'] ?? '';
        if ($term !== '') {
            $pattern = self::pattern($term);
            $query->where(function (Builder $q) use ($pattern): void {
                foreach (['name', 'name_en', 'prototype_id', 'description'] as $column) {
                    $q->orWhereRaw("LOWER({$column}) LIKE LOWER(?) ESCAPE '!'", [$pattern]);
                }
            });
        }
        if ($category === 'armor') {
            // Конструктор использует общую категорию, а импорт разделяет её по слотам.
            $query->where(fn ($q) => $q->where('category', 'armor')->orWhereRaw("category LIKE ? ESCAPE '!'", ['armor!_%']));
        } elseif ($category !== '') {
            $query->where('category', $category);
        }
        $forks = self::forks($source, config('game_sources', []));
        if (!empty($filters['unique_only']) && $forks !== null) {
            $parents = array_values(array_diff($forks, [$source]));
            $query->where('source_fork', $source);
            if ($parents !== []) {
                $query->whereNotIn('prototype_id', EquipmentItem::query()->select('prototype_id')->whereIn('source_fork', $parents));
            }
        }
        return $query;
    }
}
