<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Reagent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReagentPurposeFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        // Регрессионный тест не должен выполнять миграции или очистку рабочей базы.
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || config('database.connections.sqlite.url')) {
            $this->markTestSkipped('Run on an isolated SQLite :memory: database.');
        }
    }

    public function test_catalog_opens_and_purpose_filter_respects_visibility(): void
    {
        $this->withoutVite();
        $category = Category::create(['name' => 'Other', 'type' => 'reagent']);
        $user = User::factory()->create(['role' => 'user']);
        $base = ['category_id' => $category->id, 'user_id' => $user->id, 'status' => 'published', 'source_fork' => 'vanilla'];
        $medicine = Reagent::create(array_merge($base, ['name' => 'TestMedicine', 'description' => 'Example', 'extra_data' => ['effectTags' => ['heals:brute']]]));
        $other = Reagent::create(array_merge($base, ['name' => 'TestOther', 'description' => 'Example']));
        $empty = Reagent::create(array_merge($base, ['name' => 'TestEmpty']));
        $draft = Reagent::create(array_merge($base, ['name' => 'TestDraft', 'status' => 'draft', 'extra_data' => ['effectTags' => ['heals:burn']]]));

        $this->get('/')->assertOk()->assertViewHas('purposes');
        $this->get('/reagents')->assertOk()->assertViewHas('reagents', fn ($page) => $page->getCollection()->pluck('id')->sort()->values()->all() === collect([$medicine->id, $other->id])->sort()->values()->all());
        $this->get('/reagents?purpose=medicine')->assertOk()->assertViewHas('reagents', fn ($page) => $page->getCollection()->pluck('id')->all() === [$medicine->id]);
        $this->get('/reagents?purpose=unknown&show_empty=1')->assertOk()->assertViewHas('reagents', fn ($page) => $page->getCollection()->pluck('id')->sort()->values()->all() === collect([$other->id, $empty->id])->sort()->values()->all());
        $this->get('/reagents?purpose=not-a-purpose')->assertSessionHasErrors('purpose');
    }
}
