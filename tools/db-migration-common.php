<?php

declare(strict_types=1);

/**
 * Shared helpers for the standalone database JSON migration scripts.
 * Compatible with PHP 8.1+ and PDO; no Composer packages are required.
 */

function dbmig_parse_options(array $argv): array
{
    $options = [];
    for ($i = 1, $count = count($argv); $i < $count; $i++) {
        $argument = $argv[$i];
        if (substr($argument, 0, 2) !== '--') {
            throw new InvalidArgumentException('Unexpected argument: ' . $argument);
        }

        $argument = substr($argument, 2);
        if (strpos($argument, '=') !== false) {
            [$key, $value] = explode('=', $argument, 2);
            $options[$key] = $value;
            continue;
        }

        if (isset($argv[$i + 1]) && substr($argv[$i + 1], 0, 2) !== '--') {
            $options[$argument] = $argv[++$i];
        } else {
            $options[$argument] = true;
        }
    }

    return $options;
}

function dbmig_load_env(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        return [];
    }

    $values = [];
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return [];
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (strpos($line, 'export ') === 0) {
            $line = substr($line, 7);
        }

        $separator = strpos($line, '=');
        if ($separator === false) {
            continue;
        }

        $key = trim(substr($line, 0, $separator));
        $value = trim(substr($line, $separator + 1));
        if ($key === '') {
            continue;
        }

        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'")) {
            $quote = $value[0];
            $end = strrpos($value, $quote);
            if ($end !== false && $end > 0) {
                $value = substr($value, 1, $end - 1);
                if ($quote === '"') {
                    $value = stripcslashes($value);
                }
            }
        } else {
            $comment = strpos($value, ' #');
            if ($comment !== false) {
                $value = rtrim(substr($value, 0, $comment));
            }
        }

        $values[$key] = $value;
    }

    return $values;
}

function dbmig_config_value(string $key, array $env, array $options, string $option = ''): ?string
{
    if ($option !== '' && isset($options[$option]) && is_string($options[$option])) {
        return $options[$option];
    }

    $processValue = getenv($key);
    if ($processValue !== false) {
        return (string) $processValue;
    }

    return array_key_exists($key, $env) ? (string) $env[$key] : null;
}

function dbmig_connect(array $options): PDO
{
    $envPath = isset($options['env-file']) && is_string($options['env-file'])
        ? $options['env-file']
        : '.env';
    $env = dbmig_load_env($envPath);

    $dsn = dbmig_config_value('DB_DSN', $env, $options, 'dsn');
    $username = dbmig_config_value('DB_USERNAME', $env, $options, 'user') ?? '';
    $password = dbmig_config_value('DB_PASSWORD', $env, $options, 'password') ?? '';

    $pdoOptions = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ];

    if ($dsn === null || $dsn === '') {
        $connection = dbmig_config_value('DB_CONNECTION', $env, $options) ?? 'mysql';

        if ($connection === 'mysql' || $connection === 'mariadb') {
            $host = dbmig_config_value('DB_HOST', $env, $options) ?? '127.0.0.1';
            $port = dbmig_config_value('DB_PORT', $env, $options) ?? '3306';
            $database = dbmig_config_value('DB_DATABASE', $env, $options);
            $charset = dbmig_config_value('DB_CHARSET', $env, $options) ?? 'utf8mb4';
            $socket = dbmig_config_value('DB_SOCKET', $env, $options);

            if ($database === null || $database === '') {
                throw new RuntimeException('DB_DATABASE is missing in ' . $envPath . '.');
            }

            $dsn = $socket !== null && $socket !== ''
                ? 'mysql:unix_socket=' . $socket . ';dbname=' . $database . ';charset=' . $charset
                : 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $database . ';charset=' . $charset;

            if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
                $pdoOptions[constant('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')] = false;
            }
        } elseif ($connection === 'sqlite') {
            $database = dbmig_config_value('DB_DATABASE', $env, $options);
            if ($database === null || $database === '') {
                throw new RuntimeException('DB_DATABASE is missing for the SQLite connection.');
            }
            if ($database !== ':memory:' && !is_file($database)) {
                if (!strpos($database, ':') && !preg_match('/^[A-Za-z]:[\\\\\/]/', $database)) {
                    $database = getcwd() . DIRECTORY_SEPARATOR . $database;
                }
                if (!is_file($database)) {
                    throw new RuntimeException('SQLite file does not exist: ' . $database . '.');
                }
            }
            $dsn = 'sqlite:' . $database;
        } else {
            throw new RuntimeException(
                'Unsupported DB_CONNECTION "' . $connection . '". Supported drivers: mysql, mariadb and sqlite.'
            );
        }
    }

    $pdo = new PDO($dsn, $username, $password, $pdoOptions);
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'mysql' && defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
        $pdo->setAttribute(constant('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY'), false);
    }
    if (!in_array($driver, ['mysql', 'sqlite'], true)) {
        throw new RuntimeException('Unsupported PDO driver "' . $driver . '". Use MySQL/MariaDB or SQLite.');
    }

    return $pdo;
}

function dbmig_driver(PDO $pdo): string
{
    return (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
}

function dbmig_quote_identifier(PDO $pdo, string $identifier): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
        throw new InvalidArgumentException('Unsafe database identifier: ' . $identifier);
    }

    $quote = dbmig_driver($pdo) === 'mysql' ? chr(96) : '"';
    return $quote . $identifier . $quote;
}

function dbmig_list_tables(PDO $pdo): array
{
    if (dbmig_driver($pdo) === 'mysql') {
        $statement = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
        $tables = [];
        while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
            $tables[] = (string) $row[0];
        }
    } else {
        $statement = $pdo->query(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"
        );
        $tables = array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    sort($tables, SORT_STRING);
    return $tables;
}

function dbmig_get_columns(PDO $pdo, string $table): array
{
    $quotedTable = dbmig_quote_identifier($pdo, $table);
    $columns = [];

    if (dbmig_driver($pdo) === 'mysql') {
        $statement = $pdo->query('SHOW COLUMNS FROM ' . $quotedTable);
        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            $type = (string) $row['Type'];
            $extra = strtolower((string) ($row['Extra'] ?? ''));
            $columns[] = [
                'name' => (string) $row['Field'],
                'type' => $type,
                'nullable' => strtoupper((string) $row['Null']) === 'YES',
                'default' => $row['Default'],
                'primary' => strtoupper((string) $row['Key']) === 'PRI',
                'auto_increment' => strpos($extra, 'auto_increment') !== false,
                'generated' => strpos($extra, 'generated') !== false,
                'binary' => (bool) preg_match('/\b(binary|varbinary|tinyblob|blob|mediumblob|longblob|geometry|point|linestring|polygon)\b/i', $type),
            ];
        }
    } else {
        $statement = $pdo->query('PRAGMA table_info(' . $quotedTable . ')');
        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            $type = (string) ($row['type'] ?? '');
            $columns[] = [
                'name' => (string) $row['name'],
                'type' => $type,
                'nullable' => (int) $row['notnull'] === 0,
                'default' => $row['dflt_value'],
                'primary' => (int) $row['pk'] > 0,
                'auto_increment' => ((int) $row['pk'] > 0 && strtoupper(trim($type)) === 'INTEGER'),
                'generated' => false,
                'binary' => (bool) preg_match('/\b(blob|binary|varbinary)\b/i', $type),
            ];
        }
    }

    return $columns;
}

function dbmig_primary_key(PDO $pdo, string $table, array $columns): array
{
    if (dbmig_driver($pdo) === 'mysql') {
        $statement = $pdo->query(
            'SHOW INDEX FROM ' . dbmig_quote_identifier($pdo, $table) . " WHERE Key_name = 'PRIMARY'"
        );
        $keys = [];
        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            $keys[(int) $row['Seq_in_index']] = (string) $row['Column_name'];
        }
        ksort($keys);
        return array_values($keys);
    }

    $keys = [];
    foreach ($columns as $column) {
        if (!empty($column['primary'])) {
            $keys[] = $column['name'];
        }
    }

    return $keys;
}

function dbmig_json_encode($value): string
{
    return json_encode(
        $value,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    );
}

function dbmig_is_system_table(string $table): bool
{
    return in_array($table, [
        'migrations',
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
        'sessions',
        'password_reset_tokens',
    ], true);
}

/**
 * Small buffered JSON reader. It decodes one row at a time, so importing a
 * large equipment_items table does not require loading the whole export file.
 */
final class DbMigrationJsonReader
{
    private string $buffer = '';
    private int $position = 0;
    private bool $eof = false;

    public function __construct(private $handle)
    {
    }

    private function fill(): void
    {
        if ($this->position < strlen($this->buffer) || $this->eof) {
            return;
        }

        $chunk = fread($this->handle, 65536);
        if ($chunk === false || $chunk === '') {
            $this->buffer = '';
            $this->position = 0;
            $this->eof = true;
            return;
        }

        $this->buffer = $chunk;
        $this->position = 0;
    }

    private function peek(): ?string
    {
        $this->fill();
        if ($this->position >= strlen($this->buffer)) {
            return null;
        }

        return $this->buffer[$this->position];
    }

    private function next(): ?string
    {
        $character = $this->peek();
        if ($character !== null) {
            $this->position++;
        }
        return $character;
    }

    public function skipWhitespace(): void
    {
        while (($character = $this->peek()) !== null && preg_match('/\s/', $character)) {
            $this->next();
        }
    }

    public function expect(string $expected): void
    {
        $this->skipWhitespace();
        $actual = $this->next();
        if ($actual !== $expected) {
            throw new RuntimeException(
                'Invalid JSON export: expected "' . $expected . '", got ' . var_export($actual, true) . '.'
            );
        }
    }

    public function consume(string $character): bool
    {
        $this->skipWhitespace();
        if ($this->peek() !== $character) {
            return false;
        }
        $this->next();
        return true;
    }

    public function readRawValue(): string
    {
        $this->skipWhitespace();
        $first = $this->peek();
        if ($first === null) {
            throw new RuntimeException('Unexpected end of JSON export.');
        }

        $raw = '';
        if ($first === '"') {
            $escaped = false;
            while (($character = $this->next()) !== null) {
                $raw .= $character;
                if ($escaped) {
                    $escaped = false;
                } elseif ($character === '\\') {
                    $escaped = true;
                } elseif ($character === '"') {
                    return $raw;
                }
            }
            throw new RuntimeException('Unterminated JSON string.');
        }

        if ($first === '{' || $first === '[') {
            $depth = 0;
            $inString = false;
            $escaped = false;
            while (($character = $this->next()) !== null) {
                $raw .= $character;
                if ($inString) {
                    if ($escaped) {
                        $escaped = false;
                    } elseif ($character === '\\') {
                        $escaped = true;
                    } elseif ($character === '"') {
                        $inString = false;
                    }
                    continue;
                }

                if ($character === '"') {
                    $inString = true;
                } elseif ($character === '{' || $character === '[') {
                    $depth++;
                } elseif ($character === '}' || $character === ']') {
                    $depth--;
                    if ($depth === 0) {
                        return $raw;
                    }
                }
            }
            throw new RuntimeException('Unterminated JSON object or array.');
        }

        while (($character = $this->peek()) !== null) {
            if ($character === ',' || $character === ']' || $character === '}' || preg_match('/\s/', $character)) {
                break;
            }
            $raw .= $this->next();
        }

        if ($raw === '') {
            throw new RuntimeException('Invalid JSON value.');
        }
        return $raw;
    }

    public function readString(): string
    {
        $value = json_decode($this->readRawValue(), true, 512, JSON_THROW_ON_ERROR);
        if (!is_string($value)) {
            throw new RuntimeException('Invalid JSON export: object key must be a string.');
        }
        return $value;
    }

    public function assertEnd(): void
    {
        $this->skipWhitespace();
        if ($this->peek() !== null) {
            throw new RuntimeException('Unexpected data after the JSON export document.');
        }
    }

    public function readDocument(callable $onTableStart, callable $onRow, callable $onTableEnd): array
    {
        $this->expect('{');
        $first = true;
        $format = null;
        $version = null;
        $tablesFound = false;
        $tableCount = 0;

        while (true) {
            $this->skipWhitespace();
            if ($this->consume('}')) {
                break;
            }
            if (!$first) {
                $this->expect(',');
            }
            $first = false;

            $key = $this->readString();
            $this->expect(':');

            if ($key === 'tables') {
                if ($format !== 'regnarchem-db-export' || $version !== 1) {
                    throw new RuntimeException('Unsupported or invalid database export format/version.');
                }
                $tablesFound = true;
                $tableCount = $this->readTables($onTableStart, $onRow, $onTableEnd);
            } else {
                $raw = $this->readRawValue();
                if ($key === 'format') {
                    $format = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                } elseif ($key === 'format_version') {
                    $version = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                }
            }
        }

        if (!$tablesFound) {
            throw new RuntimeException('The JSON export does not contain a tables array.');
        }
        if ($format !== 'regnarchem-db-export' || $version !== 1) {
            throw new RuntimeException('Unsupported or invalid database export format/version.');
        }

        $this->assertEnd();
        return ['table_count' => $tableCount, 'format_version' => $version];
    }

    private function readTables(callable $onTableStart, callable $onRow, callable $onTableEnd): int
    {
        $this->expect('[');
        $first = true;
        $tableCount = 0;

        while (true) {
            $this->skipWhitespace();
            if ($this->consume(']')) {
                break;
            }
            if (!$first) {
                $this->expect(',');
            }
            $first = false;

            $this->readTable($onTableStart, $onRow, $onTableEnd);
            $tableCount++;
        }

        return $tableCount;
    }

    private function readTable(callable $onTableStart, callable $onRow, callable $onTableEnd): void
    {
        $this->expect('{');
        $first = true;
        $name = null;
        $columns = null;
        $primaryKey = [];
        $rowCount = null;
        $started = false;
        $readRows = 0;

        while (true) {
            $this->skipWhitespace();
            if ($this->consume('}')) {
                break;
            }
            if (!$first) {
                $this->expect(',');
            }
            $first = false;

            $key = $this->readString();
            $this->expect(':');

            if ($key === 'rows') {
                if (!is_string($name) || !is_array($columns) || !is_int($rowCount)) {
                    throw new RuntimeException('Table metadata must precede its rows array.');
                }
                $onTableStart($name, $columns, $primaryKey, $rowCount);
                $started = true;
                $this->expect('[');
                $firstRow = true;

                while (true) {
                    $this->skipWhitespace();
                    if ($this->consume(']')) {
                        break;
                    }
                    if (!$firstRow) {
                        $this->expect(',');
                    }
                    $firstRow = false;

                    $row = json_decode($this->readRawValue(), true, 512, JSON_THROW_ON_ERROR);
                    if (!is_array($row)) {
                        throw new RuntimeException('A table row must be a JSON object.');
                    }
                    $onRow($row);
                    $readRows++;
                }
            } else {
                $raw = $this->readRawValue();
                $value = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
                if ($key === 'name') {
                    $name = is_string($value) ? $value : null;
                } elseif ($key === 'columns') {
                    $columns = is_array($value) ? $value : null;
                } elseif ($key === 'primary_key') {
                    $primaryKey = is_array($value) ? $value : [];
                } elseif ($key === 'row_count') {
                    $rowCount = is_int($value) ? $value : null;
                }
            }
        }

        if (!$started) {
            throw new RuntimeException('Table entry is missing its rows array or metadata.');
        }
        if ($readRows !== $rowCount) {
            throw new RuntimeException(
                'Row count mismatch for table "' . $name . '": expected ' . $rowCount . ', read ' . $readRows . '.'
            );
        }
        $onTableEnd($name, $readRows);
    }
}
