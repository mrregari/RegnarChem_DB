<?php

namespace App\Services\Chemistry;

use App\Support\ReagentEffectPresenter;
use Illuminate\Support\Collection;

/** Приближённая оценка порции по игровым данным SS14, а не реальная медицина. */
final class MixtureDose
{
    public static function estimate(array $targets, Collection $reagents, float $volume, ?string $source): array
    {
        $ratioTotal = array_sum(array_map(fn ($row) => (float) $row['ratio'], $targets));
        $components = $groups = [];
        foreach ($targets as $target) {
            $reagent = $reagents->get((int) $target['reagent_id']);
            $amount = $volume * ((float) $target['ratio'] / $ratioTotal);
            $extra = (array) $reagent->extra_data;
            $paths = array_values(array_filter((array) ($extra['metabolismPaths'] ?? []), fn ($p) => is_string($p) && $p !== ''));
            $path = $paths[0] ?? null;
            // Экспорт содержит скорость первой группы; его документированное значение по умолчанию — 0,5.
            $rawRate = $extra['metabolismRate'] ?? 0.5;
            $modified = $source && ($reagent->fork_status[$source] ?? null) === 'modified';
            $rate = $path !== null && !$modified && is_numeric($rawRate) && is_finite((float) $rawRate)
                && (float) $rawRate > 0 ? (float) $rawRate : null;
            $cycles = $rate === null ? null : $amount / $rate;
            if ($cycles !== null && !is_finite($cycles)) { $cycles = null; $rate = null; }
            $effects = $excluded = [];
            foreach (ReagentEffectPresenter::forReagent($reagent)['sections'] as $section) {
                foreach ($section['items'] as $item) {
                    $details = array_filter($item['details'], fn ($d) => in_array($d['mode'] ?? null, ['Heals', 'Deals'], true));
                    if ($details === []) continue;
                    if ($cycles === null || $item['path'] !== $path || $item['conditions'] !== [] || $item['chance'] !== null) {
                        $excluded[] = ['path' => $item['pathLabel'] ?? 'Не указан', 'text' => $item['text'],
                            'conditions' => $item['conditions'], 'chance' => $item['chance']];
                        continue;
                    }
                    foreach ($details as $detail) {
                        $value = (float) $detail['amount'] * $cycles;
                        if (!is_finite($value) || $value < 0) continue;
                        $kind = $detail['mode'] === 'Heals' ? 'healing' : 'damage';
                        $type = (string) $detail['type'];
                        $key = $kind.'|'.$type;
                        $effects[$key] ??= ['kind' => $kind, 'type' => $type, 'label' => $detail['label'], 'amount' => 0.0];
                        $effects[$key]['amount'] += $value;
                        $groups[$path][$key] ??= ['kind' => $kind, 'type' => $type, 'label' => $detail['label'], 'amount' => 0.0];
                        $groups[$path][$key]['amount'] += $value;
                    }
                }
            }
            $thresholds = [];
            foreach (['overdose', 'criticalOverdose'] as $key) {
                $threshold = $extra[$key] ?? null;
                if (!$modified && is_numeric($threshold) && is_finite((float) $threshold) && (float) $threshold > 0) {
                    $thresholds[$key] = ['threshold' => (float) $threshold, 'reached' => $amount >= (float) $threshold];
                }
            }
            $components[] = [
                'reagent_id' => (int) $reagent->id, 'name' => $reagent->name, 'source' => $reagent->source_fork,
                'amount' => round($amount, 6), 'path' => $path, 'rate' => $rate,
                'cycles' => $cycles === null ? null : round($cycles, 4), 'effects' => self::rounded($effects),
                'excluded_effects' => $excluded, 'thresholds' => $thresholds,
                'multiple_paths' => count($paths) > 1, 'modified' => (bool) $modified,
            ];
        }
        $summary = [];
        foreach ($groups as $path => $effects) $summary[] = ['path' => $path, 'effects' => self::rounded($effects)];
        return ['volume' => round($volume, 6), 'components' => $components, 'summary' => $summary];
    }

    private static function rounded(array $effects): array
    {
        return array_values(array_map(function ($row) {
            $row['amount'] = round($row['amount'], 4);
            return $row;
        }, $effects));
    }
}
