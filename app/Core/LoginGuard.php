<?php
declare(strict_types=1);
namespace App\Core;

/** Local, shared filesystem throttle; all PHP workers must use the same storage. */
final class LoginGuard
{
    public static function reserve(string $username, string $ip, ?string $file = null, ?int $now = null): bool
    {
        $now ??= time();
        $file ??= ROOT . '/storage/security/login-attempts.json';
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Security storage unavailable');
        $fp = fopen($file, 'c+b');
        if (!$fp) throw new \RuntimeException('Security storage unavailable');
        try {
            if (!flock($fp, LOCK_EX)) throw new \RuntimeException('Security lock unavailable');
            $raw = stream_get_contents($fp);
            if ($raw === false) throw new \RuntimeException('Security read failed');
            $state = $raw === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($state)) throw new \RuntimeException('Invalid security state');
            foreach ($state as $key => $times) {
                $state[$key] = array_values(array_filter($times, static fn($t) => is_int($t) && $t > $now - 900));
                if (!$state[$key]) unset($state[$key]);
            }
            $keys = ['ip:' . hash('sha256', $ip) => 30, 'pair:' . hash('sha256', $ip . "\0" . strtolower(trim($username))) => 5];
            foreach ($keys as $key => $limit) if (count($state[$key] ?? []) >= $limit) return false;
            if (count($state) >= 20000) return false;
            foreach ($keys as $key => $limit) $state[$key][] = $now;
            $encoded = json_encode($state, JSON_THROW_ON_ERROR);
            if (!rewind($fp) || !ftruncate($fp, 0) || fwrite($fp, $encoded) !== strlen($encoded) || !fflush($fp)) throw new \RuntimeException('Security write failed');
            return true;
        } finally { flock($fp, LOCK_UN); fclose($fp); }
    }
    public static function validPassword(string $password): bool
    {
        return strlen($password) >= 12 && strlen($password) <= 72 && !str_contains($password, "\0") && preg_match('/\S/', $password) === 1;
    }
}
