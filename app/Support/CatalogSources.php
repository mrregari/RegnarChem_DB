<?php

namespace App\Support;

use App\Models\EquipmentItem;
use App\Models\Reaction;
use App\Models\Reagent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** Общий справочник источников для переключателя, проверки выбора и каталога ботаники. */
final class CatalogSources
{
    public static function botany(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereHas('category', fn ($c) => $c->whereIn('name', ['Botany', 'Ботаника']))
                ->orWhereJsonLength('extra_data->plantEffects', '>', 0)
                ->orWhere('effects', 'like', '%plant%')->orWhere('effects', 'like', '%weed%')
                ->orWhere('effects', 'like', '%mutation%')->orWhere('effects', 'like', '%potency%')
                ->orWhere('description', 'like', '%растен%')->orWhere('description', 'like', '%plant%');
        });
    }

    /** Число собственных записей каждого источника без унаследованных записей. */
    public static function directory(string $context): Collection
    {
        $table = $context === 'equipment' ? 'equipment_items' : 'reagents';
        $counts = collect();
        if (Schema::hasTable($table)) {
            $query = $context === 'equipment' ? EquipmentItem::query() : Reagent::query()->where('status', 'published');
            if ($context === 'botany') self::botany($query);
            $counts = $query->whereNotNull('source_fork')->selectRaw('source_fork, COUNT(*) AS total')
                ->groupBy('source_fork')->pluck('total', 'source_fork');
        }
        $reactions = $context === 'chemistry' && Schema::hasTable('reactions')
            ? Reaction::query()->where('status', 'published')->whereNotNull('source_fork')
                ->selectRaw('source_fork, COUNT(*) AS total')->groupBy('source_fork')->pluck('total', 'source_fork')
            : collect();
        $registry = config('game_sources', []);
        // Форк может иметь унаследованные записи ботаники без собственных записей.
        $inheritedSources = $context === 'botany' && Schema::hasTable('reagents')
            ? Reagent::query()->where('status', 'published')->whereNotNull('source_fork')->distinct()->pluck('source_fork')
            : collect();
        return $counts->keys()->merge($reactions->keys())->merge($inheritedSources)->unique()->sort()->values()->map(function ($key) use ($counts, $reactions, $context, $registry) {
            $definition = $registry[$key] ?? [];
            if ($definition === []) {
                foreach ($registry as $candidate) {
                    if (is_array($candidate) && ($candidate['name'] ?? null) === $key) {
                        $definition = $candidate;
                        break;
                    }
                }
            }
            $count = (int) ($counts[$key] ?? 0);
            return [
                'key' => $key,
                'label' => $definition['name'] ?? $key,
                'color' => $definition['color'] ?? '#7bd6df',
                'count' => $count,
                'reagents' => $context === 'equipment' ? 0 : $count,
                'equipment' => $context === 'equipment' ? $count : 0,
                'reactions' => (int) ($reactions[$key] ?? 0),
            ];
        });
    }
}
