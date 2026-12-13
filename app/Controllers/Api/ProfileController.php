<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\ApiRequest;
use App\Core\ApiResponse;
use App\Core\ApiSupport as S;

final class ProfileController
{
    private static function payload(int $userId): ?array
    {
        return S::one(
            "SELECT u.id, u.username, u.real_name AS realName, r.code AS role,
             u.department_id AS departmentId, d.name AS departmentName,
             COALESCE(rp.title, '—') AS title, COALESCE(rp.research_direction, '—') AS researchField
             FROM users u
             JOIN roles r ON r.id = u.role_id
             JOIN departments d ON d.id = u.department_id
             LEFT JOIN researcher_profiles rp ON rp.user_id = u.id
             WHERE u.id = ?",
            [$userId]
        );
    }

    public static function show(): void
    {
        $user = S::user();
        $row = self::payload((int)$user['id']);
        if (!$row) S::notFound('用户不存在');
        ApiResponse::success($row);
    }

    public static function update(): void
    {
        $user = S::writeUser();
        $input = ApiRequest::json();
        $data = [];
        if (array_key_exists('realName', $input)) $data['real_name'] = $input['realName'];
        if ($data) S::update('users', $data, (int)$user['id']);

        $profile = [];
        if (array_key_exists('title', $input)) $profile['title'] = $input['title'];
        if (array_key_exists('researchField', $input)) $profile['research_direction'] = $input['researchField'];
        if ($profile) {
            $existing = S::one('SELECT title, research_direction FROM researcher_profiles WHERE user_id = ?', [(int)$user['id']]);
            $title = $profile['title'] ?? ($existing['title'] ?? '—');
            $direction = $profile['research_direction'] ?? ($existing['research_direction'] ?? '—');
            if ($existing) {
                $stmt = \App\Core\Database::connect()->prepare(
                    'UPDATE researcher_profiles SET title = ?, research_direction = ? WHERE user_id = ?'
                );
                $stmt->execute([$title, $direction, (int)$user['id']]);
            } else {
                S::insert('researcher_profiles', [
                    'user_id' => (int)$user['id'],
                    'title' => $title,
                    'research_direction' => $direction
                ]);
            }
        }
        S::log('更新资料', (string)$user['id']);
        self::show();
    }
}
