<?php

namespace App\Support;

/** Хранит и проверяет отдельные выгрузки экипировки, не объединяя их в памяти. */
final class EquipmentForkExports
{
    public static function directory(): string
    {
        return storage_path('app/equipment-forks');
    }

    public static function path(string $fork): string
    {
        if (!preg_match('/\A[a-zA-Z0-9_-]+\z/', $fork)) {
            throw new \InvalidArgumentException('Некорректный ID форка.');
        }
        return self::directory().'/'.$fork.'.json';
    }

    public static function hasExports(): bool
    {
        return (glob(self::directory().'/*.json') ?: []) !== [];
    }

    public static function read(string $path): ?array
    {
        if (!is_file($path) || !is_readable($path)) return null;
        $raw = file_get_contents($path);
        if ($raw === false) return null;
        $data = json_decode($raw, true);
        return is_array($data) ? $data : null;
    }

    /** Нельзя импортировать чужие прототипы под видом выгрузки одного форка. */
    public static function belongsTo(array $data, string $fork): bool
    {
        $reports = $data['reports'] ?? null;
        if (!is_array($reports) || count($reports) !== 1 || ($reports[0]['fork'] ?? null) !== $fork) return false;
        if (!is_array($data['items'] ?? null) || !array_is_list($data['items'])) return false;
        foreach ($data['items'] as $item) {
            if (!is_array($item) || ($item['source_fork'] ?? null) !== $fork) return false;
        }
        return true;
    }

    public static function inspect(array $data, string $fork): array
    {
        $report = EquipmentImportReport::inspect($data, [$fork], true);
        if (!self::belongsTo($data, $fork)) {
            $report['issues'][] = $fork.': выгрузка содержит посторонний источник или неверный отчёт';
            $report['complete'] = false;
        }
        return $report;
    }

    public static function canResume(array $data, string $fork, array $source, int $timestamp, int $maxAgeDays, ?int $now = null): bool
    {
        $now ??= time();
        if ($timestamp <= 0 || $timestamp > $now || $now - $timestamp > max(0, $maxAgeDays) * 86400) return false;
        if (($data['selection_profile'] ?? null) !== 'functional_equipment_v2') return false;
        if (($data['reports'][0]['repo'] ?? null) !== ($source['repo'] ?? null)
            || ($data['reports'][0]['branch'] ?? null) !== (($source['branch'] ?? null) ?: 'master')) return false;
        return self::inspect($data, $fork)['complete'];
    }

    /** Суммируем небольшие отчёты, освобождая содержимое каждого JSON перед следующим. */
    public static function auditDirectory(array $forks): array
    {
        $result = ['items' => 0, 'invalid' => 0, 'duplicates' => 0, 'sources' => [], 'categories' => [], 'issues' => [], 'complete' => $forks !== []];
        foreach ($forks as $fork) {
            $data = self::read(self::path($fork));
            if ($data === null) {
                $result['issues'][] = $fork.': нет проверяемой выгрузки';
                $result['complete'] = false;
                continue;
            }
            $report = self::inspect($data, $fork);
            unset($data);
            foreach (['items', 'invalid', 'duplicates'] as $key) $result[$key] += $report[$key];
            $result['sources'][$fork] = $report['sources'][$fork] ?? 0;
            foreach ($report['categories'] as $category => $count) {
                $result['categories'][$category] = ($result['categories'][$category] ?? 0) + $count;
            }
            $result['issues'] = array_merge($result['issues'], $report['issues']);
            $result['complete'] = $result['complete'] && $report['complete'];
        }
        ksort($result['sources']);
        ksort($result['categories']);
        return $result;
    }
}
