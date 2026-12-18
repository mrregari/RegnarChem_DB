<?php

namespace Tests\Unit;

use App\Support\ReagentAudit;
use PHPUnit\Framework\TestCase;

final class ReagentAuditTest extends TestCase
{
    private function reagent(string $name, array $extra = []): array
    {
        return $extra + ['name' => $name, 'source' => 'vanilla', 'category' => 'Other',
            'desc' => '', 'effects' => '', 'effectTags' => [], 'verifiedMechanics' => [], 'recipe' => null];
    }

    private function reaction(string $product, array $extra = []): array
    {
        return $extra + ['products' => [$product => 1], 'reactants' => ['Base' => ['amount' => 1, 'catalyst' => false]]];
    }

    public function test_empty_ingredient_is_not_a_placeholder(): void
    {
        $data = ['reagents' => ['Base' => $this->reagent('Base'), 'A' => $this->reagent('A'), 'Unused' => $this->reagent('Unused')],
            'reactions' => ['R' => $this->reaction('A')]];
        $result = ReagentAudit::inspect($data);
        $this->assertSame(3, $result['summary']['without_description_or_effects']);
        $this->assertSame(2, $result['summary']['empty_but_has_known_use']);
        $this->assertSame(1, $result['summary']['empty_without_known_use']);
        $this->assertFalse($result['reagents']['Base']['empty_candidate']);
        $this->assertTrue($result['reagents']['Unused']['empty_candidate']);
        $this->assertSame(1, $result['reagents']['Base']['ingredient_reactions']);
    }

    public function test_same_name_and_known_effects_and_recipes_only_flag_for_review(): void
    {
        $extra = ['effectTags' => ['heals:brute'], 'verifiedMechanics' => ['[Medicine] Heals Brute 1']];
        $data = ['reagents' => ['Base' => $this->reagent('Base'),
            'A' => $this->reagent('Same', $extra), 'B' => $this->reagent('same', ['source' => 'fork'] + $extra)],
            'reactions' => ['R1' => $this->reaction('A'), 'R2' => $this->reaction('B')]];
        $report = ReagentAudit::inspect($data);
        $this->assertSame(1, $report['summary']['duplicate_candidate_pairs']);
        $pair = $report['duplicate_candidates'][0];
        $this->assertSame('same_export', $pair['effects']);
        $this->assertSame('same_export', $pair['recipes']);
        $this->assertSame('same_export_review_required', $pair['assessment']);
        $this->assertArrayHasKey('medicine', $report['reagents']['A']['purposes']);
        $this->assertCount(3, $report['reagents']);
    }

    public function test_same_name_different_recipe_conditions_and_effects_are_not_duplicates(): void
    {
        $data = ['reagents' => ['Base' => $this->reagent('Base'),
            'A' => $this->reagent('Same', ['effectTags' => ['heals:brute']]),
            'B' => $this->reagent('Same', ['effectTags' => ['heals:burn']])],
            'reactions' => ['R1' => $this->reaction('A'), 'R2' => $this->reaction('B', ['minTemp' => 10])]];
        $pair = ReagentAudit::inspect($data)['duplicate_candidates'][0];
        $this->assertSame('different_export', $pair['effects']);
        $this->assertSame('different_export', $pair['recipes']);
        $this->assertSame('different_export', $pair['assessment']);
    }

    public function test_no_effects_or_recipes_is_not_evidence_of_equality(): void
    {
        $data = ['reagents' => ['A' => $this->reagent('Same'), 'B' => $this->reagent('same'),
            'Base' => $this->reagent('Base')], 'reactions' => ['R' => $this->reaction('Base')]];
        $pair = ReagentAudit::inspect($data)['duplicate_candidates'][0];
        $this->assertSame('insufficient_evidence', $pair['effects']);
        $this->assertSame('insufficient_evidence', $pair['recipes']);
        $this->assertSame('insufficient_evidence', $pair['assessment']);
    }

    public function test_fork_reaction_annotations_propagate_to_product_and_prevent_equality_assessment(): void
    {
        $extra = ['effectTags' => ['heals:brute']];
        $data = ['reagents' => ['Base' => $this->reagent('Base'), 'A' => $this->reagent('Same', $extra), 'B' => $this->reagent('Same', $extra)],
            'reactions' => ['R1' => $this->reaction('A', ['forkStatus' => ['fork' => 'modified'], 'forkNotes' => ['fork' => ['changed']]]),
                'R2' => $this->reaction('B')]];
        $report = ReagentAudit::inspect($data);
        $this->assertSame('modified', $report['reagents']['A']['production_fork_changes']['R1']['status']['fork']);
        $this->assertTrue($report['reagents']['A']['needs_manual_review']);
        $this->assertSame('insufficient_evidence', $report['duplicate_candidates'][0]['assessment']);
    }

    public function test_missing_references_and_multi_product_import_issues_are_reported(): void
    {
        $data = ['reagents' => ['Base' => $this->reagent('Base'), 'A' => $this->reagent('A')],
            'reactions' => ['R' => ['products' => ['A' => 1, 'MissingProduct' => 1],
                'reactants' => ['Base' => ['amount' => 1, 'catalyst' => true], 'MissingIngredient' => ['amount' => 1]]]]];
        $report = ReagentAudit::inspect($data);
        $this->assertSame(2, $report['summary']['missing_reference_ids']);
        $this->assertSame(1, $report['summary']['reactions_without_exactly_one_product']);
        $this->assertSame(1, $report['reagents']['Base']['catalyst_reactions']);
        $this->assertSame(['R'], $report['missing_references']['MissingProduct']['product_of']);
        $this->assertSame(['R'], $report['missing_references']['MissingIngredient']['reactant_of']);
    }

    public function test_reordered_evidence_and_reactants_do_not_create_false_differences(): void
    {
        $data = ['reagents' => ['Base' => $this->reagent('Base'), 'Second' => $this->reagent('Second'),
            'A' => $this->reagent('Same', ['effectTags' => ['heals:brute', 'heals:burn']]),
            'B' => $this->reagent('Same', ['effectTags' => ['heals:burn', 'heals:brute']])],
            'reactions' => ['R1' => $this->reaction('A', ['reactants' => ['Base' => ['amount' => 1, 'catalyst' => false], 'Second' => ['amount' => 1]]]),
                'R2' => $this->reaction('B', ['reactants' => ['Second' => ['amount' => 1], 'Base' => ['catalyst' => false, 'amount' => 1]]])]];
        $pair = ReagentAudit::inspect($data)['duplicate_candidates'][0];
        $this->assertSame('same_export', $pair['effects']);
        $this->assertSame('same_export', $pair['recipes']);
    }
}
