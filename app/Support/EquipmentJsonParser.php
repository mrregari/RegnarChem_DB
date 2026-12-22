<?php

namespace App\Support;

use JsonException;
use RuntimeException;
use UnexpectedValueException;

/**
 * Универсальный разбор JSON-выгрузок экипировки.
 *
 * Поддерживаемые входы:
 * - собственный формат regnarchem-equipment-db;
 * - результат tools/extractors/ss14_equipment_extractor.py;
 * - обычный JSON-массив предметов;
 * - объекты-обёртки items/equipment/prototypes/data/results и подобные;
 * - объект, где ключи верхнего уровня являются prototype_id.
 *
 * На выходе всегда получается единая схема, которую понимает импортёр проекта.
 * Парсер не обращается к БД и не изменяет исходный файл.
 */
final class EquipmentJsonParser
{
    private const COLLECTION_KEYS = [
        'items', 'equipment', 'prototypes', 'entities', 'records',
        'entries', 'results', 'result', 'data', 'payload', 'catalog', 'list',
    ];

    private const ALIASES = [
        'source_fork' => ['source_fork', 'sourceFork', 'fork', 'fork_id', 'forkId', 'source_id', 'sourceId'],
        'source_name' => ['source_name', 'sourceName', 'fork_name', 'forkName'],
        'prototype_id' => ['prototype_id', 'prototypeId', 'proto_id', 'protoId', 'entity_id', 'entityId', 'prototype', 'id'],
        'name' => ['name', 'display_name', 'displayName', 'title', 'label', 'localized_name', 'localizedName'],
        'name_en' => ['name_en', 'nameEn', 'english_name', 'englishName', 'original_name', 'originalName'],
        'description' => ['description', 'desc', 'details', 'text'],
        'lang' => ['lang', 'language', 'locale'],
        'category' => ['category', 'equipment_category', 'equipmentCategory', 'group'],
        'prototype_type' => ['prototype_type', 'prototypeType', 'entity_type', 'entityType', 'kind', 'type'],
        'parent_ids' => ['parent_ids', 'parentIds', 'parents', 'parent', 'extends', 'inheritance'],
        'sprite_path' => ['sprite_path', 'spritePath', 'sprite', 'sprite_id', 'spriteId', 'icon_path', 'iconPath'],
        'slots' => ['slots', 'equipment_slots', 'equipmentSlots', 'clothing_slots', 'clothingSlots'],
        'tags' => ['tags', 'tag', 'categories'],
        'components' => ['components', 'component_data', 'componentData', 'component_json', 'componentJson'],
        'source_file' => ['source_file', 'sourceFile', 'file_path', 'filePath', 'path'],
        'source_url' => ['source_url', 'sourceUrl', 'url'],
    ];

    /**
     * @return array{format:string,schema_version:int,exported_at:string,source:array,count:int,items:array,parser_report:array}
     */
    public function parseFile(string $path, ?string $fallbackFork = null): array
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('JSON-файл не существует или недоступен для чтения: '.$path);
        }

        $contents = file_get_contents($path);
        if ($contents === false || trim($contents) === '') {
            throw new RuntimeException('JSON-файл пуст или не удалось прочитать его содержимое.');
        }

        try {
            $document = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new UnexpectedValueException(
                'Ошибка JSON: '.$exception->getMessage(),
                0,
                $exception
            );
        }

        return $this->parse($document, $fallbackFork);
    }

    /**
     * @param mixed $document Декодированный JSON.
     * @return array{format:string,schema_version:int,exported_at:string,source:array,count:int,items:array,parser_report:array}
     */
    public function parse($document, ?string $fallbackFork = null): array
    {
        if (is_string($document)) {
            $decoded = $this->decodeNestedJson($document);
            if ($decoded !== null) {
                $document = $decoded;
            }
        }

        [$records, $inputFormat] = $this->locateRecords($document);
        $rootFork = $this->detectFork($document);
        if ($rootFork === null && $fallbackFork !== null && trim($fallbackFork) !== '') {
            $rootFork = trim($fallbackFork);
        }

        $source = $this->sourceMetadata($document);
        $items = [];
        $errors = [];
        $warnings = [];
        $seen = [];
        $inputCount = count($records);

        foreach ($records as $key => $record) {
            $index = is_int($key) ? $key + 1 : (string) $key;
            if (!is_array($record)) {
                $errors[] = 'Запись '.$index.': ожидался JSON-объект.';
                continue;
            }

            try {
                $normalized = $this->normalizeRecord($record, $rootFork, is_string($key) ? $key : null, $source);
                $identity = $normalized['source_fork']."\0".$normalized['prototype_id'];

                if (isset($seen[$identity])) {
                    throw new UnexpectedValueException(
                        'повторяется пара source_fork + prototype_id: '.
                        $normalized['source_fork'].' / '.$normalized['prototype_id']
                    );
                }

                $seen[$identity] = true;
                $items[] = $normalized;
            } catch (UnexpectedValueException $exception) {
                $errors[] = 'Запись '.$index.': '.$exception->getMessage();
            }
        }

        if ($items === [] && $errors === []) {
            $errors[] = 'В JSON не найдено ни одной записи экипировки.';
        }

        $forks = array_values(array_unique(array_column($items, 'source_fork')));
        $sourceFork = count($forks) === 1 ? $forks[0] : (count($forks) > 1 ? 'mixed' : ($rootFork ?? 'unknown'));

        if (is_array($document) && isset($document['count']) && is_numeric($document['count']) && (int) $document['count'] !== $inputCount) {
            $warnings[] = 'Заявленное количество записей не совпадает с фактическим размером входного массива.';
        }

        return [
            'format' => 'regnarchem-equipment-db',
            'schema_version' => 1,
            'exported_at' => gmdate('c'),
            'source' => [
                'application' => $source['application'] ?? 'RegnarChem_DB universal JSON parser',
                'fork' => $sourceFork,
            ],
            'count' => count($items),
            'items' => $items,
            'parser_report' => [
                'input_format' => $inputFormat,
                'input_records' => $inputCount,
                'parsed_records' => count($items),
                'skipped_records' => count($errors),
                'errors' => $errors,
                'warnings' => $warnings,
            ],
        ];
    }

    /**
     * Находит массив записей, не заходя внутрь компонентов отдельного предмета.
     *
     * @return array{0:array,1:string}
     */
    private function locateRecords($node, int $depth = 0): array
    {
        if ($depth > 8) {
            throw new UnexpectedValueException('Слишком глубокая вложенность JSON-обёрток.');
        }

        if (is_string($node)) {
            $decoded = $this->decodeNestedJson($node);
            if ($decoded !== null) {
                return $this->locateRecords($decoded, $depth + 1);
            }
        }

        if (!is_array($node)) {
            throw new UnexpectedValueException('Корень JSON должен быть массивом или объектом.');
        }

        if ($node === []) {
            throw new UnexpectedValueException('JSON не содержит записей.');
        }

        if (array_is_list($node)) {
            return [$node, 'plain-list'];
        }

        foreach (self::COLLECTION_KEYS as $collectionKey) {
            $value = $this->findValue($node, [$collectionKey]);
            if ($value === null) {
                continue;
            }

            if (is_string($value)) {
                $value = $this->decodeNestedJson($value);
            }

            if (is_array($value)) {
                try {
                    [$records, $format] = $this->locateRecords($value, $depth + 1);
                    return [$records, $this->formatName($node, $format)];
                } catch (UnexpectedValueException $exception) {
                    // Если это не подходящая обёртка, проверяем следующий известный ключ.
                }
            }
        }

        if ($this->looksLikeRecord($node)) {
            return [[$node], 'single-record'];
        }

        $recordMap = [];
        foreach ($node as $key => $value) {
            if (!is_array($value) || !$this->looksLikeRecord($value)) {
                $recordMap = [];
                break;
            }
            $recordMap[$key] = $value;
        }

        if ($recordMap !== []) {
            return [$recordMap, 'keyed-object'];
        }

        throw new UnexpectedValueException(
            'Не удалось определить список предметов. Ожидался массив или объект с items/equipment/prototypes/data.'
        );
    }

    private function formatName(array $wrapper, string $fallback): string
    {
        if (($wrapper['format'] ?? null) === 'regnarchem-equipment-db') {
            return 'regnarchem-equipment-db';
        }
        if (isset($wrapper['selection_profile']) || isset($wrapper['reports'])) {
            return 'ss14-equipment-extractor';
        }
        return $fallback === 'plain-list' ? 'wrapped-list' : $fallback;
    }

    private function looksLikeRecord(array $record): bool
    {
        return $this->findValue($record, [
            'prototype_id', 'prototypeId', 'proto_id', 'protoId', 'prototype',
            'components', 'name', 'display_name', 'displayName', 'title', 'id',
        ]) !== null;
    }

    private function decodeNestedJson(string $value)
    {
        $value = trim($value);
        if ($value === '' || ($value[0] !== '{' && $value[0] !== '[')) {
            return null;
        }

        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : null;
        } catch (JsonException $exception) {
            return null;
        }
    }

    private function detectFork($document): ?string
    {
        if (!is_array($document)) {
            return null;
        }

        $source = $this->findValue($document, ['source_fork', 'sourceFork', 'fork', 'fork_id', 'forkId']);
        if (is_array($source)) {
            $source = $this->findValue($source, ['fork', 'id', 'slug']);
        }

        if ($source === null) {
            $nestedSource = $this->findValue($document, ['source']);
            if (is_array($nestedSource)) {
                $source = $this->findValue($nestedSource, ['fork', 'source_fork', 'sourceFork', 'id', 'slug']);
            } elseif (is_string($nestedSource)) {
                $source = $nestedSource;
            }
        }

        if ($source === null) {
            foreach (['metadata', 'meta'] as $key) {
                $meta = $this->findValue($document, [$key]);
                if (is_array($meta)) {
                    $source = $this->findValue($meta, ['fork', 'source_fork', 'sourceFork']);
                    if ($source !== null) {
                        break;
                    }
                }
            }
        }

        if (is_string($source) && trim($source) !== '' && !in_array(strtolower(trim($source)), ['all', 'mixed', 'unknown'], true)) {
            return trim($source);
        }

        $reports = $this->findValue($document, ['reports']);
        if (is_array($reports)) {
            $reportedForks = [];
            foreach ($reports as $report) {
                if (is_array($report)) {
                    $fork = $this->findValue($report, ['fork', 'source_fork', 'sourceFork']);
                    if (is_string($fork) && trim($fork) !== '') {
                        $reportedForks[] = trim($fork);
                    }
                }
            }
            $reportedForks = array_values(array_unique($reportedForks));
            if (count($reportedForks) === 1) {
                return $reportedForks[0];
            }
        }

        return null;
    }

    private function sourceMetadata($document): array
    {
        if (!is_array($document)) {
            return [];
        }

        $source = $this->findValue($document, ['source']);
        if (is_array($source)) {
            return [
                'application' => $this->scalarString($this->findValue($source, ['application', 'app'])),
                'source_name' => $this->scalarString($this->findValue($source, ['source_name', 'sourceName', 'fork_name', 'forkName', 'display_name'])),
            ];
        }

        return [
            'application' => $this->scalarString($this->findValue($document, ['application', 'app_name', 'appName'])),
            'source_name' => $this->scalarString($this->findValue($document, ['source_name', 'sourceName', 'fork_name', 'forkName'])),
        ];
    }

    private function normalizeRecord(array $record, ?string $rootFork, ?string $mapKey, array $source): array
    {
        // Некоторые сторонние форматы дополнительно оборачивают предмет в item/prototype/entity.
        foreach (['item', 'prototype', 'entity', 'attributes'] as $wrapper) {
            $nested = $this->findValue($record, [$wrapper]);
            if (is_array($nested) && $this->looksLikeRecord($nested)) {
                $record = array_replace($record, $nested);
                unset($record[$wrapper]);
            }
        }

        $fork = $this->scalarString($this->findValue($record, self::ALIASES['source_fork']));
        $fork = $fork !== '' ? $fork : ($rootFork ?? '');
        if ($fork === '') {
            throw new UnexpectedValueException('не указан source_fork; передай его через --fork=...');
        }

        $prototypeId = $this->scalarString($this->findValue($record, self::ALIASES['prototype_id']));
        if ($prototypeId === '' && $mapKey !== null && !ctype_digit($mapKey)) {
            $prototypeId = trim($mapKey);
        }
        if ($prototypeId === '') {
            throw new UnexpectedValueException('не указан prototype_id/id.');
        }

        $name = $this->scalarString($this->findValue($record, self::ALIASES['name']));
        if ($name === '') {
            $name = $prototypeId;
        }

        $components = $this->normalizeComponents($this->findValue($record, self::ALIASES['components']));
        $slots = $this->normalizeList($this->findValue($record, self::ALIASES['slots']), 'slots');
        if ($slots === [] && isset($components['Clothing']) && is_array($components['Clothing'])) {
            $slots = $this->normalizeList($components['Clothing']['slots'] ?? null, 'slots');
        }

        $spriteValue = $this->findValue($record, self::ALIASES['sprite_path']);
        if (is_array($spriteValue)) {
            $spriteValue = $this->findValue($spriteValue, ['path', 'sprite', 'id', 'uri']);
        }

        $item = [
            'source_fork' => $this->limit($fork, 80),
            'source_name' => $this->optionalString(
                $this->findValue($record, self::ALIASES['source_name']) ?? ($source['source_name'] ?? null),
                255
            ),
            'prototype_id' => $this->limit($prototypeId, 255),
            'name' => $this->limit($name, 255),
            'name_en' => $this->optionalString($this->findValue($record, self::ALIASES['name_en']), 255),
            'description' => $this->optionalString($this->findValue($record, self::ALIASES['description']), null),
            'lang' => $this->optionalString($this->findValue($record, self::ALIASES['lang']), 8),
            'category' => $this->optionalString($this->findValue($record, self::ALIASES['category']), 50) ?: 'equipment',
            'prototype_type' => $this->optionalString($this->findValue($record, self::ALIASES['prototype_type']), 50) ?: 'entity',
            'parent_ids' => $this->normalizeList($this->findValue($record, self::ALIASES['parent_ids']), 'parent_ids'),
            'sprite_path' => $this->optionalString($spriteValue, 500),
            'slots' => $slots,
            'tags' => $this->normalizeList($this->findValue($record, self::ALIASES['tags']), 'tags'),
            'components' => $components,
            'source_file' => $this->optionalString($this->findValue($record, self::ALIASES['source_file']), 500),
            'source_url' => $this->optionalString($this->findValue($record, self::ALIASES['source_url']), null),
        ];

        $id = $this->findValue($record, ['id']);
        if (is_int($id) || (is_string($id) && ctype_digit($id))) {
            $item['id'] = (int) $id;
        }

        $createdAt = $this->findValue($record, ['created_at', 'createdAt']);
        if (is_string($createdAt) && trim($createdAt) !== '') {
            $item['created_at'] = $createdAt;
        }

        return $item;
    }

    private function normalizeComponents($value): array
    {
        if ($value === null) {
            return [];
        }

        if (is_string($value)) {
            $decoded = $this->decodeNestedJson($value);
            if ($decoded === null) {
                throw new UnexpectedValueException('поле components содержит строку, которая не является JSON-объектом.');
            }
            $value = $decoded;
        }

        if (!is_array($value)) {
            throw new UnexpectedValueException('поле components должно быть объектом или массивом.');
        }

        if (!array_is_list($value)) {
            return $value;
        }

        $components = [];
        foreach ($value as $component) {
            if (is_string($component) && trim($component) !== '') {
                $components[trim($component)] = [];
                continue;
            }
            if (!is_array($component)) {
                continue;
            }
            $type = $this->scalarString($this->findValue($component, ['type', 'component', 'name']));
            if ($type === '') {
                continue;
            }
            $data = $this->findValue($component, ['data', 'values', 'properties', 'fields']);
            if (!is_array($data)) {
                $data = $component;
                foreach (['type', 'component', 'name'] as $marker) {
                    unset($data[$marker]);
                }
            }
            $components[$type] = $data;
        }

        return $components;
    }

    private function normalizeList($value, string $field): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_string($value)) {
            $decoded = $this->decodeNestedJson($value);
            if ($decoded !== null) {
                $value = $decoded;
            } elseif ($field !== 'components') {
                $value = preg_split('/[,;|]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            } else {
                throw new UnexpectedValueException('поле '.$field.' содержит некорректный JSON.');
            }
        }

        if (!is_array($value)) {
            if (is_scalar($value)) {
                $value = [$value];
            } else {
                throw new UnexpectedValueException('поле '.$field.' имеет неподдерживаемый тип.');
            }
        }

        if (!array_is_list($value)) {
            $normalized = [];
            foreach ($value as $key => $entry) {
                if (is_scalar($entry) && in_array($entry, [true, 1, '1'], true)) {
                    $normalized[] = (string) $key;
                } elseif (is_scalar($entry) && !in_array($entry, [false, 0, '0', ''], true)) {
                    $normalized[] = (string) $entry;
                }
            }
            $value = $normalized;
        }

        $result = [];
        foreach ($value as $entry) {
            if (is_scalar($entry)) {
                $text = trim((string) $entry);
                if ($text !== '') {
                    $result[] = $text;
                }
            } elseif (is_array($entry)) {
                $text = $this->scalarString($this->findValue($entry, ['id', 'prototype_id', 'prototypeId', 'name', 'value']));
                if ($text !== '') {
                    $result[] = $text;
                }
            }
        }

        return array_values(array_unique($result));
    }

    private function findValue(array $data, array $aliases)
    {
        $wanted = [];
        foreach ($aliases as $alias) {
            $wanted[$this->normalizeKey($alias)] = true;
        }

        foreach ($aliases as $alias) {
            $normalizedAlias = $this->normalizeKey($alias);
            foreach ($data as $key => $value) {
                if ($this->normalizeKey((string) $key) === $normalizedAlias && $value !== null) {
                    return $value;
                }
            }
        }

        return null;
    }

    private function normalizeKey(string $key): string
    {
        return strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $key));
    }

    private function scalarString($value): string
    {
        if (is_string($value)) {
            return trim($value);
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        return '';
    }

    private function optionalString($value, ?int $maxLength): ?string
    {
        $text = $this->scalarString($value);
        if ($text === '') {
            return null;
        }

        return $maxLength === null ? $text : $this->limit($text, $maxLength);
    }

    private function limit(string $value, int $maxLength): string
    {
        return mb_substr(trim($value), 0, $maxLength);
    }
}
