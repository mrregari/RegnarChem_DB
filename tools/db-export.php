<?php

declare(strict_types=1);

require_once __DIR__ . '/db-migration-common.php';

function dbmig_export_usage(): void
{
    echo "Database JSON exporter (PHP 8.1+, PDO only)\n";
    echo "Usage: php tools/db-export.php [--output=database-export.json] [--env-file=.env] [--force]\n";
    echo "Optional connection overrides: --dsn=... --user=... --password=...\n";
}

function dbmig_write_all($handle, string $content): void
{
    $length = strlen($content);
    $written = 0;
    while ($written < $length) {
        $result = fwrite($handle, substr($content, $written));
        if ($result === false || $result === 0) {
            throw new RuntimeException('Failed to write the export file.');
        }
        $written += $result;
    }
}

try {
    $options = dbmig_parse_options($argv);
    if (isset($options['help'])) {
        dbmig_export_usage();
        exit(0);
    }

    $output = isset($options['output']) && is_string($options['output'])
        ? $options['output']
        : 'database-export.json';
    if (is_file($output) && !isset($options['force'])) {
        throw new RuntimeException(
            'Output file already exists: ' . $output . '. Use --force to replace it.'
        );
    }

    $directory = dirname($output);
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException('Cannot create output directory: ' . $directory);
    }

    $temporary = $output . '.tmp-' . getmypid();
    $pdo = dbmig_connect($options);
    $driver = dbmig_driver($pdo);
    $tables = dbmig_list_tables($pdo);

    $serverVersion = null;
    try {
        $serverVersion = (string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
    } catch (Throwable $ignored) {
        $serverVersion = null;
    }

    $handle = fopen($temporary, 'wb');
    if ($handle === false) {
        throw new RuntimeException('Cannot create temporary output file: ' . $temporary);
    }

    $header = [
        'format' => 'regnarchem-db-export',
        'format_version' => 1,
        'exported_at' => date(DATE_ATOM),
        'source' => [
            'driver' => $driver,
            'server_version' => $serverVersion,
        ],
        'table_count' => count($tables),
    ];

    $headerJson = dbmig_json_encode($header);
    $headerJson = substr($headerJson, 0, -1);
    dbmig_write_all($handle, $headerJson);
    dbmig_write_all($handle, ",\n\"tables\":[\n");

    $exportedTables = 0;
    $totalRows = 0;

    foreach ($tables as $tableIndex => $table) {
        $columns = dbmig_get_columns($pdo, $table);
        $primaryKey = dbmig_primary_key($pdo, $table, $columns);
        $quotedTable = dbmig_quote_identifier($pdo, $table);

        $countStatement = $pdo->query('SELECT COUNT(*) FROM ' . $quotedTable);
        $rowCount = (int) $countStatement->fetchColumn();
        $countStatement->closeCursor();

        if ($tableIndex > 0) {
            dbmig_write_all($handle, ",\n");
        }

        $metadata = [
            'name' => $table,
            'columns' => $columns,
            'primary_key' => $primaryKey,
            'row_count' => $rowCount,
        ];
        $metadataJson = dbmig_json_encode($metadata);
        $metadataJson = substr($metadataJson, 0, -1);
        dbmig_write_all($handle, $metadataJson . ', "rows":[');

        $sql = 'SELECT * FROM ' . $quotedTable;
        if ($primaryKey !== []) {
            $order = array_map(
                static fn (string $column): string => dbmig_quote_identifier($pdo, $column),
                $primaryKey
            );
            $sql .= ' ORDER BY ' . implode(', ', $order);
        }

        $statement = $pdo->query($sql);
        $writtenRows = 0;

        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            foreach ($columns as $column) {
                $columnName = $column['name'];
                if (!empty($column['binary']) && array_key_exists($columnName, $row) && $row[$columnName] !== null) {
                    $row[$columnName] = [
                        '__regnar_binary_base64' => base64_encode((string) $row[$columnName]),
                    ];
                }
            }

            if ($writtenRows > 0) {
                dbmig_write_all($handle, ',');
            }
            dbmig_write_all($handle, dbmig_json_encode($row));
            $writtenRows++;
        }
        $statement->closeCursor();

        if ($writtenRows !== $rowCount) {
            throw new RuntimeException(
                'Table "' . $table . '" changed during export: expected ' . $rowCount .
                ' rows, read ' . $writtenRows . '. Run the export again while the database is idle.'
            );
        }

        dbmig_write_all($handle, ']}');
        $exportedTables++;
        $totalRows += $writtenRows;
        echo '[OK] ' . $table . ': ' . $writtenRows . " rows\n";
    }

    dbmig_write_all($handle, "\n]}\n");
    if (!fclose($handle)) {
        throw new RuntimeException('Could not flush and close the export file.');
    }

    if (is_file($output)) {
        if (!isset($options['force'])) {
            @unlink($temporary);
            throw new RuntimeException('Output file appeared during export: ' . $output);
        }
        if (!unlink($output)) {
            @unlink($temporary);
            throw new RuntimeException('Cannot replace existing output file: ' . $output);
        }
    }

    if (!rename($temporary, $output)) {
        @unlink($temporary);
        throw new RuntimeException('Cannot move the completed export into place: ' . $output);
    }

    echo "\nExport complete: " . $output . "\n";
    echo 'Tables: ' . $exportedTables . '; rows: ' . $totalRows . "\n";
} catch (Throwable $exception) {
    if (isset($handle) && is_resource($handle)) {
        fclose($handle);
    }
    if (isset($temporary) && is_file($temporary)) {
        @unlink($temporary);
    }
    fwrite(STDERR, '[ERROR] ' . $exception->getMessage() . "\n");
    exit(1);
}
