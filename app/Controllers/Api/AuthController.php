<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Core\ApiRequest;
use App\Core\ApiResponse;
use App\Core\Auth;
use App\Core\Database;
use App\Core\LoginGuard;

final class AuthController
{
    public function csrf(): void
    {
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        ApiResponse::success(['csrfToken' => $_SESSION['csrf']]);
    }

    public function login(): void
    {
        ApiRequest::requireCsrf();
        $input = ApiRequest::json();
        $username = trim((string)($input['username'] ?? ''));
        $password = (string)($input['password'] ?? '');
        if ($username === '' || $password === '') {
            $fields = [];
            if ($username === '') $fields['username'] = '账号不能为空';
            if ($password === '') $fields['password'] = '密码不能为空';
            ApiResponse::error('VALIDATION_ERROR', '请输入账号和密码。', 422, $fields);
        }
        if (strlen($username) > 100 || strlen($password) > 72 || str_contains($password, "\0")) {
            ApiResponse::error('AUTH_INVALID', '账号或密码错误。', 401);
        }
        if (!LoginGuard::reserve($username, (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'))) {
            header('Retry-After: 900');
            ApiResponse::error('LOGIN_LIMIT', '登录尝试过多，请稍后再试。', 429);
        }
        $stmt = Database::connect()->prepare('SELECT id, password FROM users WHERE username = ? AND active = 1');
        $stmt->execute([$username]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($password, $row['password'])) {
            ApiResponse::error('AUTH_INVALID', '账号或密码错误。', 401);
        }
        if (!session_regenerate_id(true)) throw new \RuntimeException('Session renewal failed');
        $_SESSION = [];
        $_SESSION['issued_at'] = $_SESSION['last_seen'] = time();
        $_SESSION['credential_stamp'] = hash('sha256', (string)$row['password']);
        $_SESSION['user_id'] = (int)$row['id'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $user = Auth::user();
        if (!$user) ApiResponse::error('UNAUTHENTICATED', '请先登录。', 401);
        \App\Core\ApiSupport::log('登录成功', (string)$user['id']);
        ApiResponse::success(['user' => self::publicUser($user), 'csrfToken' => $_SESSION['csrf']]);
    }

    public function register(): void
    {
        ApiRequest::requireCsrf();
        ApiResponse::error('REGISTER_DISABLED', '科研管理系统由管理员分配账号，请联系管理员。', 403);
    }

    public function forgotPassword(): void
    {
        ApiRequest::requireCsrf();
        ApiResponse::error('RESET_DISABLED', '自助找回密码暂未启用，请联系管理员。', 403);
    }

    public function resetPassword(): void
    {
        ApiRequest::requireCsrf();
        ApiResponse::error('RESET_DISABLED', '自助重置密码暂未启用，请联系管理员。', 403);
    }

    public function me(): void
    {
        $user = Auth::user();
        if (!$user) {
            ApiResponse::error('UNAUTHENTICATED', '请先登录。', 401);
        }
        ApiResponse::success(['user' => self::publicUser($user), 'permissions' => Auth::permissions($user['role'])]);
    }

    public function logout(): void
    {
        ApiRequest::requireCsrf();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool)$params['secure'], (bool)$params['httponly']);
        }
        session_destroy();
        ApiResponse::success(['loggedOut' => true]);
    }

    private static function publicUser(?array $user): array
    {
        if (!$user) {
            ApiResponse::error('UNAUTHENTICATED', '请先登录。', 401);
        }
        return [
            'id' => (int)$user['id'],
            'username' => $user['username'],
            'realName' => $user['real_name'],
            'departmentId' => (int)$user['department_id'],
            'role' => $user['role'],
        ];
    }
}
