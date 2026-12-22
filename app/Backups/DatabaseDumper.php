<?php

namespace App\Backups;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Pdo\Mysql;
use RuntimeException;

/**
 * Writes the whole database as SQL (structure + data), in PHP so it needs no mysqldump on the server.
 * MySQL/MariaDB in production, SQLite in development and tests; the dump restores on the same engine.
 * Tables named in $withoutData keep their structure but none of their rows (logs, sessions, cache).
 * Each row is written as it is read, so the size of a table does not count against PHP's memory limit.
 */
class DatabaseDumper
{
    private const ROWS_PER_INSERT = 100;

    /** An INSERT ends sooner than ROWS_PER_INSERT once it is this long: the restore sends each one whole. */
    private const BYTES_PER_INSERT = 1048576;

    /** @var list<string> */
    private array $withoutData = [];

    /**
     * @param  list<string>  $withoutData  tables written empty
     * @return int tables written
     */
    public function dump(string $path, ?string $connection = null, array $withoutData = []): int
    {
        $this->withoutData = $withoutData;
        $db = DB::connection($connection);
        $out = fopen($path, 'wb');

        if ($out === false) {
            throw new RuntimeException("Cannot write {$path}.");
        }

        @chmod($path, 0600);

        try {
            $tables = match ($db->getDriverName()) {
                'mysql', 'mariadb' => $this->dumpMysql($db, $out),
                'sqlite' => $this->dumpSqlite($db, $out),
                default => throw new RuntimeException("Backups do not support the {$db->getDriverName()} database driver."),
            };
        } finally {
            fclose($out);
        }

        return $tables;
    }

    /** @param  resource  $out */
    private function dumpMysql(Connection $db, $out): int
    {
        $tables = collect($db->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))
            ->map(fn (object $row) => array_values((array) $row)[0])
            ->all();

        $this->write($out, $this->header($db)."SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");

        foreach ($tables as $table) {
            $create = array_values((array) $db->selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $table).'`'))[1];

            $this->write($out, "DROP TABLE IF EXISTS `{$table}`;\n{$create};\n\n");
            $this->rows($db, $out, $table, fn (string $name) => '`'.str_replace('`', '``', $name).'`');
        }

        $this->write($out, "SET FOREIGN_KEY_CHECKS = 1;\n");

        return count($tables);
    }

    /** @param  resource  $out */
    private function dumpSqlite(Connection $db, $out): int
    {
        $tables = $db->select("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
        $indexes = $db->select("SELECT sql FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL ORDER BY name");
        $quote = fn (string $name) => '"'.str_replace('"', '""', $name).'"';

        $this->write($out, $this->header($db)."PRAGMA foreign_keys = OFF;\nBEGIN TRANSACTION;\n\n");

        foreach ($tables as $table) {
            $this->write($out, 'DROP TABLE IF EXISTS '.$quote($table->name).";\n{$table->sql};\n\n");
            $this->rows($db, $out, $table->name, $quote);
        }

        foreach ($indexes as $index) {
            $this->write($out, "{$index->sql};\n");
        }

        $this->write($out, "\nCOMMIT;\nPRAGMA foreign_keys = ON;\n");

        return count($tables);
    }

    /**
     * @param  resource  $out
     * @param  callable(string): string  $quote
     */
    private function rows(Connection $db, $out, string $table, callable $quote): void
    {
        if (in_array($table, $this->withoutData, true)) {
            return;
        }

        $pdo = $db->getPdo();
        $insert = null;
        $rows = $bytes = 0; // in the INSERT being written

        foreach ($this->stream($db, $table) as $row) {
            $insert ??= 'INSERT INTO '.$quote($table).' ('.implode(', ', array_map($quote, array_keys($row))).") VALUES\n";
            $values = '('.implode(', ', array_map(fn ($value) => match (true) {
                $value === null => 'NULL',
                is_bool($value) => $value ? '1' : '0',
                is_int($value), is_float($value) => (string) $value,
                default => $pdo->quote((string) $value),
            }, $row)).')';

            $this->write($out, $rows === 0 ? $insert : ",\n");
            $this->write($out, $values);
            $rows++;
            $bytes += strlen($values);

            if ($rows === self::ROWS_PER_INSERT || $bytes >= self::BYTES_PER_INSERT) {
                $this->write($out, ";\n");
                $rows = $bytes = 0;
            }
        }

        if ($insert !== null) {
            $this->write($out, $rows > 0 ? ";\n\n" : "\n");
        }
    }

    /**
     * One row at a time. MySQL's driver otherwise copies the whole result into PHP's memory before the first row is
     * read, whatever cursor() does with it after; no other query may run on the connection until the last row is read.
     *
     * @return iterable<array<string, mixed>>
     */
    private function stream(Connection $db, string $table): iterable
    {
        $mysql = in_array($db->getDriverName(), ['mysql', 'mariadb'], true);
        $pdo = $db->getReadPdo();

        if ($mysql) {
            $pdo->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, false);
        }

        try {
            foreach ($db->table($table)->cursor() as $row) {
                yield (array) $row;
            }
        } finally {
            if ($mysql) {
                $pdo->setAttribute(Mysql::ATTR_USE_BUFFERED_QUERY, true);
            }
        }
    }

    private function header(Connection $db): string
    {
        return sprintf("-- %s database backup\n-- Database: %s (%s)\n-- Created: %s\n\n", config('app.name'), $db->getDatabaseName(), $db->getDriverName(), now()->toIso8601String());
    }

    /** @param  resource  $out */
    private function write($out, string $sql): void
    {
        if (fwrite($out, $sql) === false) {
            throw new RuntimeException('Cannot write the database dump (disk full?).');
        }
    }
}
