<?php

namespace Tests\Unit;

use App\Support\SynthesisRecipes;
use PHPUnit\Framework\TestCase;

final class SynthesisRecipesTest extends TestCase
{
    public function test_identical_export_is_hidden_but_distinct_conditions_are_kept(): void
    {
        $base = ['id' => 1, 'source_fork' => 'vanilla', 'product_amount' => 2,
            'ingredients' => [10 => 1, 11 => 2], 'extra_data' => ['catalysts' => [12 => 1], 'minTemp' => 300],
            'fork_status' => [], 'fork_notes' => []];
        $legacy = ['products' => ['Target' => 2], 'reactants' => [
            'B' => ['amount' => 2], 'A' => ['amount' => 1], 'C' => ['amount' => 1, 'catalyst' => true],
        ], 'minTemp' => 300.0];
        $result = SynthesisRecipes::forCard([
            (object) $base,
            (object) array_replace($base, ['id' => 2, 'ingredients' => [11 => 2.0, 10 => 1.0]]),
            (object) array_replace($base, ['id' => 3, 'extra_data' => ['catalysts' => [12 => 1], 'minTemp' => 400]]),
        ], $legacy, 'Target', [10 => 'A', 11 => 'B', 12 => 'C'], 'vanilla');
        $this->assertSame([1, 3], array_column($result['reactions'], 'id'));
        $this->assertFalse($result['show_legacy']);
        $legacy['minTemp'] = 500;
        $this->assertTrue(SynthesisRecipes::forCard([(object) $base], $legacy, 'Target', [10 => 'A', 11 => 'B', 12 => 'C'], 'vanilla')['show_legacy']);
    }
}
