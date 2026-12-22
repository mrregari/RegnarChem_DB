<?php

namespace Tests\Unit;

use App\Support\EquipmentJsonParser;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class EquipmentJsonParserTest extends TestCase
{
    private EquipmentJsonParser $parser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new EquipmentJsonParser();
    }

    public function test_project_export_format_preserves_prototype_id_instead_of_database_id(): void
    {
        $result = $this->parser->parse([
            'format' => 'regnarchem-equipment-db',
            'schema_version' => 1,
            'count' => 1,
            'source' => ['application' => 'RegnarChem_DB', 'fork' => 'vanilla'],
            'items' => [[
                'id' => 42,
                'source_fork' => 'vanilla',
                'prototype_id' => 'ClothingUniformJumpsuit',
                'name' => 'Комбинезон',
                'components' => ['Clothing' => ['slots' => ['jumpsuit']]],
            ]],
        ]);

        $this->assertSame('regnarchem-equipment-db', $result['parser_report']['input_format']);
        $this->assertSame(1, $result['count']);
        $this->assertSame('ClothingUniformJumpsuit', $result['items'][0]['prototype_id']);
        $this->assertSame(42, $result['items'][0]['id']);
    }

    public function test_ss14_extractor_payload_infers_single_fork_from_report(): void
    {
        $result = $this->parser->parse([
            'schema_version' => 1,
            'selection_profile' => 'functional_equipment_v2',
            'reports' => [[
                'fork' => 'vanilla',
                'files' => 3,
                'items' => 1,
                'failed_files' => 0,
            ]],
            'items' => [[
                'prototype_id' => 'ToolWelder',
                'name' => 'Сварочный аппарат',
                'components' => ['Item' => ['size' => 'Small']],
            ]],
        ]);

        $this->assertSame('ss14-equipment-extractor', $result['parser_report']['input_format']);
        $this->assertSame('vanilla', $result['items'][0]['source_fork']);
        $this->assertSame('Сварочный аппарат', $result['items'][0]['name']);
    }

    public function test_plain_list_supports_camel_case_aliases_and_json_encoded_fields(): void
    {
        $result = $this->parser->parse([
            [
                'sourceFork' => 'goob',
                'prototypeId' => 'ClothingHeadHelmet',
                'displayName' => 'Шлем',
                'englishName' => 'Helmet',
                'parents' => 'BaseHelmet, BaseArmor',
                'slots' => 'head;eyes',
                'tags' => ['Armor', 'Security'],
                'components' => '{"Item":{"size":"Small"},"Clothing":{"slots":["head"]}}',
                'spritePath' => ['path' => 'Objects/Clothing/helmet.rsi'],
            ],
        ]);

        $item = $result['items'][0];
        $this->assertSame('goob', $item['source_fork']);
        $this->assertSame('ClothingHeadHelmet', $item['prototype_id']);
        $this->assertSame('Helmet', $item['name_en']);
        $this->assertSame(['BaseHelmet', 'BaseArmor'], $item['parent_ids']);
        $this->assertSame(['head', 'eyes'], $item['slots']);
        $this->assertSame('Objects/Clothing/helmet.rsi', $item['sprite_path']);
        $this->assertArrayHasKey('Clothing', $item['components']);
    }

    public function test_keyed_object_uses_key_as_prototype_id_when_needed(): void
    {
        $result = $this->parser->parse([
            'equipment' => [
                'WeaponDisabler' => ['name' => 'Дизейблер', 'category' => 'weapon'],
            ],
        ], 'vanilla');

        $this->assertSame('WeaponDisabler', $result['items'][0]['prototype_id']);
        $this->assertSame('vanilla', $result['items'][0]['source_fork']);
    }

    public function test_missing_fork_is_not_guessed(): void
    {
        $result = $this->parser->parse([
            ['prototype_id' => 'ItemA', 'name' => 'Предмет A'],
        ]);

        $this->assertSame(0, $result['count']);
        $this->assertSame(1, $result['parser_report']['skipped_records']);
        $this->assertStringContainsString('--fork=', $result['parser_report']['errors'][0]);
    }

    public function test_fallback_fork_can_be_supplied_for_files_without_source_metadata(): void
    {
        $result = $this->parser->parse([
            ['prototype_id' => 'ItemA', 'name' => 'Предмет A'],
        ], 'vanilla');

        $this->assertSame('vanilla', $result['items'][0]['source_fork']);
        $this->assertSame([], $result['parser_report']['errors']);
    }

    public function test_invalid_and_duplicate_rows_are_reported_without_overwriting_each_other(): void
    {
        $result = $this->parser->parse([
            ['source_fork' => 'vanilla', 'prototype_id' => 'ItemA', 'name' => 'Первый'],
            ['source_fork' => 'vanilla', 'prototype_id' => 'ItemA', 'name' => 'Дубликат'],
            ['source_fork' => 'vanilla', 'name' => 'Нет ID'],
        ]);

        $this->assertSame(1, $result['count']);
        $this->assertSame(2, $result['parser_report']['skipped_records']);
        $this->assertCount(2, $result['parser_report']['errors']);
        $this->assertSame('Первый', $result['items'][0]['name']);
    }

    public function test_nested_item_object_is_flattened(): void
    {
        $result = $this->parser->parse([
            'data' => [
                'items' => [[
                    'source_fork' => 'vanilla',
                    'prototype' => [
                        'prototype_id' => 'ClothingMaskGas',
                        'name' => 'Противогаз',
                        'components' => ['Clothing' => ['slots' => ['mask']]],
                    ],
                ]],
            ],
        ]);

        $this->assertSame('ClothingMaskGas', $result['items'][0]['prototype_id']);
        $this->assertSame('Противогаз', $result['items'][0]['name']);
    }

    public function test_unknown_root_shape_is_rejected(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->parser->parse(['metadata' => ['created_at' => '2026-12-18']]);
    }
}
