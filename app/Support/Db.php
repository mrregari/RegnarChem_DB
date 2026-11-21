<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Мелкие помощники для SQL, который отличается между СУБД (SQLite, MySQL/MariaDB, PostgreSQL). */
final class Db
{
    /** Выражение, превращающее столбец (в том числе json) в текст для LIKE. */
    public static function text(string $column): string
    {
        $driver = DB::connection()->getDriverName();

        return in_array($driver, ['mysql', 'mariadb'], true)
            ? "CAST({$column} AS CHAR)"
            : "CAST({$column} AS TEXT)";
    }
}
