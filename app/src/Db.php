<?php
declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

/** PDO connection. Credentials live on the server in storage/db.php (array host/name/user/pass), never in git. */
final class Db
{
    private static ?PDO $pdo = null;

    public static function credentialsFile(string $storage): string
    {
        return $storage . '/db.php';
    }

    public static function available(string $storage): bool
    {
        return is_file(self::credentialsFile($storage));
    }

    public static function get(string $storage): PDO
    {
        if (self::$pdo === null) {
            $file = self::credentialsFile($storage);
            if (!is_file($file)) {
                throw new RuntimeException('storage/db.php is missing');
            }
            self::$pdo = self::connect(require $file);
        }
        return self::$pdo;
    }

    /** @param array{host?:string,name:string,user:string,pass:string,port?:int} $c */
    public static function connect(array $c): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'] ?? 'localhost', $c['port'] ?? 3306, $c['name']);
        return new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }

    /** For tests and one-off scripts. */
    public static function set(PDO $pdo): void
    {
        self::$pdo = $pdo;
    }
}
