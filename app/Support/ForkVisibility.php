<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

final class ForkVisibility
{
    /**
     * Выбранный форк видит свои записи, прототипы родителей и базовой игры.
     * Явные блокировки действуют для всех источников, включая родителей.
     * Выбор форка не ограничивает каталог только его собственными записями.
     */
    public static function apply(Builder $query, ?string $source, string $table): Builder
    {
        if (! $source || $source === 'all') {
            return $query;
        }

        $registry = config('game_sources', []);
        if (! isset($registry[$source])) {
            return $query->where($table.'.source_fork', $source);
        }

        $lineage = [];
        $cursor = $source;
        $seen = [];
        while ($cursor && isset($registry[$cursor]) && ! isset($seen[$cursor])) {
            $seen[$cursor] = true;
            $lineage[] = $cursor;
            $cursor = $registry[$cursor]['parent_fork'] ?? null;
        }
        $owners = array_values(array_filter($lineage, fn ($fork) => $fork !== 'vanilla'));

        return $query->where(function (Builder $visible) use ($owners, $source, $table) {
            if ($owners !== []) {
                $visible->whereIn($table.'.source_fork', $owners);
            }

            $visible->orWhereJsonContains($table.'.also_in', $source);
            $visible->orWhere($table.'.source_fork', 'vanilla');
        })->where(function (Builder $status) use ($source, $table) {
            $statusPath = $table.'.fork_status->'.$source;
            $status->whereNull($table.'.fork_status')
                ->orWhereNull($statusPath)
                ->orWhere($statusPath, '!=', 'blocked');
        });
    }
}
