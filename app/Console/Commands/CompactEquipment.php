<?php

namespace App\Console\Commands;

use App\Support\EquipmentCompactor;
use App\Support\EquipmentDeduplicator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class CompactEquipment extends Command
{
    protected $signature = 'equipment:compact
        {--dry-run : Только показать, сколько удалится и сожмётся (изменения откатываются)}
        {--no-optimize : Не запускать OPTIMIZE TABLE / VACUUM после очистки}';

    protected $description = 'Сжимает components уже сохранённой экипировки и удаляет дубликаты записей родительских форков';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $registry = config('game_sources', []);
        $before = $this->bytes();
        $shrunk = $removed = 0;

        try {
            // Реальный запуск фиксирует изменения небольшими порциями: одна гигантская транзакция
            // требует места под журнал отката и сама упирается в «table is full». Команда идемпотентна.
            if ($dry) DB::beginTransaction();

            // 1. Урезаем components и считаем отпечатки.
            DB::table('equipment_items')->orderBy('id')->chunkById(200, function ($rows) use (&$shrunk): void {
                foreach ($rows as $row) {
                    $item = (array) $row;
                    foreach (['parent_ids', 'slots', 'tags', 'components'] as $field) {
                        $decoded = json_decode((string) ($item[$field] ?? '[]'), true);
                        $item[$field] = is_array($decoded) ? $decoded : [];
                    }
                    $prepared = EquipmentCompactor::prepare($item);
                    $components = json_encode($prepared['components'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    if (strlen($components) < strlen((string) $row->components)) $shrunk++;
                    DB::table('equipment_items')->where('id', $row->id)->update([
                        'components' => $components,
                        'content_hash' => $prepared['content_hash'],
                    ]);
                }
            });

            // 2. Предки обрабатываются раньше потомков (порядок реестра), поэтому сравниваем с уже очищенными.
            foreach (array_keys($registry) as $fork) {
                $ancestors = EquipmentDeduplicator::ancestors($fork, $registry);
                if ($ancestors === []) continue;
                DB::table('equipment_items')->where('source_fork', $fork)->orderBy('id')
                    ->chunkById(200, function ($rows) use ($fork, $ancestors, &$removed): void {
                        $inherited = EquipmentDeduplicator::inherited($ancestors, $rows->pluck('prototype_id')->all());
                        $drop = [];
                        foreach ($rows as $row) {
                            $parent = $inherited[$row->prototype_id] ?? null;
                            if (EquipmentDeduplicator::isDuplicate($row->content_hash, $parent)) $drop[$row->prototype_id] = $parent['id'];
                        }
                        if ($drop) $removed += EquipmentDeduplicator::dropOwn($fork, $drop);
                    });
            }

            $after = $this->bytes();
            if ($dry) DB::rollBack();
        } catch (Throwable $exception) {
            if ($dry && DB::transactionLevel() > 0) DB::rollBack();
            report($exception);
            $this->error('Сжатие прервано: '.substr($exception->getMessage(), 0, 300));
            if (str_contains($exception->getMessage(), '1114')) {
                $this->line('На сервере БД закончилось место. Увеличьте том БД (или освободите место), затем запустите команду снова: уже обработанные записи не пересчитываются.');
            }
            return self::FAILURE;
        }

        $this->info(sprintf('%sСжато записей: %d; удалено дублей: %d; components: %s → %s.',
            $dry ? '[dry-run] ' : '', $shrunk, $removed, $this->human($before), $this->human($after)));

        if (!$dry && !$this->option('no-optimize')) {
            // Без этого файл таблицы не уменьшается: освободившиеся страницы остаются за таблицей.
            $driver = DB::connection()->getDriverName();
            try {
                if ($driver === 'mysql' || $driver === 'mariadb') DB::statement('OPTIMIZE TABLE equipment_items');
                elseif ($driver === 'sqlite') DB::statement('VACUUM');
                $this->line('Место в БД освобождено ('.$driver.').');
            } catch (Throwable $exception) {
                $this->warn('Не удалось освободить место автоматически: '.$exception->getMessage());
            }
        }
        return self::SUCCESS;
    }

    private function bytes(): int
    {
        return (int) DB::table('equipment_items')->sum(DB::raw('LENGTH(components)'));
    }

    private function human(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' МБ' : round($bytes / 1024).' КБ';
    }
}
