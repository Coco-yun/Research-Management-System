<?php
declare(strict_types=1);
namespace App\Core;

final class ApiResponse
{
    public static function success($data = null, int $status = 200, array $meta = []): void
    {
        self::send(['data' => $data] + ($meta ? ['meta' => $meta] : []), $status);
    }

    public static function error(string $code, string $message, int $status = 400, array $fields = []): void
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }
        self::send(['error' => $error], $status);
    }

    public static function send(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
