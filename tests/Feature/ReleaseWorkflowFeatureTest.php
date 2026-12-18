<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\EquipmentItem;
use App\Models\EquipmentLoadout;
use App\Models\OrdnanceRecipe;
use App\Models\Reagent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReleaseWorkflowFeatureTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'user'): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function equipment(string $id, string $source = 'vanilla'): EquipmentItem
    {
        return EquipmentItem::create(['source_fork' => $source, 'prototype_id' => $id,
            'name' => $id, 'category' => 'tool', 'components' => []]);
    }

    private function loadout(User $user, string $status = 'published'): EquipmentLoadout
    {
        return EquipmentLoadout::create(['name' => 'Учебный набор', 'role' => 'Инженер',
            'category_id' => Category::where('type', 'equipment')->firstOrFail()->id,
            'user_id' => $user->id, 'status' => $status]);
    }

    public function test_owner_can_edit_composition_and_moderator_can_review_again(): void
    {
        $this->withoutVite();
        $owner = $this->user();
        $loadout = $this->loadout($owner);
        $old = $this->equipment('FixtureA');
        $new = $this->equipment('FixtureB');
        $row = $loadout->items()->create(['equipment_item_id' => $old->id, 'item_name' => 'FixtureA', 'slot' => 'utility', 'quantity' => 1]);
        $this->actingAs($owner)->get(route('my.loadouts.edit', $loadout))->assertOk()->assertSee('FixtureA');
        $fields = ['name' => 'Обновлённый набор', 'role' => 'Инженер', 'category_id' => $loadout->category_id, 'items_present' => 1,
            'items' => [['id' => $row->id, 'equipment_item_id' => $old->id, 'slot' => 'belt', 'quantity' => 3],
                ['equipment_item_id' => $new->id, 'slot' => 'utility', 'quantity' => 2, 'item_name' => 'Подмена имени']]];
        $this->put(route('my.loadouts.update', $loadout), $fields)->assertRedirect(route('my.index'));
        $this->assertSame('draft', $loadout->fresh()->status);
        $this->assertDatabaseHas('loadout_items', ['id' => $row->id, 'quantity' => 3, 'slot' => 'belt']);
        $this->assertDatabaseHas('loadout_items', ['equipment_loadout_id' => $loadout->id, 'equipment_item_id' => $new->id, 'item_name' => 'FixtureB [FixtureB]']);
        $this->assertDatabaseMissing('loadout_items', ['item_name' => 'Подмена имени']);
        $this->actingAs($this->user('admin'))->post(route('admin.loadouts.approve', $loadout))->assertRedirect();
        $this->assertSame('published', $loadout->fresh()->status);
        $this->post(route('admin.loadouts.reject', $loadout))->assertStatus(409);
        $this->assertSame('published', $loadout->fresh()->status);
    }

    public function test_wrong_row_and_new_item_outside_fork_do_not_change_loadout(): void
    {
        $owner = $this->user();
        $loadout = $this->loadout($owner);
        $other = $this->loadout($this->user());
        $item = $this->equipment('FixtureOther', 'other');
        $foreign = $other->items()->create(['equipment_item_id' => $item->id, 'item_name' => 'Чужая позиция', 'slot' => 'utility', 'quantity' => 1]);
        $this->actingAs($owner)->withSession(['selected_equipment_source' => 'vanilla']);
        $fields = ['name' => 'Не должно измениться', 'role' => 'Инженер', 'category_id' => $loadout->category_id,
            'items' => [['id' => $foreign->id, 'equipment_item_id' => $item->id, 'slot' => 'utility', 'quantity' => 4]]];
        $this->put(route('my.loadouts.update', $loadout), $fields)->assertSessionHasErrors('items');
        unset($fields['items'][0]['id']);
        $this->put(route('my.loadouts.update', $loadout), $fields)->assertSessionHasErrors('items');
        $this->assertSame('Учебный набор', $loadout->fresh()->name);
        $this->assertSame('published', $loadout->fresh()->status);
        $this->assertDatabaseHas('loadout_items', ['id' => $foreign->id, 'quantity' => 1]);
    }

    public function test_guest_and_other_users_cannot_read_private_saved_recipe(): void
    {
        $owner = $this->user();
        $private = OrdnanceRecipe::create(['user_id' => $owner->id, 'title' => 'Личная запись', 'visibility' => 'private', 'payload' => [], 'composition_hash' => str_repeat('a', 64)]);
        $url = route('tools.ordnance.recipes.payload', $private);
        $this->getJson($url)->assertNotFound();
        $this->actingAs($this->user())->getJson($url)->assertNotFound();
        $this->actingAs($this->user('admin'))->delete(route('tools.ordnance.recipes.destroy', $private))->assertNotFound();
        $this->actingAs($owner)->getJson($url)->assertOk()->assertJsonPath('title', 'Личная запись');
        $this->assertDatabaseHas('ordnance_recipes', ['id' => $private->id]);
    }

    public function test_saved_compositions_are_unique_per_owner_not_globally(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $data = ['title' => 'Личная запись', 'visibility' => 'private', 'payload' => [], 'composition_hash' => str_repeat('b', 64)];
        $first = $owner->ordnanceRecipes()->create($data);
        $second = $other->ordnanceRecipes()->create($data);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, OrdnanceRecipe::where('composition_hash', $data['composition_hash'])->count());
        $this->actingAs($other)->getJson(route('tools.ordnance.recipes.payload', $first))->assertNotFound();
    }

    public function test_save_update_and_duplicate_checks_use_only_owner_records(): void
    {
        $game = json_decode(file_get_contents(resource_path('data/ordnance/stories_cm.json')), true, 512, JSON_THROW_ON_ERROR);
        $casing = array_key_first(array_filter($game['casings'], fn ($entry) => ($entry['vol'] ?? 0) >= 1));
        $reagent = array_key_first($game['reagents']);
        $this->assertIsString($casing);
        $this->assertIsString($reagent);
        $data = ['title' => 'Тест сохранения', 'visibility' => 'private',
            'payload' => ['casing' => $casing, 'damp' => false, 'mix' => [$reagent => 0.001]]];
        $owner = $this->user();
        $other = $this->user();
        $this->actingAs($owner);
        $first = $this->postJson(route('tools.ordnance.recipes.store'), $data)->assertCreated()->json('id');
        $this->postJson(route('tools.ordnance.recipes.store'), $data)->assertOk()->assertJsonPath('duplicate', true)->assertJsonPath('id', $first);
        $this->actingAs($other)->postJson(route('tools.ordnance.recipes.store'), $data)->assertCreated();
        $this->putJson(route('tools.ordnance.recipes.update', $first), $data)->assertNotFound();
        $this->actingAs($owner);
        $data['payload']['mix'][$reagent] = 0.0001;
        $this->putJson(route('tools.ordnance.recipes.update', $first), $data)->assertUnprocessable()->assertJsonValidationErrors('payload.mix');
        $data['payload']['mix'][$reagent] = 0.001;
        $data['title'] = 'Новое название';
        $this->putJson(route('tools.ordnance.recipes.update', $first), $data)->assertOk();
        $this->assertDatabaseHas('ordnance_recipes', ['id' => $first, 'title' => 'Новое название']);
    }

    public function test_blocked_parent_records_are_excluded_from_all_fork_queries(): void
    {
        config(['game_sources' => ['vanilla' => [], 'parent' => [], 'child' => ['parent_fork' => 'parent']]]);
        $owner = $this->user();
        $category = Category::create(['name' => 'Пример', 'type' => 'reagent']);
        $base = ['user_id' => $owner->id, 'category_id' => $category->id, 'status' => 'published', 'source_fork' => 'parent'];
        $visible = Reagent::create($base + ['name' => 'Видимый']);
        $blocked = Reagent::create($base + ['name' => 'Заблокированный', 'fork_status' => ['child' => 'blocked']]);
        $ids = Reagent::query()->visibleInFork('child')->pluck('id')->all();
        $this->assertContains($visible->id, $ids);
        $this->assertNotContains($blocked->id, $ids);
    }

    public function test_demo_seeder_does_not_reset_existing_password(): void
    {
        $user = User::factory()->create(['email' => 'admin@ss14.local', 'role' => 'admin', 'password' => Hash::make('Локальный пароль 123')]);
        $before = $user->password;
        $this->seed();
        $this->assertSame($before, $user->fresh()->password);
    }
}
