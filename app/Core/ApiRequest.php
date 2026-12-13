<?php
declare(strict_types=1);
namespace App\Core;

final class ApiRequest
{
    public static function json(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            ApiResponse::error('INVALID_JSON', '请求体必须是合法的 JSON 对象。', 400);
        }
        return $decoded;
    }

    public static function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if (isset($_SERVER[$key])) {
            return trim((string)$_SERVER[$key]);
        }
        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $header => $value) {
                if (strcasecmp($header, $name) === 0) {
                    return trim((string)$value);
                }
            }
        }
        return '';
    }

    public static function requireCsrf(): void
    {
        $expected = (string)($_SESSION['csrf'] ?? '');
        $provided = self::header('X-CSRF-Token');
        if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
            ApiResponse::error('CSRF_INVALID', '请求验证已失效，请重新获取验证令牌后重试。', 419);
        }
    }
}
