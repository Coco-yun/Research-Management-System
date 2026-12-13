<?php
declare(strict_types=1);
namespace App\Controllers\Api;

use App\Core\ApiRequest;
use App\Core\ApiResponse;
use App\Core\ApiSupport as S;

final class TodosController
{
    private const SELECT = "SELECT id, user_id AS userId, title, date, priority, category, color,
        description, done, created_at AS createdAt FROM todos";

    public static function index(): void
    {
        $user=S::user();
        $where = ['user_id=?'];
        $params = [(int)$user['id']];
        $keyword = S::keyword();
        if ($keyword !== '%%') {
            $where[] = '(title LIKE ? OR description LIKE ?)';
            $params[] = $keyword;
            $params[] = $keyword;
        }
        S::paginate(S::all(self::SELECT . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY date, id', $params));
    }

    public static function show(string $id): void
    {
        $user=S::user();
        $row = S::one(self::SELECT . ' WHERE id = ? AND user_id=?', [(int)$id,(int)$user['id']]);
        if (!$row) S::notFound('待办不存在');
        ApiResponse::success($row);
    }

    public static function store(): void
    {
        $user = S::writeUser();
        $input = ApiRequest::json();
        if (empty($input['title']) || empty($input['date'])) {
            ApiResponse::error('VALIDATION_ERROR', '请填写待办标题和日期。', 422);
        }
        $id = S::insert('todos', [
            'user_id' => (int)$user['id'],
            'title' => trim((string)$input['title']),
            'date' => (string)$input['date'],
            'priority' => (string)($input['priority'] ?? 'normal'),
            'category' => (string)($input['category'] ?? 'work'),
            'color' => (string)($input['color'] ?? 'blue'),
            'description' => $input['description'] ?? null,
            'done' => !empty($input['done']) ? 1 : 0,
            'created_at' => date('Y-m-d H:i:s')
        ]);
        S::log('新建待办', (string)$input['title']);
        self::show((string)$id);
    }

    public static function update(string $id): void
    {
        $user=S::writeUser();
        if (!S::one('SELECT id FROM todos WHERE id=? AND user_id=?',[(int)$id,(int)$user['id']])) S::notFound();
        $input = ApiRequest::json();
        $map = [
            'title' => 'title', 'date' => 'date', 'priority' => 'priority',
            'category' => 'category', 'color' => 'color', 'description' => 'description'
        ];
        $data = [];
        foreach ($map as $api => $column) {
            if (array_key_exists($api, $input)) $data[$column] = $input[$api];
        }
        if (array_key_exists('done', $input)) $data['done'] = !empty($input['done']) ? 1 : 0;
        if (!$data) ApiResponse::error('VALIDATION_ERROR', '没有可更新的字段。', 422);
        $sets=implode(',',array_map(static fn($key)=>$key.'=?',array_keys($data)));
        \App\Core\Database::connect()->prepare("UPDATE todos SET $sets WHERE id=? AND user_id=?")->execute([...array_values($data),(int)$id,(int)$user['id']]);
        S::log('更新待办', (string)$id);
        self::show($id);
    }

    public static function destroy(string $id): void
    {
        $user=S::writeUser();
        if (!S::one('SELECT id FROM todos WHERE id=? AND user_id=?',[(int)$id,(int)$user['id']])) S::notFound();
        \App\Core\Database::connect()->prepare('DELETE FROM todos WHERE id=? AND user_id=?')->execute([(int)$id,(int)$user['id']]);
        S::log('删除待办', (string)$id);
        ApiResponse::success(['deleted' => true]);
    }

    public static function toggle(string $id): void
    {
        $user=S::writeUser();
        if (!S::one('SELECT id FROM todos WHERE id=? AND user_id=?',[(int)$id,(int)$user['id']])) S::notFound();
        $row = S::one('SELECT done FROM todos WHERE id = ? AND user_id=?', [(int)$id,(int)$user['id']]);
        if (!$row) S::notFound('待办不存在');
        $done = (int)$row['done'] === 1 ? 0 : 1;
        \App\Core\Database::connect()->prepare('UPDATE todos SET done=? WHERE id=? AND user_id=?')->execute([$done,(int)$id,(int)$user['id']]);
        S::log($done ? '完成待办' : '恢复待办', (string)$id);
        self::show($id);
    }
}
