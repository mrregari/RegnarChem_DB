<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Reaction;
use App\Models\Reagent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GameReactionGraphFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || config('database.connections.sqlite.url')) {
            $this->markTestSkipped('Run on an isolated SQLite :memory: database.');
        }
    }

    private function fixture(): array
    {
        $this->withoutVite();
        config(['game_sources' => ['vanilla' => ['name' => 'Vanilla'], 'testfork' => ['name' => 'Test fork']]]);
        $user = User::factory()->create(['role' => 'user']);
        $category = Category::create(['name' => 'Other', 'type' => 'reagent']);
        $base = ['user_id' => $user->id, 'category_id' => $category->id, 'status' => 'published', 'source_fork' => 'vanilla'];
        $make = fn ($fields) => Reagent::create(array_merge($base, $fields));
        $target = $make(['name' => 'Целевой', 'upstream_id' => 'TestTarget', 'extra_data' => ['name' => 'Test target']]);
        $ingredient = $make(['name' => 'Компонент', 'upstream_id' => 'TestIngredient', 'extra_data' => ['name' => 'Test ingredient', 'isBase' => true]]);
        $catalyst = $make(['name' => 'Catalyst test']);
        $hidden = $make(['name' => 'SECRET DRAFT', 'status' => 'draft']);
        $rbase = ['user_id' => $user->id, 'status' => 'published', 'source_fork' => 'vanilla', 'result_reagent_id' => $target->id, 'product_amount' => 2];
        $recipe = Reaction::create(array_merge($rbase, ['name' => 'Test base recipe', 'ingredients' => [$ingredient->id => 3], 'extra_data' => ['catalysts' => [$catalyst->id => 1]], 'fork_status' => ['testfork' => 'modified']]));
        $alternate = Reaction::create(array_merge($rbase, ['name' => 'Test fork recipe', 'source_fork' => 'testfork', 'ingredients' => [$ingredient->id => 2]]));
        $broken = Reaction::create(array_merge($rbase, ['name' => 'Broken recipe', 'ingredients' => [$hidden->id => 1]]));
        $private = Reaction::create(array_merge($rbase, ['name' => 'SECRET RECIPE', 'status' => 'draft', 'ingredients' => [$ingredient->id => 1]]));
        return compact('target', 'ingredient', 'catalyst', 'hidden', 'recipe', 'alternate', 'broken', 'private');
    }

    public function test_search_and_calculator_do_not_disclose_unpublished_components(): void
    {
        $f = $this->fixture();
        $response = $this->get('/reactions?by=ingredient&q='.urlencode('TEST INGREDIENT'))->assertOk();
        $this->assertSame(2, $response->viewData('directory')->total());
        $response->assertDontSee('SECRET DRAFT')->assertDontSee('SECRET RECIPE');
        $response = $this->get('/reactions?reagent='.$f['target']->id.'&recipe='.$f['recipe']->id.'&quantity=4')->assertOk();
        $this->assertSame($f['recipe']->id, $response->viewData('reaction')['id']);
        $this->assertSame([6.0, 1.0], array_column($response->viewData('ingredients'), 'quantity'));
        $this->get('/reactions?reagent='.$f['hidden']->id)->assertNotFound();
    }

    public function test_tree_and_calculator_respect_selected_fork_and_explicit_variant(): void
    {
        $f = $this->fixture();
        $this->withSession(['selected_source' => 'testfork', 'selected_equipment_source' => 'equipment', 'selected_botany_source' => 'botany']);
        $response = $this->get('/craft-trees?reagent='.$f['target']->id)->assertOk();
        $this->assertSame([$f['target']->id, $f['ingredient']->id], array_column($response->viewData('tree'), 'id'));
        $this->assertSame($f['alternate']->id, $response->viewData('chosen')['id']);
        $response->assertSessionHas('selected_equipment_source', 'equipment')->assertSessionHas('selected_botany_source', 'botany');
        $response = $this->get('/reactions?reagent='.$f['target']->id.'&recipe='.$f['recipe']->id)->assertOk();
        $this->assertSame('modified', $response->viewData('reaction')['state']);
        $this->assertSame([], $response->viewData('ingredients'));
        $this->get('/craft-trees?reagent='.$f['hidden']->id)->assertNotFound();
    }
}
