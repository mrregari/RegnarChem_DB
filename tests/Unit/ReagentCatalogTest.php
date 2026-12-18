<?php

namespace Tests\Unit;

use App\Models\Reaction;
use App\Models\Reagent;
use App\Support\ReagentCatalog as Catalog;
use PHPUnit\Framework\TestCase;

class ReagentCatalogTest extends TestCase
{
    private function reagent(int $id, array $attributes = []): Reagent
    {
        $reagent = new Reagent(array_merge(['name' => 'Fixture'], $attributes));
        $reagent->id = $id;
        return $reagent;
    }

    private function reaction(int $id, int $product, array $attributes = []): Reaction
    {
        $reaction = new Reaction(array_merge(['status' => 'published', 'result_reagent_id' => $product, 'ingredients' => []], $attributes));
        $reaction->id = $id;
        return $reaction;
    }

    public function test_empty_ingredients_catalysts_and_products_are_kept(): void
    {
        $index = Catalog::reactionIndex([
            $this->reaction(1, 3, ['ingredients' => [1 => 1], 'extra_data' => ['catalysts' => [2 => 1]]]),
            $this->reaction(2, 4, ['status' => 'draft', 'ingredients' => [5 => 1]]),
        ]);
        foreach ([1, 2, 3] as $id) {
            $this->assertTrue(Catalog::useful($this->reagent($id), $index));
        }
        foreach ([4, 5, 6] as $id) {
            $this->assertFalse(Catalog::useful($this->reagent($id), $index));
        }
    }

    public function test_blank_effect_markers_and_empty_recipes_are_not_evidence(): void
    {
        $index = Catalog::reactionIndex([]);
        $empty = $this->reagent(1, ['description' => '  ', 'effects' => '[Digestion] Effect:', 'recipe_data' => [], 'extra_data' => ['effectTags' => ['']]]);
        $this->assertFalse(Catalog::useful($empty, $index));
        $this->assertTrue(Catalog::useful($this->reagent(2, ['extra_data' => ['isDispenser' => true]]), $index));
        $this->assertTrue(Catalog::useful($this->reagent(3, ['description' => 'Known game item']), $index));
    }

    public function test_effect_filter_distinguishes_healing_damage_and_conditions(): void
    {
        $reagent = $this->reagent(1, ['extra_data' => ['effectTags' => ['heals:burn'], 'verifiedMechanics' => ['[Bloodstream] Deals Brute 1 (if Heals Burn 3)']], 'effects' => '']);
        $keys = Catalog::effects($reagent);
        $this->assertArrayHasKey('heals:burn', $keys);
        $this->assertArrayHasKey('healing', $keys);
        $this->assertArrayHasKey('damage', $keys);
        $this->assertFalse(isset($keys['heals:brute']));
        $this->assertSame([], Catalog::effects($this->reagent(2, ['name' => 'Bicaridine', 'description' => 'heals:burn'])));
        $this->assertArrayHasKey('plant', Catalog::effects($this->reagent(3, ['extra_data' => ['plantEffects' => [['text' => 'Growth']]]])));
    }

    public function test_medical_priority_requires_evidence_and_recognizes_meralyne_id(): void
    {
        $known = $this->reagent(1, ['upstream_id' => 'CMMeralyne', 'extra_data' => ['effectTags' => ['heals:brute']]]);
        $this->assertSame(0, Catalog::priority($known, ['medicine' => 'Medicine'], Catalog::effects($known)));
        $ordinary = $this->reagent(2, ['extra_data' => ['effectTags' => ['heals:brute']]]);
        $this->assertSame(1, Catalog::priority($ordinary, [], Catalog::effects($ordinary)));
        $nameOnly = $this->reagent(3, ['upstream_id' => 'CMMeralyne']);
        $this->assertSame(2, Catalog::priority($nameOnly, ['medicine' => 'Medicine'], []));
        $this->assertSame(3, Catalog::priority($nameOnly, [], []));
    }

    public function test_search_is_literal_and_case_insensitive_in_both_languages(): void
    {
        $reagent = $this->reagent(1, ['name' => 'Мералин', 'upstream_id' => 'CMMeralyne', 'description' => 'Описание', 'extra_data' => ['name' => 'Meralyne']]);
        foreach (['МЕРАЛИН', 'meralyne', 'описание', 'CMMERALYNE'] as $query) {
            $this->assertTrue(Catalog::matchesSearch($reagent, $query));
        }
        $this->assertFalse(Catalog::matchesSearch($reagent, '%'));
        $this->assertFalse(Catalog::matchesSearch($reagent, '.*'));
    }

    public function test_fork_annotations_and_visible_recipe_count_are_separate(): void
    {
        $reagent = $this->reagent(1, ['source_fork' => 'vanilla', 'fork_status' => ['testfork' => 'modified']]);
        $index = Catalog::reactionIndex([
            $this->reaction(1, 1, ['fork_status' => ['testfork' => 'modified']]),
            $this->reaction(2, 1, ['fork_status' => ['testfork' => 'blocked']]),
            $this->reaction(3, 1, ['fork_status' => ['other' => 'modified']]),
            $this->reaction(4, 1, ['status' => 'draft', 'fork_status' => ['private' => 'modified']]),
        ], [1 => true, 2 => true], 'testfork');
        $this->assertSame(1, $index['visible'][1]);
        $this->assertSame(['testfork' => ['recipe_modified' => true, 'recipe_blocked' => true, 'reagent_modified' => true]], Catalog::forkChanges($reagent, $index, 'testfork'));
        $this->assertTrue(Catalog::ownOrModified($reagent, $index, 'testfork'));
        $this->assertFalse(Catalog::ownOrModified($reagent, $index, 'absent'));
        $this->assertFalse(isset(Catalog::forkChanges($reagent, $index)['private']));
    }
}
