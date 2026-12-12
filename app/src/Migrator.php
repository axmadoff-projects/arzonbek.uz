<?php
declare(strict_types=1);

namespace App;

use PDO;

/** Applies migrations/NNN_name.sql once each, in order. */
final class Migrator
{
    public function __construct(private PDO $db, private string $dir)
    {
    }

    /** @return list<string> applied file names */
    public function run(): array
    {
        $this->db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(190) PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $done = $this->db->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
        $files = glob($this->dir . '/*.sql') ?: [];
        sort($files, SORT_STRING);
        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }
            foreach (self::split((string) file_get_contents($file)) as $sql) {
                $this->db->exec($sql);
            }
            $this->db->prepare('INSERT INTO schema_migrations (name, applied_at) VALUES (?, NOW())')->execute([$name]);
            $applied[] = $name;
        }
        return $applied;
    }

    /** Splits a file into statements on ";" at line end. Comments starting with "--" are dropped. @return list<string> */
    public static function split(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $parts = preg_split('/;\s*$/m', $sql) ?: [];
        return array_values(array_filter(array_map('trim', $parts), static fn ($s) => $s !== ''));
    }
}
