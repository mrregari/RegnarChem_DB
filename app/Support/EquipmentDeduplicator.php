<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Убирает из БД записи форка, которые ничем не отличаются от записи с тем же
 * prototype_id у ближайшего предка (родительский форк → … → vanilla).
 * Если запись отличается (другое имя, описание, компоненты и т.д.) — она остаётся.
 * Наборы игроков, ссылавшиеся на удаляемую копию, переносятся на запись предка.
 */
final class EquipmentDeduplicator
{
    /** Предки форка от ближайшего к дальнему (без самого форка). */
    public static function ancestors(string $fork, array $registry): array
    {
        return array_slice(EquipmentCatalog::forks($fork, $registry) ?? [], 1);
    }

    /**
     * @param  string[]  $protoIds
     * @return array<string,array{id:int,hash:?string}> prototype_id => запись ближайшего предка
     */
    public static function inherited(array $ancestors, array $protoIds): array
    {
        if ($ancestors === [] || $protoIds === []) return [];
        $rank = array_flip($ancestors);
        $found = [];
        $rows = DB::table('equipment_items')->whereIn('source_fork', $ancestors)
            ->whereIn('prototype_id', $protoIds)->get(['id', 'source_fork', 'prototype_id', 'content_hash']);
        foreach ($rows as $row) {
            $best = $found[$row->prototype_id] ?? null;
            if ($best === null || $rank[$row->source_fork] < $best['rank']) {
                $found[$row->prototype_id] = ['id' => (int) $row->id, 'hash' => $row->content_hash, 'rank' => $rank[$row->source_fork]];
            }
        }
        return array_map(fn ($r) => ['id' => $r['id'], 'hash' => $r['hash']], $found);
    }

    /** Совпадение возможно только при известных хешах с обеих сторон. */
    public static function isDuplicate(?string $hash, ?array $ancestor): bool
    {
        return $hash !== null && $ancestor !== null && $ancestor['hash'] !== null && hash_equals($ancestor['hash'], $hash);
    }

    /** Удаляет собственные копии форка, перенося ссылки наборов на запись предка. */
    public static function dropOwn(string $fork, array $ancestorIdByProto): int
    {
        $removed = 0;
        foreach (array_chunk($ancestorIdByProto, 200, true) as $chunk) {
            $own = DB::table('equipment_items')->where('source_fork', $fork)
                ->whereIn('prototype_id', array_keys($chunk))->get(['id', 'prototype_id']);
            foreach ($own as $row) {
                DB::table('loadout_items')->where('equipment_item_id', $row->id)
                    ->update(['equipment_item_id' => $chunk[$row->prototype_id]]);
                DB::table('equipment_items')->where('id', $row->id)->delete();
                $removed++;
            }
        }
        return $removed;
    }
}
