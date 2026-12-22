<?php

declare(strict_types=1);

require_once __DIR__ . '/db-migration-common.php';

function dbmig_import_usage(): void
{
    echo "Database JSON importer (PHP 8.1+, PDO only)\n";
    echo "Usage: php tools/db-import.php --input=database-export.json [options]\n\n";
    echo "Options:\n";
    echo "  --mode=merge                 Upsert records; keep target-only records (default).\n";
    echo "  --mode=replace               Delete imported table contents before restoring rows.\n";
    echo "  --confirm-overwrite          Required with --mode=replace.\n";
    echo "  --dry-run                    Validate the file and schema without writing rows.\n";
    echo "  --strict                     Fail on any table/column mismatch.\n";
    echo "  --include-system-tables      Also import migrations, sessions, cache and queue tables.\n";
    echo "  --env-file=.env              Read DB settings from this environment file.\n";
    echo "  --dsn=... --user=... --password=...  Override the database connection.\n\n";
    echo "Run Laravel migrations on the destination before importing. Keep the export file private.\n";
}

function dbmig_build_insert_sql(
    PDO $pdo,
    string $table,
    array $columnNames,
    string $mode
): string {
    $quotedTable = dbmig_quote_identifier($pdo, $table);
    $quotedColumns = array_map(
        static fn (string $column): string => dbmig_quote_identifier($pdo, $column),
        $columnNames
    );
    $placeholders = implode(', ', array_fill(0, count($columnNames), '?'));

    $sql = 'INSERT INTO ' . $quotedTable .
        ' (' . implode(', ', $quotedColumns) . ') VALUES (' . $placeholders . ')';

    if ($mode === 'merge') {
        if (dbmig_driver($pdo) === 'mysql') {
            $updates = [];
            foreach ($quotedColumns as $column) {
                $updates[] = $column . ' = VALUES(' . $column . ')';
            }
            $sql .= ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
        } else {
            $sql = 'INSERT OR REPLACE INTO ' . $quotedTable .
                ' (' . implode(', ', $quotedColumns) . ') VALUES (' . $placeholders . ')';
        }
    }

    return $sql;
}

try {
    $options = dbmig_parse_options($argv);
    if (isset($options['help'])) {
        dbmig_import_usage();
        exit(0);
    }

    $input = isset($options['input']) && is_string($options['input'])
        ? $options['input']
        : '';
    if ($input === '' || !is_file($input) || !is_readable($input)) {
        throw new RuntimeException('Input JSON file is missing or unreadable. Use --input=path/to/export.json.');
    }

    $mode = isset($options['mode']) && is_string($options['mode']) ? $options['mode'] : 'merge';
    if (!in_array($mode, ['merge', 'replace'], true)) {
        throw new RuntimeException('Invalid --mode. Use merge or replace.');
    }
    if ($mode === 'replace' && !isset($options['confirm-overwrite'])) {
        throw new RuntimeException(
            'Replace mode is destructive. Add --confirm-overwrite after making a backup of the target database.'
        );
    }

    $strict = isset($options['strict']);
    $dryRun = isset($options['dry-run']);
    $includeSystem = isset($options['include-system-tables']);

    $pdo = dbmig_connect($options);
    $driver = dbmig_driver($pdo);
    $destinationTables = dbmig_list_tables($pdo);
    $destinationSchema = [];
    foreach ($destinationTables as $table) {
        $destinationSchema[$table] = dbmig_get_columns($pdo, $table);
    }

    $handle = fopen($input, 'rb');
    if ($handle === false) {
        throw new RuntimeException('Cannot open input JSON file: ' . $input);
    }

    if ($driver === 'mysql') {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    } else {
        $pdo->exec('PRAGMA foreign_keys = OFF');
    }

    $pdo->beginTransaction();

    $current = null;
    $stats = [
        'tables_seen' => 0,
        'tables_imported' => 0,
        'tables_skipped' => 0,
        'rows_read' => 0,
        'rows_written' => 0,
    ];

    try {
        $reader = new DbMigrationJsonReader($handle);

        $onTableStart = static function (
            string $table,
            array $sourceColumns,
            array $sourcePrimaryKey,
            int $expectedRows
        ) use (
            $pdo,
            $destinationSchema,
            $mode,
            $strict,
            $dryRun,
            $includeSystem,
            &$current,
            &$stats
        ): void {
            $stats['tables_seen']++;
            if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                throw new RuntimeException('Unsafe table name in export: ' . $table);
            }

            $current = [
                'name' => $table,
                'expected' => $expectedRows,
                'seen' => 0,
                'skip' => false,
                'statement' => null,
                'columns' => [],
                'binary_columns' => [],
            ];

            if (!$includeSystem && dbmig_is_system_table($table)) {
                $current['skip'] = true;
                $stats['tables_skipped']++;
                echo '[SKIP] ' . $table . ': Laravel system/runtime table (use --include-system-tables to include it)' . "\n";
                return;
            }

            if (!array_key_exists($table, $destinationSchema)) {
                if ($strict) {
                    throw new RuntimeException('Destination database does not contain table "' . $table . '".');
                }
                $current['skip'] = true;
                $stats['tables_skipped']++;
                echo '[SKIP] ' . $table . ': table does not exist in destination schema' . "\n";
                return;
            }

            $sourceNames = [];
            $sourceBinary = [];
            foreach ($sourceColumns as $column) {
                if (!is_array($column) || !isset($column['name']) || !is_string($column['name'])) {
                    throw new RuntimeException('Invalid column metadata for table "' . $table . '".');
                }
                $sourceNames[] = $column['name'];
                if (!empty($column['binary'])) {
                    $sourceBinary[$column['name']] = true;
                }
            }

            $destinationColumns = $destinationSchema[$table];
            $destinationByName = [];
            foreach ($destinationColumns as $column) {
                $destinationByName[$column['name']] = $column;
            }

            $mapped = [];
            foreach ($sourceNames as $name) {
                if (isset($destinationByName[$name]) && empty($destinationByName[$name]['generated'])) {
                    $mapped[] = $name;
                }
            }

            $sourceOnly = array_values(array_diff($sourceNames, array_keys($destinationByName)));
            $destinationOnly = array_values(array_diff(array_keys($destinationByName), $sourceNames));
            if ($strict && ($sourceOnly !== [] || $destinationOnly !== [])) {
                throw new RuntimeException(
                    'Schema mismatch for "' . $table . '". Source-only columns: ' .
                    implode(', ', $sourceOnly) . '; destination-only columns: ' .
                    implode(', ', $destinationOnly) . '.'
                );
            }

            foreach ($destinationColumns as $column) {
                if (
                    !in_array($column['name'], $mapped, true) &&
                    empty($column['nullable']) &&
                    $column['default'] === null &&
                    empty($column['auto_increment']) &&
                    empty($column['generated'])
                ) {
                    throw new RuntimeException(
                        'Cannot import "' . $table . '": required destination column "' .
                        $column['name'] . '" is missing from the export and has no default.'
                    );
                }
            }

            if ($mapped === [] && $expectedRows > 0) {
                if ($strict) {
                    throw new RuntimeException('No compatible columns found for table "' . $table . '".');
                }
                $current['skip'] = true;
                $stats['tables_skipped']++;
                echo '[SKIP] ' . $table . ': no compatible columns' . "\n";
                return;
            }

            if ($mode === 'replace' && !$dryRun) {
                $pdo->exec('DELETE FROM ' . dbmig_quote_identifier($pdo, $table));
            }

            $current['columns'] = $mapped;
            $current['binary_columns'] = $sourceBinary;
            $current['skip'] = false;

            if (!$dryRun && $mapped !== []) {
                $sql = dbmig_build_insert_sql($pdo, $table, $mapped, $mode);
                $current['statement'] = $pdo->prepare($sql);
            }

            $stats['tables_imported']++;
        };

        $onRow = static function (array $row) use (
            &$current,
            &$stats,
            $dryRun
        ): void {
            if ($current === null) {
                throw new RuntimeException('A row was encountered outside a table entry.');
            }

            $current['seen']++;
            $stats['rows_read']++;

            if ($current['skip'] || $dryRun || $current['statement'] === null) {
                return;
            }

            $values = [];
            foreach ($current['columns'] as $column) {
                $value = array_key_exists($column, $row) ? $row[$column] : null;
                if (
                    isset($current['binary_columns'][$column]) &&
                    is_array($value) &&
                    array_key_exists('__regnar_binary_base64', $value)
                ) {
                    $decoded = base64_decode((string) $value['__regnar_binary_base64'], true);
                    if ($decoded === false) {
                        throw new RuntimeException(
                            'Invalid base64 value in binary column "' . $column . '".'
                        );
                    }
                    $value = $decoded;
                }
                $values[] = $value;
            }

            $current['statement']->execute($values);
            $stats['rows_written']++;
        };

        $onTableEnd = static function (string $table, int $readRows) use (
            &$current,
            &$stats
        ): void {
            if ($current === null || $current['name'] !== $table || $current['seen'] !== $readRows) {
                throw new RuntimeException('Internal row counter mismatch for table "' . $table . '".');
            }
            if (!$current['skip']) {
                echo '[OK] ' . $table . ': ' . $readRows . " rows\n";
            }
            $current = null;
        };

        $documentStats = $reader->readDocument($onTableStart, $onRow, $onTableEnd);
        fclose($handle);

        if ($dryRun) {
            $pdo->rollBack();
            echo "\nDry run complete; no database changes were committed.\n";
        } else {
            $pdo->commit();
            echo "\nImport transaction committed.\n";
        }

        echo 'JSON tables: ' . $documentStats['table_count'] . "\n";
        echo 'Imported tables: ' . $stats['tables_imported'] .
            '; skipped tables: ' . $stats['tables_skipped'] . "\n";
        echo 'Rows read: ' . $stats['rows_read'] .
            '; rows written: ' . $stats['rows_written'] . "\n";
        if ($mode === 'merge') {
            echo "Mode: merge (target-only rows are kept; matching keys are updated).\n";
        } else {
            echo "Mode: replace (contents of imported non-system tables were replaced).\n";
        }
    } catch (Throwable $exception) {
        if (is_resource($handle)) {
            fclose($handle);
        }
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    } finally {
        if ($driver === 'mysql') {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        } else {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    }
} catch (Throwable $exception) {
    fwrite(STDERR, '[ERROR] ' . $exception->getMessage() . "\n");
    exit(1);
}
