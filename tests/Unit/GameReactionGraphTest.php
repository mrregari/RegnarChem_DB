<?php

namespace Tests\Unit;

use App\Support\GameReactionGraph;
use PHPUnit\Framework\TestCase;

class GameReactionGraphTest extends TestCase
{
    private function reagent(int $id, array $attributes = []): object
    {
        return (object) array_merge(['id' => $id, 'name' => 'Item '.$id, 'status' => 'published', 'source_fork' => 'vanilla', 'upstream_id' => 'Item'.$id, 'extra_data' => [], 'fork_status' => []], $attributes);
    }

    private function reaction(int $id, int $product, array $ingredients, array $attributes = []): object
    {
        return (object) array_merge(['id' => $id, 'name' => 'Recipe '.$id, 'upstream_id' => 'Recipe'.$id, 'result_reagent_id' => $product, 'ingredients' => $ingredients, 'product_amount' => 1, 'source_fork' => 'vanilla', 'status' => 'published', 'fork_status' => [], 'extra_data' => []], $attributes);
    }

    public function test_shared_subtree_is_not_a_cycle(): void
    {
        $graph = new GameReactionGraph(array_map(fn ($id) => $this->reagent($id), range(1, 4)), [
            $this->reaction(1, 1, [2 => 1, 3 => 1]), $this->reaction(2, 2, [4 => 1]), $this->reaction(3, 3, [4 => 1]),
        ]);
        $rows = $graph->tree(1)['rows'];
        $this->assertSame([1, 2, 4, 3, 4], array_column($rows, 'id'));
        $this->assertSame([0, 1, 2, 1, 2], array_column($rows, 'depth'));
        $this->assertFalse(in_array('cycle', array_column($rows, 'kind'), true));
    }

    public function test_cycles_depth_and_node_budget_are_bounded(): void
    {
        $graph = new GameReactionGraph([$this->reagent(1), $this->reagent(2)], [$this->reaction(1, 1, [2 => 1]), $this->reaction(2, 2, [1 => 1])]);
        $this->assertSame(['recipe', 'recipe', 'cycle'], array_column($graph->tree(1)['rows'], 'kind'));
        $this->assertSame(['recipe', 'limit'], array_column($graph->tree(1, null, 1)['rows'], 'kind'));
        $result = $graph->tree(1, null, 5, 1);
        $this->assertCount(1, $result['rows']);
        $this->assertTrue($result['truncated']);
    }

    public function test_unavailable_inputs_and_modified_recipes_do_not_expand(): void
    {
        $graph = new GameReactionGraph([
            $this->reagent(1), $this->reagent(2, ['status' => 'draft', 'name' => 'PRIVATE']),
            $this->reagent(3, ['fork_status' => ['fork' => 'blocked'], 'name' => 'BLOCKED']),
            $this->reagent(4),
        ], [
            $this->reaction(1, 1, [2 => 1, 3 => 1]),
            $this->reaction(2, 1, [4 => 1], ['fork_status' => ['fork' => 'modified']]),
            $this->reaction(3, 1, [4 => 1], ['fork_status' => ['fork' => 'blocked']]),
            $this->reaction(4, 1, [4 => 1], ['status' => 'draft']),
        ], 'fork');
        $this->assertSame([1, 2], array_column($graph->recipesFor(1), 'id'));
        $this->assertSame(['unavailable'], array_column($graph->tree(1, 1)['rows'], 'kind'));
        $this->assertSame(['modified'], array_column($graph->tree(1, 2)['rows'], 'kind'));
        $this->assertSame([], $graph->search('PRIVATE', 'ingredient'));
        $this->assertSame([], $graph->search('BLOCKED', 'ingredient'));
        $this->assertSame(null, $graph->recipe(3, 1));
    }

    public function test_alternative_selection_prefers_available_source_and_keeps_catalyst(): void
    {
        $graph = new GameReactionGraph([
            $this->reagent(1), $this->reagent(2), $this->reagent(3, ['extra_data' => ['isDispenser' => true]]),
        ], [
            $this->reaction(1, 1, [2 => 1], ['product_amount' => 0]),
            $this->reaction(2, 1, [2 => 1]),
            $this->reaction(3, 1, [2 => 1], ['source_fork' => 'fork', 'extra_data' => ['catalysts' => [3 => 2], 'minTemp' => 300, 'mixer' => ['ExampleMixer']]]),
        ], 'fork');
        $this->assertSame([3, 2, 1], array_column($graph->recipesFor(1), 'id'));
        $rows = $graph->tree(1)['rows'];
        $this->assertSame([1, 2, 3], array_column($rows, 'id'));
        $this->assertSame('catalyst', $rows[2]['role']);
        $this->assertSame('obtainable', $rows[2]['kind']);
        $this->assertSame(2.0, $rows[2]['amount']);
        $this->assertSame(['min_temp' => 300.0, 'mixer' => ['ExampleMixer']], $rows[0]['recipe']['conditions']);
        $this->assertSame([1, 2], array_column($graph->tree(1, 2)['rows'], 'id'));
    }

    public function test_literal_bilingual_search_by_result_or_ingredient(): void
    {
        $graph = new GameReactionGraph([
            $this->reagent(1, ['name' => 'Цель', 'extra_data' => ['name' => 'Target']]),
            $this->reagent(2, ['name' => 'Компонент', 'extra_data' => ['name' => 'Ingredient [A]']]),
        ], [$this->reaction(1, 1, [2 => 1])]);
        $this->assertSame([1], array_column($graph->search('ЦЕЛЬ', 'product'), 'id'));
        $this->assertSame([1], array_column($graph->search('ingredient [a]', 'ingredient'), 'id'));
        $this->assertSame([], $graph->search('target', 'ingredient'));
        $this->assertSame([], $graph->search('%', 'all'));
    }
}
