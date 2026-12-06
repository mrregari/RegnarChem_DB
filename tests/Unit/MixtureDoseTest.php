<?php

namespace Tests\Unit;

use App\Models\Reagent;
use App\Services\Chemistry\MixtureDose;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

final class MixtureDoseTest extends TestCase
{
    public function test_dose_uses_ratios_and_excludes_conditional_or_other_path_effects(): void
    {
        $a = new Reagent(['name' => 'Fixture A', 'source_fork' => 'vanilla', 'effects' =>
            '[Bloodstream] Heals Brute 2; [Bloodstream] Deals Poison 1; [Bloodstream] Heals Burn 5 (if MetabolizerTypeCondition); [Digestion] Heals Burn 4',
            'extra_data' => ['metabolismPaths' => ['Bloodstream', 'Digestion'], 'metabolismRate' => 0.5, 'overdose' => 4]]);
        $a->id = 1;
        $b = new Reagent(['name' => 'Fixture B', 'source_fork' => 'vanilla', 'effects' => '[Bloodstream] Heals Brute 1',
            'extra_data' => ['metabolismPaths' => ['Bloodstream']]]);
        $b->id = 2;
        $result = MixtureDose::estimate([['reagent_id' => 1, 'ratio' => 3], ['reagent_id' => 2, 'ratio' => 1]],
            new Collection([1 => $a, 2 => $b]), 4, 'vanilla');
        $this->assertSame([3.0, 1.0], array_column($result['components'], 'amount'));
        $this->assertSame(6.0, $result['components'][0]['cycles']);
        $this->assertCount(2, $result['components'][0]['excluded_effects']);
        $this->assertFalse($result['components'][0]['thresholds']['overdose']['reached']);
        $summary = array_column($result['summary'][0]['effects'], 'amount', 'kind');
        $this->assertSame(14.0, $summary['healing']);
        $this->assertSame(6.0, $summary['damage']);
    }

    public function test_modified_fork_does_not_invent_numerical_effects(): void
    {
        $a = new Reagent(['name' => 'Fixture', 'effects' => '[Bloodstream] Heals Brute 2',
            'extra_data' => ['metabolismPaths' => ['Bloodstream']], 'fork_status' => ['fork' => 'modified']]);
        $a->id = 1;
        $result = MixtureDose::estimate([['reagent_id' => 1, 'ratio' => 1]], new Collection([1 => $a]), 5, 'fork');
        $this->assertNull($result['components'][0]['rate']);
        $this->assertSame([], $result['summary']);
        $this->assertCount(1, $result['components'][0]['excluded_effects']);
    }
}
