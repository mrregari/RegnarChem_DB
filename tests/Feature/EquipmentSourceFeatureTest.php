<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\EquipmentItem;
use App\Models\Reagent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EquipmentSourceFeatureTest extends TestCase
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
        config(['game_sources' => ['vanilla' => ['name' => 'Vanilla'], 'parent' => ['name' => 'Parent'], 'child' => ['name' => 'Child', 'parent_fork' => 'parent'], 'other' => ['name' => 'Other'], 'draftonly' => ['name' => 'Draft']]]);
        $item = fn ($fields) => EquipmentItem::create(array_replace(['source_fork' => 'vanilla', 'prototype_id' => 'Coat', 'name' => 'Alpha', 'category' => 'armor_outer', 'components' => []], $fields));
        $base = $item([]);
        $parent = $item(['source_fork' => 'parent', 'prototype_id' => 'ParentCoat', 'name' => 'Bravo', 'category' => 'armor_head']);
        $child = $item(['source_fork' => 'child', 'prototype_id' => 'Child_Coat', 'name' => 'Zulu', 'category' => 'armor_head']);
        $override = $item(['source_fork' => 'child', 'prototype_id' => 'ParentCoat', 'name' => 'Delta']);
        $outside = $item(['source_fork' => 'other', 'prototype_id' => 'OtherCoat', 'name' => 'Other']);
        $user = User::factory()->create(['role' => 'user']);
        $category = Category::create(['name' => 'Botany', 'type' => 'reagent']);
        $equipmentCategory = Category::where('type', 'equipment')->firstOrFail();
        $r = fn ($fields) => Reagent::create(array_replace(['user_id' => $user->id, 'category_id' => $category->id, 'name' => 'Botany test', 'status' => 'published', 'source_fork' => 'other', 'extra_data' => ['plantEffects' => [['kind' => 'PlantAdjustWater', 'label' => 'Water', 'text' => 'Water +1', 'amount' => 1, 'tone' => 'good']]]], $fields));
        $plant = $r([]);
        $draft = $r(['name' => 'Private plant', 'status' => 'draft', 'source_fork' => 'draftonly']);
        $blocked = $r(['name' => 'Blocked plant', 'source_fork' => 'vanilla', 'fork_status' => ['other' => 'blocked']]);
        $chem = $r(['name' => 'Chemical child', 'source_fork' => 'child']);
        return compact('base', 'parent', 'child', 'override', 'outside', 'user', 'equipmentCategory', 'plant', 'draft', 'blocked', 'chem');
    }

    public function test_equipment_search_sort_armor_and_unique_ids(): void
    {
        $f = $this->fixture();
        $this->withSession(['selected_equipment_source' => 'child']);
        $this->getJson('/equipment-items/search?category=armor&sort=name&direction=desc')->assertOk()
            ->assertJsonPath('total', 4)->assertJsonPath('items.0.id', $f['child']->id)->assertJsonPath('items.3.id', $f['base']->id);
        $this->getJson('/equipment-items/search?category=armor&unique_only=1')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $f['child']->id);
        $this->getJson('/equipment-items/search?q='.urlencode('_'))->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $f['child']->id);
        $this->getJson('/equipment-items/search?q=OtherCoat')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_builder_accepts_inherited_items_but_rejects_unrelated_source(): void
    {
        $f = $this->fixture();
        $this->actingAs($f['user'])->withSession(['selected_equipment_source' => 'child']);
        $payload = ['name' => 'Equipment test', 'role' => 'Test', 'category_id' => $f['equipmentCategory']->id,
            'items' => [['equipment_item_id' => $f['parent']->id, 'item_name' => 'Test item', 'slot' => 'head', 'quantity' => 1]]];
        $this->post('/loadouts', $payload)->assertRedirect(route('loadouts.index'));
        $this->assertDatabaseHas('loadout_items', ['equipment_item_id' => $f['parent']->id]);
        $payload['items'][0]['equipment_item_id'] = $f['outside']->id;
        $this->post('/loadouts', $payload)->assertSessionHasErrors('items');
        $this->assertDatabaseMissing('loadout_items', ['equipment_item_id' => $f['outside']->id]);
    }

    public function test_botany_source_and_detail_do_not_change_other_contexts(): void
    {
        $f = $this->fixture();
        $this->withSession(['selected_source' => 'child', 'selected_equipment_source' => 'parent']);
        $this->post('/source', ['context' => 'botany', 'source' => 'other', 'return_route' => 'tools.botany'])->assertRedirect(route('tools.botany'))
            ->assertSessionHas('selected_botany_source', 'other')->assertSessionHas('selected_source', 'child')->assertSessionHas('selected_equipment_source', 'parent');
        $page = $this->get('/botany')->assertOk()->assertSee('Botany test')->assertSee('Water +1')->assertDontSee('Private plant')->assertDontSee('Blocked plant');
        $page->assertViewHas('reagents', fn ($list) => $list->getCollection()->pluck('id')->all() === [$f['plant']->id]);
        $page->assertSee('name="context" value="botany"', false);
        $this->get('/reagents/'.$f['plant']->id.'?context=botany')->assertOk()->assertSee('Botany test');
        $this->get('/reagents/'.$f['blocked']->id.'?context=botany')->assertNotFound();
        $this->get('/reagents/'.$f['plant']->id)->assertNotFound();
        $this->post('/source', ['context' => 'botany', 'source' => 'draftonly'])->assertSessionHasErrors('source');
        $this->post('/source', ['context' => 'botany', 'source' => 'all'])->assertRedirect(route('tools.botany'))
            ->assertSessionMissing('selected_botany_source')->assertSessionHas('selected_source', 'child')->assertSessionHas('selected_equipment_source', 'parent');
    }
}
