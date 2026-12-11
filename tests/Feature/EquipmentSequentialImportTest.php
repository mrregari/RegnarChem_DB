<?php

namespace Tests\Feature;

use App\Models\EquipmentItem;
use App\Support\DataFreshness;
use App\Support\EquipmentForkExports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class EquipmentSequentialImportTest extends TestCase
{
    use RefreshDatabase;

    private string $originalStorage;
    private string $temporaryStorage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalStorage = storage_path();
        $this->temporaryStorage = sys_get_temp_dir().'/equipment-test-'.bin2hex(random_bytes(8));
        $this->app->useStoragePath($this->temporaryStorage);
        mkdir(storage_path('app'), 0775, true);
        config(['game_sources' => [
            'vanilla' => ['repo' => 'example/game', 'branch' => 'master'],
            'child' => ['repo' => 'example/child', 'branch' => 'master'],
        ], 'extractors.python' => '/missing-test-python']);
    }

    protected function tearDown(): void
    {
        if (isset($this->temporaryStorage)) {
            $this->app->useStoragePath($this->originalStorage);
            File::deleteDirectory($this->temporaryStorage);
        }
        parent::tearDown();
    }

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:' || config('database.connections.sqlite.url')) {
            $this->markTestSkipped('Нужна отдельная SQLite :memory:.');
        }
    }

    private function fixture(string $fork, array $items, int $failed = 0): string
    {
        $path = storage_path('app/input-'.$fork.'.json');
        $data = ['selection_profile' => 'functional_equipment_v2', 'items' => $items, 'reports' => [[
            'fork' => $fork, 'repo' => config('game_sources.'.$fork.'.repo'), 'branch' => 'master',
            'files' => 2, 'items' => count($items), 'failed_files' => $failed, 'truncated' => false,
        ]]];
        file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));
        return $path;
    }

    public function test_verified_fork_is_saved_and_reused_without_network(): void
    {
        $item = ['source_fork' => 'vanilla', 'prototype_id' => 'FixtureTool', 'name' => 'Инструмент', 'category' => 'tool'];
        $path = $this->fixture('vanilla', [$item]);
        $this->artisan('equipment:sync', ['--fork' => 'vanilla', '--file' => $path])->assertExitCode(0);
        $snapshot = EquipmentForkExports::path('vanilla');
        $this->assertFileExists($snapshot);
        $this->assertDatabaseHas('equipment_items', ['source_fork' => 'vanilla', 'prototype_id' => 'FixtureTool']);
        $this->assertSame('stale', DataFreshness::status('equipment')['state']);
        $this->assertFalse(EquipmentForkExports::auditDirectory(['vanilla', 'child'])['complete']);
        $before = file_get_contents($snapshot);

        // Ошибка чтения нового источника не должна менять прежнюю запись или выгрузку.
        $path = $this->fixture('vanilla', [array_replace($item, ['name' => 'Ошибка'])], 1);
        $this->artisan('equipment:sync', ['--fork' => 'vanilla', '--file' => $path])->assertExitCode(1);
        $this->assertSame($before, file_get_contents($snapshot));
        $this->assertDatabaseHas('equipment_items', ['prototype_id' => 'FixtureTool', 'name' => 'Инструмент']);

        EquipmentItem::query()->where('source_fork', 'vanilla')->delete();
        $this->artisan('equipment:sync', ['--fork' => 'vanilla', '--resume' => true])->assertExitCode(0);
        $this->assertDatabaseHas('equipment_items', ['source_fork' => 'vanilla', 'prototype_id' => 'FixtureTool']);
        $this->assertSame($before, file_get_contents($snapshot));

        $path = $this->fixture('child', []);
        $this->artisan('equipment:sync', ['--fork' => 'child', '--file' => $path])->assertExitCode(0);
        $report = EquipmentForkExports::auditDirectory(['vanilla', 'child']);
        $this->assertTrue($report['complete']);
        $this->assertSame(['child' => 0, 'vanilla' => 1], $report['sources']);
    }
}
