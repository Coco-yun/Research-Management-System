<?php
declare(strict_types=1);
namespace App\Core;
use PDO;

final class Database
{
    public static function connect(): PDO
    {
        static $connection = null;
        if ($connection instanceof PDO) return $connection;
        $driver = \env('DB_DRIVER', 'mysql');
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new \RuntimeException('Unsupported database driver');
        }
        if (!in_array($driver, PDO::getAvailableDrivers(), true)) {
            throw new \RuntimeException('Missing PDO driver: ' . $driver);
        }
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
        if ($driver === 'sqlite') {
            $relative = \env('DB_SQLITE', 'storage/database/research.sqlite');
            $file = ROOT . '/' . ltrim($relative, '/\\');
            $dir = dirname($file);
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new \RuntimeException('Cannot create SQLite database directory');
            }
            $pdo = new PDO('sqlite:' . $file, null, null, $options);
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
            return $connection = $pdo;
        }
        $options[PDO::ATTR_EMULATE_PREPARES] = false;
        return $connection = new PDO(
            'mysql:host=' . \env('DB_HOST', '127.0.0.1') . ';port=' . \env('DB_PORT', '3306') . ';dbname=' . \env('DB_NAME', 'research_system') . ';charset=utf8mb4',
            \env('DB_USER'),
            \env('DB_PASSWORD'),
            $options
        );
    }
}
