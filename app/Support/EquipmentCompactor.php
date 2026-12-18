<?php

namespace App\Support;

/**
 * Сжатие и «отпечаток» записи экипировки.
 *
 * Зачем: раньше в БД лежал полностью развёрнутый (с учётом наследования) YAML каждого
 * прототипа в каждом форке. Один и тот же предмет в 20 форках = 20 копий десятков
 * компонентов, из которых сайт показывает единицы. Теперь:
 *  - components режется по белому списку config/equipment-components.json;
 *  - по нормализованному содержимому считается content_hash, по которому находятся
 *    дубликаты между форками (см. EquipmentDeduplicator).
 *
 * Правила общие с Python-экстрактором (тот же JSON), поэтому сжатие идемпотентно:
 * повторный прогон уже сжатых данных ничего не меняет.
 */
final class EquipmentCompactor
{
    private static ?array $rules = null;

    public static function rules(): array
    {
        if (self::$rules !== null) return self::$rules;
        $path = dirname(__DIR__, 2).'/config/equipment-components.json';
        $raw = is_file($path) ? file_get_contents($path) : false;
        $rules = $raw === false ? null : json_decode($raw, true);
        if (!is_array($rules) || !is_array($rules['components'] ?? null)) {
            throw new \RuntimeException('Не удалось прочитать config/equipment-components.json');
        }
        return self::$rules = $rules + ['layer_keys' => [], 'drop_keys' => [], 'drop_key_patterns' => [],
            'max_depth' => 6, 'max_list' => 24, 'max_string' => 300];
    }

    /** Для тестов: подменить или сбросить правила. */
    public static function useRules(?array $rules): void
    {
        self::$rules = $rules;
    }

    /** Оставляет только нужные компоненты и нужные поля внутри них. */
    public static function components(mixed $components): array
    {
        if (!is_array($components)) return [];
        $rules = self::rules();
        $result = [];
        foreach ($rules['components'] as $name => $spec) {
            if (!isset($components[$name]) || !is_array($components[$name])) continue;
            $data = $components[$name];
            $only = is_array($spec) ? ($spec['only'] ?? null) : null;
            if (is_array($only)) {
                $data = array_intersect_key($data, array_flip($only));
            }
            if (isset($data['layers']) && is_array($data['layers'])) {
                $data['layers'] = self::layers($data['layers'], $rules['layer_keys']);
            }
            $pruned = self::prune($data, $rules, 0);
            // Пустой компонент (маркер вроде Item без полей) тоже сохраняется: он подтверждает роль предмета.
            $result[$name] = is_array($pruned) ? $pruned : [];
        }
        return $result;
    }

    private static function layers(array $layers, array $keep): array
    {
        $out = [];
        foreach ($layers as $layer) {
            if (!is_array($layer)) continue;
            $slim = array_intersect_key($layer, array_flip($keep));
            if ($slim !== []) $out[] = $slim;
        }
        return $out;
    }

    private static function dropKey(string $key, array $rules): bool
    {
        if (in_array($key, $rules['drop_keys'], true)) return true;
        foreach ($rules['drop_key_patterns'] as $pattern) {
            if (@preg_match('/'.str_replace('/', '\/', $pattern).'/i', $key) === 1) return true;
        }
        return false;
    }

    private static function prune(mixed $value, array $rules, int $depth): mixed
    {
        if (is_string($value)) return mb_substr($value, 0, (int) $rules['max_string']);
        if (!is_array($value)) return $value;
        if ($depth >= (int) $rules['max_depth']) return [];
        if (array_is_list($value)) {
            $out = [];
            foreach (array_slice($value, 0, (int) $rules['max_list']) as $child) {
                $out[] = self::prune($child, $rules, $depth + 1);
            }
            return $out;
        }
        $out = [];
        foreach ($value as $key => $child) {
            if (self::dropKey((string) $key, $rules)) continue;
            $out[$key] = self::prune($child, $rules, $depth + 1);
        }
        return $out;
    }

    /** Рекурсивная сортировка ключей: порядок полей в YAML не должен менять хеш. */
    private static function canonical(mixed $value): mixed
    {
        if (!is_array($value)) return $value;
        if (array_is_list($value)) return array_map([self::class, 'canonical'], $value);
        ksort($value);
        foreach ($value as $key => $child) $value[$key] = self::canonical($child);
        return $value;
    }

    /**
     * Приводит запись к виду, в котором она хранится в БД, и считает content_hash.
     * В хеш входит всё, что видит пользователь; путь файла и URL — нет: перенос
     * файла внутри форка не делает предмет «изменённым».
     */
    public static function prepare(array $item): array
    {
        $item['components'] = self::components($item['components'] ?? []);
        foreach (['parent_ids', 'slots', 'tags'] as $field) {
            $item[$field] = array_values(array_unique(array_map('strval', (array) ($item[$field] ?? []))));
        }
        sort($item['slots']);
        sort($item['tags']);
        $item['content_hash'] = self::hash($item);
        return $item;
    }

    public static function hash(array $item): string
    {
        $parts = [
            'name' => (string) ($item['name'] ?? ''),
            'name_en' => (string) ($item['name_en'] ?? ''),
            'description' => (string) ($item['description'] ?? ''),
            'category' => (string) ($item['category'] ?? 'equipment'),
            'sprite_path' => (string) ($item['sprite_path'] ?? ''),
            'slots' => array_values((array) ($item['slots'] ?? [])),
            'tags' => array_values((array) ($item['tags'] ?? [])),
            'components' => self::canonical($item['components'] ?? []),
        ];
        return sha1(json_encode($parts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR));
    }
}
