<?php

namespace App\Support;

use App\Models\Reagent;

/** Правила каталога на основе импортированных игровых метаданных SS14, без записи в БД. */
final class ReagentCatalog
{
    private const EFFECT_LABELS = [
        'healing' => 'Лечение (любое)',
        'heals:brute' => 'Лечение группы Brute',
        'heals:burn' => 'Лечение ожогов',
        'heals:poison' => 'Лечение токсического урона',
        'heals:airloss' => 'Восстановление дыхания',
        'damage' => 'Нанесение игрового урона',
        'nutrition' => 'Насыщение / утоление жажды',
        'plant' => 'Воздействие на растения',
        'temperature' => 'Изменение температуры',
    ];

    private const MEDICAL_PRIORITY = ['CMMeralyne', 'Bicaridine', 'Dermaline', 'Kelotane'];

    public static function effectLabels(): array
    {
        return self::EFFECT_LABELS;
    }

    private static function hasText(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }

    private static function extra(Reagent $reagent): array
    {
        return is_array($reagent->extra_data) ? $reagent->extra_data : [];
    }

    private static function mechanics(Reagent $reagent): array
    {
        $lines = (array) (self::extra($reagent)['verifiedMechanics'] ?? []);
        foreach (preg_split('/\s*(?:;|·|•|\R)\s*/u', (string) $reagent->effects) ?: [] as $line) {
            $lines[] = $line;
        }
        $result = [];
        foreach ($lines as $line) {
            if (is_array($line)) {
                $line = $line['summary'] ?? $line['description'] ?? $line['text'] ?? null;
            }
            if (! self::hasText($line)) {
                continue;
            }
            $body = trim((string) preg_replace('/^\[[^\]]+\]\s*/u', '', trim($line)));
            if ($body !== '' && ! preg_match('/^(?:Effect|Эффект)\s*:?$/iu', $body)) {
                $result[] = $body;
            }
        }
        return $result;
    }

    /** Точные импортированные теги и распознавание подтверждённых описаний эффектов. */
    public static function effects(Reagent $reagent): array
    {
        $extra = self::extra($reagent);
        $keys = [];
        foreach ((array) ($extra['effectTags'] ?? []) as $tag) {
            if (self::hasText($tag)) {
                $keys[strtolower(trim($tag))] = true;
            }
        }
        foreach (self::mechanics($reagent) as $line) {
            // Условия могут упоминать другие реагенты и не должны считаться эффектами.
            $line = trim((string) preg_replace('/\s*\(if\b.*$/iu', '', $line));
            $line = trim((string) preg_replace('/\s*@\s*[0-9.]+\s*%\s*$/u', '', $line));
            if (preg_match('/^(?:(?:Deals|Heals)\s+[A-Za-z]+\s+-?\d+(?:\.\d+)?(?:\s*\(even\))?\s*)+$/uD', $line)) {
                preg_match_all('/(Deals|Heals)\s+([A-Za-z]+)\s+(-?\d+(?:\.\d+)?)/u', $line, $matches, PREG_SET_ORDER);
                foreach ($matches as $match) {
                    if ((float) $match[3] > 0) {
                        $keys[strtolower($match[1].':'.$match[2])] = true;
                    }
                }
            }
            $name = strtolower(trim((string) preg_replace('/^Effect:\s*/i', '', $line)));
            if (in_array($name, ['cures disease', 'curezombieinfection', 'regenerateorgan'], true)) {
                $keys['cure'] = true;
            } elseif ($name === 'oxygenates blood') {
                $keys['heals:airloss'] = true;
            } elseif ($name === 'satiate') {
                $keys['hunger'] = true;
            } elseif (preg_match('/^Temp\s+-?\d+(?:\.\d+)?$/iD', $line)) {
                $keys['temperature'] = true;
            }
        }
        foreach (array_keys($keys) as $key) {
            if (preg_match('/^heals:[a-z][a-z0-9_]*$/D', $key) || $key === 'cure') {
                $keys['healing'] = true;
            } elseif (preg_match('/^deals:[a-z][a-z0-9_]*$/D', $key)) {
                $keys['damage'] = true;
            } elseif (in_array($key, ['hunger', 'thirst'], true)) {
                $keys['nutrition'] = true;
            }
        }
        foreach ((array) ($extra['plantEffects'] ?? []) as $effect) {
            if (self::hasText($effect) || (is_array($effect) && $effect !== [])) {
                $keys['plant'] = true;
                break;
            }
        }
        return $keys;
    }

    /** Буквальный поиск текста независимо от правил сравнения строк в СУБД. */
    public static function matchesSearch(Reagent $reagent, string $query): bool
    {
        $query = trim($query);
        if ($query === '') {
            return true;
        }
        $extra = self::extra($reagent);
        foreach ([$reagent->name, $reagent->description, $reagent->effects, $reagent->upstream_id, $extra['name'] ?? null, $extra['nameRu'] ?? null] as $value) {
            if (is_string($value) && preg_match('/'.preg_quote($query, '/').'/iu', $value) === 1) {
                return true;
            }
        }
        return false;
    }

    /** Подтверждённое лечение имеет приоритет; одной категории источника недостаточно. */
    public static function priority(Reagent $reagent, array $purposes, array $effects): int
    {
        if (isset($effects['healing'])) {
            return in_array($reagent->upstream_id, self::MEDICAL_PRIORITY, true) ? 0 : 1;
        }
        return isset($purposes['medicine']) ? 2 : 3;
    }

    /** Однократная индексация связей опубликованных реакций и катализаторов без запросов к БД. */
    public static function reactionIndex(iterable $reactions, ?array $visibleIds = null, ?string $source = null): array
    {
        $index = ['used' => [], 'products' => [], 'visible' => [], 'changes' => []];
        foreach ($reactions as $reaction) {
            if ($reaction->status !== 'published') {
                continue;
            }
            $product = (int) $reaction->result_reagent_id;
            $index['products'][$product] = true;
            $extra = is_array($reaction->extra_data) ? $reaction->extra_data : [];
            foreach (array_merge(array_keys((array) $reaction->ingredients), array_keys((array) ($extra['catalysts'] ?? []))) as $id) {
                if (is_numeric($id) && (int) $id > 0) {
                    $index['used'][(int) $id] = true;
                }
            }
            $statuses = (array) $reaction->fork_status;
            if (($visibleIds === null || isset($visibleIds[$reaction->id])) && (! $source || ($statuses[$source] ?? null) !== 'blocked')) {
                $index['visible'][$product] = ($index['visible'][$product] ?? 0) + 1;
            }
            foreach ($statuses as $fork => $state) {
                if (is_string($fork) && in_array($state, ['modified', 'blocked'], true)) {
                    $index['changes'][$product][$fork][$state === 'modified' ? 'recipe_modified' : 'recipe_blocked'] = true;
                }
            }
        }
        return $index;
    }

    /** Скрываем только записи без описания, эффектов и известного применения. */
    public static function useful(Reagent $reagent, array $index, ?array $effects = null): bool
    {
        $extra = self::extra($reagent);
        return self::hasText($reagent->description)
            || self::mechanics($reagent) !== []
            || ($effects ?? self::effects($reagent)) !== []
            || ! empty($reagent->recipe_data)
            || ! empty($extra['obtainSources'])
            || ($extra['isBase'] ?? false) === true
            || ($extra['isDispenser'] ?? false) === true
            || isset($index['used'][$reagent->id]) || isset($index['products'][$reagent->id]);
    }

    /** Аннотации описывают отличия из выгрузки, а не восстановленные версии форков. */
    public static function forkChanges(Reagent $reagent, array $index, ?string $source = null): array
    {
        $changes = $index['changes'][$reagent->id] ?? [];
        foreach ((array) $reagent->fork_status as $fork => $state) {
            if (is_string($fork) && in_array($state, ['modified', 'blocked'], true)) {
                $changes[$fork][$state === 'modified' ? 'reagent_modified' : 'reagent_blocked'] = true;
            }
        }
        if ($source && $source !== 'all') {
            $changes = array_intersect_key($changes, [$source => true]);
        }
        ksort($changes);
        return $changes;
    }

    public static function ownOrModified(Reagent $reagent, array $index, string $source): bool
    {
        $changes = self::forkChanges($reagent, $index, $source)[$source] ?? [];
        return $reagent->source_fork === $source || isset($changes['reagent_modified']) || isset($changes['recipe_modified']);
    }

    public static function recipeLabel(Reagent $reagent, array $index): string
    {
        $count = $index['visible'][$reagent->id] ?? 0;
        if ($count > 0) {
            return 'Записей рецептов: '.$count;
        }
        if (! empty($reagent->recipe_data)) {
            return 'Рецепт в исходном экспорте';
        }
        return 'Рецепт для выбранного источника не найден';
    }
}
