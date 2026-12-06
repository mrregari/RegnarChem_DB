<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Reaction;
use App\Models\Reagent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReagentCatalogFilterTest extends TestCase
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
        $make = fn ($attributes) => Reagent::create(array_merge($base, $attributes));
        $ingredient = $make(['name' => 'A Ingredient']);
        $catalyst = $make(['name' => 'B Catalyst']);
        $ordinary = $make(['name' => 'C Other', 'description' => 'Known record']);
        $medical = $make(['name' => 'Мералин', 'upstream_id' => 'CMMeralyne', 'extra_data' => ['name' => 'Meralyne', 'effectTags' => ['heals:brute']]]);
        $empty = $make(['name' => 'Empty']);
        $draft = $make(['name' => 'Draft', 'status' => 'draft', 'extra_data' => ['effectTags' => ['heals:brute']]]);
        $own = $make(['name' => 'Own', 'source_fork' => 'testfork', 'description' => 'Own record']);
        $blocked = $make(['name' => 'Blocked', 'description' => 'Blocked record', 'fork_status' => ['testfork' => 'blocked']]);
        Reaction::create(['name' => 'Test recipe', 'user_id' => $user->id, 'status' => 'published', 'source_fork' => 'vanilla', 'result_reagent_id' => $medical->id, 'ingredients' => [$ingredient->id => 1], 'extra_data' => ['catalysts' => [$catalyst->id => 1]], 'fork_status' => ['testfork' => 'modified'], 'fork_notes' => ['testfork' => ['Changed in game export']]]);
        return compact('ingredient', 'catalyst', 'ordinary', 'medical', 'empty', 'draft', 'own', 'blocked');
    }

    public function test_catalog_keeps_known_use_and_applies_medical_priority(): void
    {
        $f = $this->fixture();
        $response = $this->get('/reagents')->assertOk();
        $ids = $response->viewData('reagents')->getCollection()->pluck('id')->all();
        $this->assertSame($f['medical']->id, $ids[0]);
        $this->assertContains($f['ingredient']->id, $ids);
        $this->assertContains($f['catalyst']->id, $ids);
        $this->assertNotContains($f['empty']->id, $ids);
        $this->assertNotContains($f['draft']->id, $ids);
        $this->get('/reagents?show_empty=1')->assertOk()->assertViewHas('reagents', fn ($page) => $page->getCollection()->contains('id', $f['empty']->id));
        $this->get('/reagents?sort=name')->assertOk()->assertViewHas('reagents', fn ($page) => $page->getCollection()->first()->id === $f['ingredient']->id);
    }

    public function test_effect_filter_and_bilingual_search(): void
    {
        $f = $this->fixture();
        foreach (['/reagents?effect=heals%3Abrute', '/reagents?q=MERALYNE', '/reagents?q='.urlencode('МЕРАЛИН')] as $url) {
            $this->get($url)->assertOk()->assertViewHas('reagents', fn ($page) => $page->getCollection()->pluck('id')->all() === [$f['medical']->id]);
        }
        $this->get('/reagents?effect=not-a-filter')->assertSessionHasErrors('effect');
    }

    public function test_source_filter_includes_annotated_recipe_changes_without_leaking_blocked_records(): void
    {
        $f = $this->fixture();
        $response = $this->withSession(['selected_source' => 'testfork', 'selected_equipment_source' => 'equipment', 'selected_botany_source' => 'botany'])
            ->get('/reagents?unique_only=1')->assertOk()->assertSee('Рецепт изменён')
            ->assertSessionHas('selected_equipment_source', 'equipment')->assertSessionHas('selected_botany_source', 'botany');
        $ids = $response->viewData('reagents')->getCollection()->pluck('id')->sort()->values()->all();
        $this->assertSame(collect([$f['own']->id, $f['medical']->id])->sort()->values()->all(), $ids);
        $this->get('/reagents/'.$f['medical']->id.'?panel=1')->assertOk()->assertSee('Рецепт изменён');
        $this->get('/reagents/'.$f['draft']->id)->assertNotFound();
    }
}
