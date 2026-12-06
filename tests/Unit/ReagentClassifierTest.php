<?php

namespace Tests\Unit;

use App\Models\Category;
use App\Models\Reagent;
use App\Support\ReagentClassifier;
use PHPUnit\Framework\TestCase;

class ReagentClassifierTest extends TestCase
{
    private function reagent(array $extra = [], string $category = 'Other', string $name = 'Test', string $effects = ''): Reagent
    {
        $reagent = new Reagent(['name' => $name, 'extra_data' => $extra, 'effects' => $effects]);
        $reagent->setRelation('category', new Category(['name' => $category]));
        return $reagent;
    }

    public function test_labels_and_keys_match(): void
    {
        $this->assertSame(array_keys(ReagentClassifier::labels()), ReagentClassifier::keys());
        $this->assertArrayHasKey('unknown', ReagentClassifier::labels());
    }

    public function test_name_alone_does_not_determine_purpose(): void
    {
        $this->assertSame(['unknown'], array_keys(ReagentClassifier::classify($this->reagent([], 'Other', 'Meralin'))));
    }

    public function test_multiple_purposes_follow_actual_effect_tags(): void
    {
        $reagent = $this->reagent(['effectTags' => ['heals:brute', 'deals:poison'], 'plantEffects' => ['Plant effect']]);
        $this->assertSame(['medicine', 'toxins', 'botany'], array_keys(ReagentClassifier::classify($reagent)));
    }

    public function test_structured_mechanics_recognize_both_directions(): void
    {
        $reagent = $this->reagent(['verifiedMechanics' => ['[Bloodstream] Deals Poison 1 Heals Burn 2 (if OtherDrug > 5u)']]);
        $this->assertSame(['medicine', 'toxins'], array_keys(ReagentClassifier::classify($reagent)));
    }

    public function test_ambiguous_routes_and_tags_remain_unknown(): void
    {
        $reagent = $this->reagent(['effectTags' => ['blood', 'bleed', 'temperature', 'speed', null], 'metabolismPaths' => ['Digestion', 'Bloodstream', 'Respiration']]);
        $this->assertSame(['unknown'], array_keys(ReagentClassifier::classify($reagent)));
    }

    public function test_explicit_category_and_group_are_preserved(): void
    {
        $reagent = $this->reagent(['group' => 'Cleaning', 'effectTags' => ['hunger']], 'Materials');
        $this->assertSame(['food', 'cleaning', 'materials'], array_keys(ReagentClassifier::classify($reagent)));
    }

    public function test_named_metabolism_is_not_confused_with_route(): void
    {
        $this->assertSame(['food'], array_keys(ReagentClassifier::classify($this->reagent(['metabolismPaths' => ['Drink']]))));
        $this->assertSame(['narcotics'], array_keys(ReagentClassifier::classify($this->reagent(['metabolismPaths' => ['Narcotic']]))));
    }

    public function test_condition_name_does_not_become_a_purpose(): void
    {
        $reagent = $this->reagent(['verifiedMechanics' => ['[Bloodstream] Effect: Jitter (if Heals Burn 5)']]);
        $this->assertSame(['unknown'], array_keys(ReagentClassifier::classify($reagent)));
    }

    public function test_legacy_mechanics_and_empty_data(): void
    {
        $this->assertSame(['medicine'], array_keys(ReagentClassifier::classify($this->reagent([], 'Other', 'Test', '[Bloodstream] Heals Burn 2'))));
        $this->assertSame(['unknown'], array_keys(ReagentClassifier::classify($this->reagent(['plantEffects' => [null, '', []], 'verifiedMechanics' => [null, []]]))));
    }
}
