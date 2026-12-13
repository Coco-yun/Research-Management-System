<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
use App\Core\ApiResponse;
use App\Core\RouteAccess;

try {
    $rawPath = $_GET['path'] ?? ($_SERVER['PATH_INFO'] ?? '');
    if (!is_string($rawPath)) ApiResponse::error('VALIDATION_ERROR','路径格式无效。',422);
    $path = $rawPath;
    if (strpos($path, '?') !== false) {
        [$path, $extraQuery] = explode('?', $path, 2);
        parse_str($extraQuery, $extraParams);
        $_GET = $extraParams + $_GET;
    }
    if ($path === '') {
        $requestPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
        $path = preg_replace('#^.*?/index\.php#', '', $requestPath) ?: '';
    }
    $path = '/' . trim($path, '/');
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $routes = require ROOT . '/routes/api.php';
    $key = $method . ' ' . $path;

    if (isset($routes[$key])) {
        RouteAccess::authorize($key);
        ($routes[$key])();
        exit;
    }

    foreach ($routes as $routeKey => $handler) {
        if (strpos($routeKey, '{') === false) continue;
        [$routeMethod, $routePath] = explode(' ', $routeKey, 2);
        if ($routeMethod !== $method) continue;
        $pattern = '#^' . preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $routePath) . '$#';
        if (preg_match($pattern, $path, $matches)) {
            $args = [];
            foreach ($matches as $name => $value) {
                if (is_string($name)) $args[] = $value;
            }
            RouteAccess::authorize($routeKey,$args);
            $handler(...$args);
            exit;
        }
    }

    ApiResponse::error('NOT_FOUND', 'API 接口不存在或尚未开放。', 404);
} catch (Throwable $e) {
    error_log('[api] ' . $e->getMessage());
    ApiResponse::error('INTERNAL_ERROR', '服务器处理请求时发生错误。', 500);
}
