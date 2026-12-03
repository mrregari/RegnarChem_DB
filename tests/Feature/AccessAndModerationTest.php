<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\EquipmentLoadout;
use App\Models\Reagent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Аутентификация, роли, модерация и управление своими наборами снаряжения.
 * Тестовая БД: SQLite в памяти (phpunit.xml). Совместимо с Laravel 10–13.
 */
class AccessAndModerationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'user'): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function category(string $type = 'equipment'): Category
    {
        return Category::create(['name' => 'Тест '.$type.' '.uniqid(), 'type' => $type]);
    }

    private function loadout(User $owner, string $status = 'draft'): EquipmentLoadout
    {
        return EquipmentLoadout::create([
            'name' => 'Тестовый набор', 'description' => 'Описание', 'role' => 'Тест',
            'category_id' => $this->category()->id, 'user_id' => $owner->id, 'status' => $status,
        ]);
    }

    // ───────── аутентификация ─────────

    public function test_guest_is_redirected_from_protected_pages(): void
    {
        $this->get('/loadouts/create')->assertRedirect('/login');
        $this->get('/my')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_registration_creates_user_role_and_ignores_role_field(): void
    {
        $this->post('/register', [
            'name' => 'Игрок', 'email' => 'player@example.com',
            'password' => 'Str0ng-Pass-123', 'password_confirmation' => 'Str0ng-Pass-123',
            'role' => 'admin', // попытка повысить права
        ])->assertRedirect();

        $this->assertSame('user', User::where('email', 'player@example.com')->value('role'));
        $this->assertAuthenticated();
    }

    public function test_login_with_wrong_password_fails(): void
    {
        $user = $this->user();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    // ───────── роли ─────────

    public function test_regular_user_gets_403_on_admin_panel(): void
    {
        $this->actingAs($this->user())->get('/admin')->assertForbidden();
    }

    public function test_admin_can_open_admin_panel_and_user_can_open_my_page(): void
    {
        $this->actingAs($this->user('admin'))->get('/admin')->assertOk();
        $this->actingAs($this->user())->get('/my')->assertOk();
    }

    public function test_non_admin_cannot_approve(): void
    {
        $owner = $this->user();
        $loadout = $this->loadout($owner);
        $this->actingAs($owner)->post("/admin/loadouts/{$loadout->id}/approve")->assertForbidden();
        $this->assertSame('draft', $loadout->fresh()->status);
    }

    // ───────── модерация наборов ─────────

    public function test_draft_loadout_is_hidden_until_approved(): void
    {
        $loadout = $this->loadout($this->user());
        $this->get("/loadouts/{$loadout->id}")->assertNotFound();

        $this->actingAs($this->user('admin'))->post("/admin/loadouts/{$loadout->id}/approve");
        $this->assertSame('published', $loadout->fresh()->status);
    }

    public function test_admin_can_reject(): void
    {
        $loadout = $this->loadout($this->user());
        $this->actingAs($this->user('admin'))->post("/admin/loadouts/{$loadout->id}/reject");
        $this->assertSame('rejected', $loadout->fresh()->status);
    }

    // ───────── роли пользователей ─────────

    public function test_admin_changes_role_but_not_own_and_not_invalid(): void
    {
        $admin = $this->user('admin');
        $target = $this->user();

        $this->actingAs($admin)->post("/admin/users/{$target->id}/role", ['role' => 'admin']);
        $this->assertSame('admin', $target->fresh()->role);

        $this->actingAs($admin)->post("/admin/users/{$admin->id}/role", ['role' => 'user'])->assertForbidden();
        $this->assertSame('admin', $admin->fresh()->role);

        $this->actingAs($admin)->post("/admin/users/{$target->id}/role", ['role' => 'superuser'])->assertSessionHasErrors('role');
    }

    // ───────── редактирование и удаление наборов ─────────

    public function test_owner_edit_returns_published_loadout_to_moderation(): void
    {
        $owner = $this->user();
        $loadout = $this->loadout($owner, 'published');

        $this->actingAs($owner)->put("/my/loadouts/{$loadout->id}", [
            'name' => 'Переименован', 'role' => 'Новая роль', 'category_id' => $loadout->category_id,
        ])->assertRedirect('/my');

        $loadout->refresh();
        $this->assertSame('Переименован', $loadout->name);
        $this->assertSame('draft', $loadout->status);
    }

    public function test_admin_edit_keeps_status(): void
    {
        $loadout = $this->loadout($this->user(), 'published');
        $this->actingAs($this->user('admin'))->put("/my/loadouts/{$loadout->id}", [
            'name' => 'Правка администратора', 'role' => 'Тест', 'category_id' => $loadout->category_id,
        ]);
        $this->assertSame('published', $loadout->fresh()->status);
    }

    public function test_user_cannot_edit_or_delete_foreign_loadout(): void
    {
        $loadout = $this->loadout($this->user());
        $stranger = $this->user();

        $this->actingAs($stranger)->get("/my/loadouts/{$loadout->id}/edit")->assertForbidden();
        $this->actingAs($stranger)->put("/my/loadouts/{$loadout->id}", ['name' => 'Взлом', 'role' => 'x', 'category_id' => $loadout->category_id])->assertForbidden();
        $this->actingAs($stranger)->delete("/my/loadouts/{$loadout->id}")->assertForbidden();
        $this->assertDatabaseHas('equipment_loadouts', ['id' => $loadout->id, 'name' => 'Тестовый набор']);
    }

    public function test_owner_deletes_own_loadout(): void
    {
        $owner = $this->user();
        $loadout = $this->loadout($owner);
        $this->actingAs($owner)->delete("/my/loadouts/{$loadout->id}")->assertRedirect('/my');
        $this->assertDatabaseMissing('equipment_loadouts', ['id' => $loadout->id]);
    }

    // ───────── добавление реагентов и рецептов отключено ─────────

    public function test_adding_reagents_and_reactions_is_not_available(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/reagents/create')->assertNotFound();
        $this->actingAs($admin)->post('/reagents', ['name' => 'X'])->assertStatus(405);
        $this->actingAs($admin)->get('/reactions/create')->assertNotFound();
        $this->actingAs($admin)->post('/reactions', ['name' => 'X'])->assertStatus(405);
    }

    // ───────── переносимость запросов между СУБД ─────────

    public function test_useful_scope_uses_portable_json_functions(): void
    {
        $owner = $this->user();
        $category = $this->category('reagent');
        $base = ['category_id' => $category->id, 'user_id' => $owner->id, 'status' => 'published', 'description' => '', 'effects' => ''];

        $withMechanics = Reagent::create($base + ['name' => 'A', 'extra_data' => ['verifiedMechanics' => ['[Digestion] Effect: Satiate']]]);
        $withPlant = Reagent::create($base + ['name' => 'B', 'extra_data' => ['plantEffects' => [['kind' => 'PlantAdjustWater']]]]);
        $empty = Reagent::create($base + ['name' => 'C', 'extra_data' => ['verifiedMechanics' => []]]);
        $described = Reagent::create(array_merge($base, ['name' => 'D', 'description' => 'Есть описание']));

        $ids = Reagent::useful()->pluck('id')->all();
        $this->assertContains($withMechanics->id, $ids);
        $this->assertContains($withPlant->id, $ids);
        $this->assertContains($described->id, $ids);
        $this->assertNotContains($empty->id, $ids);
    }

    // ───────── сидер и команда ─────────

    public function test_seeder_creates_admin_and_demo_loadout(): void
    {
        $this->seed();
        $this->assertSame('admin', User::where('email', 'admin@ss14.local')->value('role'));
        $this->assertDatabaseHas('equipment_loadouts', ['name' => 'Демо: тестовый набор', 'status' => 'draft']);
    }

    public function test_make_admin_command_creates_and_promotes(): void
    {
        $this->artisan('user:admin', ['email' => 'boss@example.com', '--password' => 'Secret-123'])->assertExitCode(0);
        $this->assertSame('admin', User::where('email', 'boss@example.com')->value('role'));

        $plain = $this->user();
        $this->artisan('user:admin', ['email' => $plain->email])->assertExitCode(0);
        $this->assertSame('admin', $plain->fresh()->role);
    }
}
