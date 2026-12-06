<?php

namespace App\Support;

/** Убирает только совпадающие рецепты карточки, не меняя импортированные записи. */
final class SynthesisRecipes
{
    private static function signature(array $ingredients, array $catalysts, mixed $yield, array $extra): ?string
    {
        if (!is_numeric($yield) || !is_finite((float) $yield) || (float) $yield <= 0 || (!$ingredients && !$catalysts)) return null;
        foreach ([$ingredients, $catalysts] as $map) {
            foreach ($map as $amount) {
                if (!is_numeric($amount) || !is_finite((float) $amount) || (float) $amount <= 0) return null;
            }
        }
        $ingredients = array_map(fn ($v) => (float) $v, $ingredients);
        $catalysts = array_map(fn ($v) => (float) $v, $catalysts);
        ksort($ingredients, SORT_STRING);
        ksort($catalysts, SORT_STRING);
        $mixer = array_values((array) ($extra['mixer'] ?? []));
        sort($mixer, SORT_STRING);
        $temp = fn ($key) => is_numeric($extra[$key] ?? null) ? (float) $extra[$key] : ($extra[$key] ?? null);
        return json_encode([$ingredients, $catalysts, (float) $yield, $temp('minTemp'), $temp('maxTemp'), $mixer], JSON_THROW_ON_ERROR);
    }

    private static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        return array_map([self::class, 'canonical'], $value);
    }

    public static function forCard(iterable $reactions, array $legacy, ?string $product, array $upstreamIds, ?string $source): array
    {
        $rows = [];
        foreach ($reactions as $reaction) $rows[] = $reaction;
        usort($rows, fn ($a, $b) => [$source !== null && $a->source_fork === $source ? 0 : 1, (int) $a->id]
            <=> [$source !== null && $b->source_fork === $source ? 0 : 1, (int) $b->id]);
        $unique = $seen = $formulas = [];
        foreach ($rows as $reaction) {
            $extra = (array) $reaction->extra_data;
            $map = function (array $values) use ($upstreamIds): array {
                $out = [];
                foreach ($values as $id => $amount) $out[$upstreamIds[$id] ?? 'db:'.$id] = $amount;
                return $out;
            };
            $formula = self::signature($map((array) $reaction->ingredients),
                $map((array) ($extra['catalysts'] ?? [])), $reaction->product_amount, $extra);
            if ($formula === null) {
                $unique[] = $reaction;
                continue;
            }
            $formulas[$formula] = true;
            // Сохраняем отличающиеся эффекты, приоритеты, условия и метки источников.
            $other = array_diff_key($extra, array_flip(['catalysts', 'minTemp', 'maxTemp', 'mixer', 'products']));
            $key = json_encode(self::canonical([$formula, $reaction->source_fork, $reaction->fork_status ?? [],
                $reaction->fork_notes ?? [], $other]), JSON_THROW_ON_ERROR);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $unique[] = $reaction;
        }
        $showLegacy = $legacy !== [];
        $products = (array) ($legacy['products'] ?? []);
        if ($showLegacy && $product !== null && count($products) === 1 && array_key_exists($product, $products)) {
            $ingredients = $catalysts = [];
            foreach ((array) ($legacy['reactants'] ?? []) as $id => $info) {
                $amount = is_array($info) ? ($info['amount'] ?? null) : $info;
                if (is_array($info) && !empty($info['catalyst'])) $catalysts[$id] = $amount;
                else $ingredients[$id] = $amount;
            }
            $formula = self::signature($ingredients, $catalysts, $products[$product], $legacy);
            if ($formula !== null && isset($formulas[$formula])) $showLegacy = false;
        }
        return ['reactions' => $unique, 'show_legacy' => $showLegacy];
    }
}
