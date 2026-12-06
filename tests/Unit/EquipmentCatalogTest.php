<?php

namespace Tests\Unit;

use App\Support\EquipmentCatalog;
use App\Support\EquipmentImportReport;
use PHPUnit\Framework\TestCase;

class EquipmentCatalogTest extends TestCase
{
    public function test_lineage_and_unknown_source_are_consistent(): void
    {
        $registry = ['vanilla' => [], 'parent' => [], 'child' => ['parent_fork' => 'parent']];
        $this->assertSame(['child', 'parent', 'vanilla'], EquipmentCatalog::forks('child', $registry));
        $this->assertSame(['local'], EquipmentCatalog::forks('local', $registry));
        $this->assertSame(['vanilla'], EquipmentCatalog::forks('vanilla', $registry));
        $this->assertNull(EquipmentCatalog::forks('all', $registry));
        $this->assertNull(EquipmentCatalog::forks(null, $registry));
    }

    public function test_lineage_cycle_and_literal_search(): void
    {
        $this->assertSame(['a', 'b', 'vanilla'], EquipmentCatalog::forks('a', ['a' => ['parent_fork' => 'b'], 'b' => ['parent_fork' => 'a']]));
        $this->assertSame('%A!_!%!!%', EquipmentCatalog::pattern(' A_%! '));
    }

    private function fixture(): array
    {
        return [
            'items' => [['source_fork' => 'vanilla', 'prototype_id' => 'Coat', 'name' => str_repeat('а', 255), 'category' => 'armor_outer', 'components' => []]],
            'reports' => [
                ['fork' => 'vanilla', 'files' => 2, 'items' => 1, 'failed_files' => 0, 'truncated' => false],
                ['fork' => 'child', 'files' => 1, 'items' => 0, 'failed_files' => 0, 'truncated' => false],
            ],
        ];
    }

    public function test_complete_export_and_unicode_name(): void
    {
        $report = EquipmentImportReport::inspect($this->fixture(), ['vanilla', 'child']);
        $this->assertTrue($report['complete']);
        $this->assertSame(1, $report['items']);
        $this->assertSame(['armor_outer' => 1], $report['categories']);
        $this->assertSame(['vanilla' => 1], $report['sources']);
    }

    public function test_partial_reports_and_bad_identities_are_not_complete(): void
    {
        $data = $this->fixture();
        $data['items'][] = $data['items'][0];
        $data['items'][] = array_replace($data['items'][0], ['prototype_id' => str_repeat('x', 256)]);
        $data['reports'][0]['failed_files'] = 1;
        $data['reports'][0]['truncated'] = true;
        $data['reports'][0]['items'] = 3;
        array_pop($data['reports']);
        $report = EquipmentImportReport::inspect($data, ['vanilla', 'child']);
        $this->assertFalse($report['complete']);
        $this->assertSame(1, $report['duplicates']);
        $this->assertSame(1, $report['invalid']);
        $this->assertContains('child: missing scan report', $report['issues']);
        $this->assertContains('vanilla: truncated scan', $report['issues']);
        $this->assertContains('vanilla: failed or unverified file reads', $report['issues']);
        $this->assertContains('vanilla: reported item count differs from export', $report['issues']);
    }

    public function test_missing_reports_and_wrong_data_types_are_rejected(): void
    {
        $this->assertFalse(EquipmentImportReport::inspect(['items' => []], ['vanilla'])['complete']);
        $item = $this->fixture()['items'][0];
        $this->assertFalse(EquipmentImportReport::validItem(array_replace($item, ['components' => 'broken'])));
        $this->assertFalse(EquipmentImportReport::validItem(array_replace($item, ['name' => ''])));
        $this->assertFalse(EquipmentImportReport::validItem(array_replace($item, ['source_url' => 'javascript:alert(1)'])));
    }
}
