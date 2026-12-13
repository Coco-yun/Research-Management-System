<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Core\ApiResponse;
use App\Core\Database;

final class HealthController
{
    public function show(): void
    {
        try {
            $db = Database::connect();
            ApiResponse::success([
                'application' => 'Research Management System API',
                'status' => 'ok',
                'database' => 'connected',
                'driver' => $db->getAttribute(\PDO::ATTR_DRIVER_NAME),
                'phpVersion' => PHP_VERSION,
            ]);
        } catch (\Throwable $e) {
            error_log('[health] ' . $e->getMessage());
            ApiResponse::error('SERVICE_UNAVAILABLE', '服务或数据库暂不可用，请检查服务器配置。', 503);
        }
    }
}
