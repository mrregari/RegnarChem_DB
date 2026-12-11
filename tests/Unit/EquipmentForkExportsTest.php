<?php

namespace Tests\Unit;

use App\Support\EquipmentForkExports;
use PHPUnit\Framework\TestCase;

class EquipmentForkExportsTest extends TestCase
{
    private function fixture(): array
    {
        return [
            'selection_profile' => 'functional_equipment_v2',
            'items' => [['source_fork' => 'vanilla', 'prototype_id' => 'Fixture', 'name' => 'Предмет', 'category' => 'tool']],
            'reports' => [['fork' => 'vanilla', 'repo' => 'test/game', 'branch' => 'master', 'files' => 1, 'items' => 1, 'failed_files' => 0, 'truncated' => false]],
        ];
    }

    public function test_one_fork_does_not_require_other_reports(): void
    {
        $data = $this->fixture();
        $this->assertTrue(EquipmentForkExports::inspect($data, 'vanilla')['complete']);
        $this->assertFalse(EquipmentForkExports::inspect($data, 'child')['complete']);
        $data['items'][0]['source_fork'] = 'child';
        $this->assertFalse(EquipmentForkExports::belongsTo($data, 'vanilla'));
        $this->assertFalse(EquipmentForkExports::inspect($data, 'vanilla')['complete']);
    }

    public function test_verified_empty_selection_is_allowed_but_missing_data_is_not(): void
    {
        $data = $this->fixture();
        $data['items'] = [];
        $data['reports'][0]['items'] = 0;
        $this->assertTrue(EquipmentForkExports::inspect($data, 'vanilla')['complete']);
        $data['reports'][0]['files'] = 0;
        $this->assertFalse(EquipmentForkExports::inspect($data, 'vanilla')['complete']);
        unset($data['items']);
        $this->assertFalse(EquipmentForkExports::inspect($data, 'vanilla')['complete']);
    }

    public function test_resume_requires_fresh_complete_matching_source_and_profile(): void
    {
        $data = $this->fixture();
        $source = ['repo' => 'test/game', 'branch' => 'master'];
        $now = 2000000;
        $this->assertTrue(EquipmentForkExports::canResume($data, 'vanilla', $source, $now - 100, 1, $now));
        $this->assertFalse(EquipmentForkExports::canResume($data, 'vanilla', $source, $now - 86401, 1, $now));
        $this->assertFalse(EquipmentForkExports::canResume($data, 'vanilla', ['repo' => 'test/game', 'branch' => 'changed'], $now, 1, $now));
        $data['reports'][0]['failed_files'] = 1;
        $this->assertFalse(EquipmentForkExports::canResume($data, 'vanilla', $source, $now, 1, $now));
        $data['reports'][0]['failed_files'] = 0;
        $data['selection_profile'] = 'old';
        $this->assertFalse(EquipmentForkExports::canResume($data, 'vanilla', $source, $now, 1, $now));
    }
}
