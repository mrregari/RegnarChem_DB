<?php

namespace App\Support;

use App\Models\EquipmentItem;
use Illuminate\Database\Eloquent\Builder;

/** Shared equipment visibility for search, counts and loadout validation. */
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

    public static function query(?string $source): Builder
    {
        $forks = self::forks($source, config('game_sources', []));
        return EquipmentItem::query()->when($forks !== null, fn ($q) => $q->whereIn('source_fork', $forks));
    }

    public static function pattern(string $term): string
    {
        // Explicit ESCAPE works across SQLite, PostgreSQL and MySQL.
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($term)).'%';
    }

    public static function filter(Builder $query, array $filters, ?string $source): Builder
    {
        $term = trim((string) ($filters['q'] ?? ''));
        $category = $filters['category'] ?? '';
        if ($term !== '') {
            $pattern = self::pattern($term);
            $query->where(function (Builder $q) use ($pattern): void {
                foreach (['name', 'prototype_id', 'description'] as $column) {
                    $q->orWhereRaw("LOWER({$column}) LIKE LOWER(?) ESCAPE '!'", [$pattern]);
                }
            });
        }
        if ($category === 'armor') {
            // Legacy builder uses the parent category, while imports split it into slots.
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
