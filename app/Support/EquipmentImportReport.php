<?php

namespace App\Support;

/** Проверка сохранённой выгрузки экипировки SS14 без изменения данных. */
final class EquipmentImportReport
{
    public static function inspect(array $data, array $expectedForks, bool $allowEmpty = false): array
    {
        $counts = $categories = $seen = $reports = [];
        $invalid = $duplicates = 0;
        $issues = [];
        if (!is_array($data['items'] ?? null) || (!$allowEmpty && $data['items'] === [])) {
            $issues[] = 'No equipment items in the export';
        }
        foreach ((array) ($data['items'] ?? []) as $item) {
            if (!self::validItem($item)) {
                $invalid++;
                continue;
            }
            $fork = $item['source_fork'];
            $id = $item['prototype_id'];
            if (isset($seen[$fork][$id])) {
                $duplicates++;
                continue;
            }
            $seen[$fork][$id] = true;
            $counts[$fork] = ($counts[$fork] ?? 0) + 1;
            $category = $item['category'] ?? 'equipment';
            $categories[$category] = ($categories[$category] ?? 0) + 1;
        }
        if ($invalid) $issues[] = "Invalid item records: {$invalid}";
        if ($duplicates) $issues[] = "Repeated fork/prototype identities: {$duplicates}";
        foreach ((array) ($data['reports'] ?? []) as $report) {
            if (!is_array($report) || !is_string($report['fork'] ?? null) || $report['fork'] === '') {
                $issues[] = 'Invalid fork report';
                continue;
            }
            $fork = $report['fork'];
            if (isset($reports[$fork])) $issues[] = "{$fork}: repeated report";
            $reports[$fork] = true;
            if (!empty($report['error'])) $issues[] = "{$fork}: scan error";
            if (!empty($report['truncated'])) $issues[] = "{$fork}: truncated scan";
            if (!array_key_exists('failed_files', $report) || !is_int($report['failed_files']) || $report['failed_files'] !== 0) {
                $issues[] = "{$fork}: failed or unverified file reads";
            }
            if (!is_int($report['files'] ?? null) || $report['files'] <= 0) $issues[] = "{$fork}: no verified source files";
            if (!is_int($report['items'] ?? null) || $report['items'] !== ($counts[$fork] ?? 0)) $issues[] = "{$fork}: reported item count differs from export";
        }
        foreach ($expectedForks as $fork) {
            if (!isset($reports[$fork])) $issues[] = "{$fork}: missing scan report";
        }
        foreach (array_keys($counts) as $fork) {
            if (!isset($reports[$fork])) $issues[] = "{$fork}: exported items without scan report";
        }
        ksort($counts);
        ksort($categories);
        return ['items' => array_sum($counts), 'invalid' => $invalid, 'duplicates' => $duplicates,
            'sources' => $counts, 'categories' => $categories, 'issues' => array_values(array_unique($issues)),
            'complete' => $issues === []];
    }

    public static function validItem(mixed $item): bool
    {
        if (!is_array($item)) return false;
        foreach (['source_fork' => 80, 'prototype_id' => 255, 'name' => 255, 'category' => 50] as $key => $limit) {
            $value = $item[$key] ?? ($key === 'category' ? 'equipment' : null);
            if (!is_string($value) || trim($value) === '' || mb_strlen($value) > $limit) return false;
        }
        foreach (['source_name' => 255, 'name_en' => 255, 'lang' => 8, 'prototype_type' => 50, 'sprite_path' => 500, 'source_file' => 500] as $key => $limit) {
            if (isset($item[$key]) && (!is_string($item[$key]) || mb_strlen($item[$key]) > $limit)) return false;
        }
        if (isset($item['source_url']) && (!is_string($item['source_url']) || !str_starts_with($item['source_url'], 'https://raw.githubusercontent.com/'))) return false;
        foreach (['parent_ids', 'slots', 'tags', 'components'] as $key) {
            if (isset($item[$key]) && !is_array($item[$key])) return false;
        }
        return true;
    }
}
