<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\EquipmentLoadout;
use App\Models\Reagent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Проверка аутентификации, ролей, модерации и управления своими записями.
 * Требуется тестовая БД (в phpunit.xml: DB_CONNECTION=sqlite, DB_DATABASE=:memory:).
 */
class AccessAndModerationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'user'): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function category(string $type = 'reagent'): Category
    {
        return Category::create(['name' => 'Тест '.$type, 'type' => $type]);
    }

    private function reagent(User $owner, string $status = 'draft', array $extra = []): Reagent
    {
        return Reagent::create(array_merge([
            'name' => 'Тестовый реагент',
            'description' => 'Описание',
            'color' => '#112233',
            'effects' => 'Эффект',
            'category_id' => $this->category()->id,
            'user_id' => $owner->id,
            'status' => $status,
        ], $extra));
    }

    // ───────── аутентификация ─────────

    public function test_guest_is_redirected_from_protected_pages(): void
    {
        $this->get('/reagents/create')->assertRedirect('/login');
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

    public function test_admin_can_open_admin_panel(): void
    {
        $this->actingAs($this->user('admin'))->get('/admin')->assertOk();
    }

    public function test_non_admin_cannot_approve(): void
    {
        $owner = $this->user();
        $reagent = $this->reagent($owner);
        $this->actingAs($owner)->post("/admin/reagents/{$reagent->id}/approve")->assertForbidden();
        $this->assertSame('draft', $reagent->fresh()->status);
    }

    // ───────── модерация ─────────

    public function test_new_reagent_is_draft_and_hidden_until_approved(): void
    {
        $user = $this->user();
        $category = $this->category();
        $this->actingAs($user)->post('/reagents', ['name' => 'Новый', 'category_id' => $category->id])->assertRedirect();

        $reagent = Reagent::where('name', 'Новый')->firstOrFail();
        $this->assertSame('draft', $reagent->status);

        auth()->logout();
        $this->get("/reagents/{$reagent->id}")->assertNotFound();

        $this->actingAs($this->user('admin'))->post("/admin/reagents/{$reagent->id}/approve");
        $this->assertSame('published', $reagent->fresh()->status);
    }

    public function test_admin_can_reject(): void
    {
        $reagent = $this->reagent($this->user());
        $this->actingAs($this->user('admin'))->post("/admin/reagents/{$reagent->id}/reject");
        $this->assertSame('rejected', $reagent->fresh()->status);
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

    // ───────── редактирование и удаление ─────────

    public function test_owner_edits_published_reagent_and_it_returns_to_moderation(): void
    {
        $owner = $this->user();
        $reagent = $this->reagent($owner, 'published');

        $this->actingAs($owner)->put("/my/reagents/{$reagent->id}", [
            'name' => 'Переименован', 'category_id' => $reagent->category_id,
        ])->assertRedirect('/my');

        $reagent->refresh();
        $this->assertSame('Переименован', $reagent->name);
        $this->assertSame('draft', $reagent->status);
    }

    public function test_admin_edit_keeps_status(): void
    {
        $reagent = $this->reagent($this->user(), 'published');
        $this->actingAs($this->user('admin'))->put("/my/reagents/{$reagent->id}", [
            'name' => 'Правка администратора', 'category_id' => $reagent->category_id,
        ]);
        $this->assertSame('published', $reagent->fresh()->status);
    }

    public function test_user_cannot_edit_or_delete_foreign_reagent(): void
    {
        $reagent = $this->reagent($this->user());
        $stranger = $this->user();

        $this->actingAs($stranger)->get("/my/reagents/{$reagent->id}/edit")->assertForbidden();
        $this->actingAs($stranger)->put("/my/reagents/{$reagent->id}", ['name' => 'Взлом', 'category_id' => $reagent->category_id])->assertForbidden();
        $this->actingAs($stranger)->delete("/my/reagents/{$reagent->id}")->assertForbidden();
        $this->assertDatabaseHas('reagents', ['id' => $reagent->id, 'name' => 'Тестовый реагент']);
    }

    public function test_imported_game_data_cannot_be_edited_even_by_admin(): void
    {
        $reagent = $this->reagent($this->user(), 'published', ['upstream_id' => 'Ethanol', 'source_fork' => 'vanilla']);
        $admin = $this->user('admin');

        $this->actingAs($admin)->put("/my/reagents/{$reagent->id}", ['name' => 'X', 'category_id' => $reagent->category_id])->assertForbidden();
        $this->actingAs($admin)->delete("/my/reagents/{$reagent->id}")->assertForbidden();
        $this->assertDatabaseHas('reagents', ['id' => $reagent->id]);
    }

    public function test_owner_deletes_own_reagent_and_loadout(): void
    {
        $owner = $this->user();
        $reagent = $this->reagent($owner);
        $this->actingAs($owner)->delete("/my/reagents/{$reagent->id}")->assertRedirect('/my');
        $this->assertDatabaseMissing('reagents', ['id' => $reagent->id]);

        $loadout = EquipmentLoadout::create([
            'name' => 'Набор', 'role' => 'Тест', 'category_id' => $this->category('equipment')->id,
            'user_id' => $owner->id, 'status' => 'draft',
        ]);
        $this->actingAs($owner)->delete("/my/loadouts/{$loadout->id}")->assertRedirect('/my');
        $this->assertDatabaseMissing('equipment_loadouts', ['id' => $loadout->id]);
    }

    // ───────── сидер и команда ─────────

    public function test_seeder_creates_admin_and_demo_drafts(): void
    {
        $this->seed();
        $this->assertSame('admin', User::where('email', 'admin@ss14.local')->value('role'));
        $this->assertDatabaseHas('reagents', ['name' => 'Демо: тестовый реагент', 'status' => 'draft']);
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
