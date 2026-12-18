<?php

namespace Tests\Unit;

use App\Support\EquipmentCompactor;
use App\Support\EquipmentDeduplicator;
use PHPUnit\Framework\TestCase;

class EquipmentCompactorTest extends TestCase
{
    private function item(array $over = []): array
    {
        return array_replace([
            'source_fork' => 'vanilla', 'prototype_id' => 'Helm', 'name' => 'охранный шлем', 'name_en' => 'security helmet',
            'description' => 'Описание', 'category' => 'armor_head', 'slots' => ['head'], 'tags' => ['b', 'a'],
            'components' => [
                'Item' => ['size' => 'Small', 'soundPickup' => ['path' => '/x.ogg']],
                'Sprite' => ['sprite' => 'A.rsi', 'offset' => '0,1', 'layers' => [['state' => 'icon', 'color' => '#fff']]],
                'Appearance' => ['visuals' => ['x' => 1]],
            ],
        ], $over);
    }

    public function test_only_displayed_components_and_fields_survive(): void
    {
        $c = EquipmentCompactor::components($this->item()['components']);
        $this->assertSame(['Item', 'Sprite'], array_keys($c));
        $this->assertSame(['size' => 'Small'], $c['Item']);
        $this->assertSame(['sprite' => 'A.rsi', 'layers' => [['state' => 'icon']]], $c['Sprite']);
        $this->assertSame($c, EquipmentCompactor::components($c), 'сжатие идемпотентно');
    }

    public function test_hash_ignores_file_location_and_key_order_but_sees_changes(): void
    {
        $a = EquipmentCompactor::prepare($this->item());
        $b = EquipmentCompactor::prepare($this->item(['source_fork' => 'goob', 'source_file' => 'other.yml', 'tags' => ['a', 'b']]));
        $this->assertSame($a['content_hash'], $b['content_hash']);
        $c = EquipmentCompactor::prepare($this->item(['name' => 'другой шлем']));
        $d = EquipmentCompactor::prepare($this->item(['components' => ['Item' => ['size' => 'Large']]]));
        $this->assertNotSame($a['content_hash'], $c['content_hash']);
        $this->assertNotSame($a['content_hash'], $d['content_hash']);
    }

    public function test_duplicate_requires_known_equal_hashes(): void
    {
        $this->assertTrue(EquipmentDeduplicator::isDuplicate('x', ['id' => 1, 'hash' => 'x']));
        $this->assertFalse(EquipmentDeduplicator::isDuplicate('x', ['id' => 1, 'hash' => 'y']));
        $this->assertFalse(EquipmentDeduplicator::isDuplicate('x', ['id' => 1, 'hash' => null]));
        $this->assertFalse(EquipmentDeduplicator::isDuplicate(null, null));
    }
}
