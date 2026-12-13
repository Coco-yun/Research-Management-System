<?php
declare(strict_types=1);
namespace App\Seeders;

use App\Core\Database;
use PDO;

final class DemoSeeder
{
    public static function run(): void
    {
        $db = Database::connect();
        $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
        self::ensureTodosTable($db, $driver);
        $db->beginTransaction();

        $tables = [
            'operation_logs', 'notifications', 'announcements', 'attachments', 'approval_records',
            'fund_expenses', 'fund_allocations', 'fund_budgets', 'project_achievements',
            'achievement_authors', 'achievements', 'project_milestones', 'project_progress',
            'project_members', 'researcher_profiles', 'role_permissions', 'permissions',
            'todos', 'projects', 'users', 'roles', 'departments'
        ];
        foreach ($tables as $table) {
            $db->exec('DELETE FROM ' . $table);
        }

        self::insert($db, 'departments', [
            ['id' => 1, 'name' => '计算机学院'],
            ['id' => 2, 'name' => '材料科学与工程学院'],
            ['id' => 3, 'name' => '经济管理学院']
        ]);

        self::insert($db, 'roles', [
            ['id' => 1, 'code' => 'admin', 'name' => '系统管理员'],
            ['id' => 2, 'code' => 'secretary', 'name' => '科研秘书'],
            ['id' => 3, 'code' => 'researcher', 'name' => '科研人员']
        ]);

        $permissionCodes = [
            'dashboard.view', 'projects.view', 'projects.edit', 'achievements.view', 'achievements.edit',
            'researchers.view', 'funds.view', 'approvals.view', 'approvals.decide',
            'announcements.view', 'announcements.edit', 'notifications.view', 'todos.manage', 'admin.manage'
        ];
        $permissions = [];
        foreach ($permissionCodes as $index => $code) {
            $permissions[] = ['id' => $index + 1, 'code' => $code];
        }
        self::insert($db, 'permissions', $permissions);

        $rolePermissions = [];
        $id = 1;
        foreach ([1 => 14, 2 => 13, 3 => 9] as $roleId => $count) {
            for ($permissionId = 1; $permissionId <= $count; $permissionId++) {
                if ($roleId === 3 && !in_array($permissionId, [1, 2, 4, 6, 7, 8, 10, 12, 13], true)) continue;
                $rolePermissions[] = ['role_id' => $roleId, 'permission_id' => $permissionId];
            }
        }
        self::insert($db, 'role_permissions', $rolePermissions);

        $password = password_hash('Research@2026Demo', PASSWORD_DEFAULT);
        self::insert($db, 'users', [
            ['id' => 1, 'username' => 'admin', 'password' => $password, 'real_name' => '系统管理员', 'role_id' => 1, 'department_id' => 1, 'active' => 1],
            ['id' => 2, 'username' => 'secretary', 'password' => $password, 'real_name' => '李秘书', 'role_id' => 2, 'department_id' => 1, 'active' => 1],
            ['id' => 3, 'username' => 'zhang', 'password' => $password, 'real_name' => '张明远', 'role_id' => 3, 'department_id' => 1, 'active' => 1],
            ['id' => 4, 'username' => 'chen', 'password' => $password, 'real_name' => '陈晓雯', 'role_id' => 3, 'department_id' => 2, 'active' => 1],
            ['id' => 5, 'username' => 'wang', 'password' => $password, 'real_name' => '王建国', 'role_id' => 3, 'department_id' => 1, 'active' => 0]
        ]);

        self::insert($db, 'researcher_profiles', [
            ['user_id' => 1, 'title' => '—', 'research_direction' => '—'],
            ['user_id' => 2, 'title' => '科研秘书', 'research_direction' => '科研管理'],
            ['user_id' => 3, 'title' => '教授', 'research_direction' => '人工智能与数据挖掘'],
            ['user_id' => 4, 'title' => '副教授', 'research_direction' => '高分子材料'],
            ['user_id' => 5, 'title' => '讲师', 'research_direction' => '软件工程']
        ]);

        self::insert($db, 'projects', [
            ['id' => 101, 'code' => 'KY-2025-001', 'name' => '智能科研数据分析平台', 'owner_id' => 3, 'department_id' => 1, 'status' => 'active', 'start_date' => '2025-01-10', 'end_date' => '2026-12-31', 'description' => '构建科研项目数据归集与分析能力。', 'created_at' => '2025-01-12 09:20:00'],
            ['id' => 102, 'code' => 'KY-2025-002', 'name' => '高性能复合材料结构研究', 'owner_id' => 4, 'department_id' => 2, 'status' => 'submitted', 'start_date' => '2025-03-01', 'end_date' => '2027-02-28', 'description' => '面向工程应用的新材料性能研究。', 'created_at' => '2025-02-26 14:05:00'],
            ['id' => 103, 'code' => 'KY-2024-017', 'name' => '区域创新政策效果评估', 'owner_id' => 3, 'department_id' => 1, 'status' => 'returned', 'start_date' => '2024-09-01', 'end_date' => '2026-08-31', 'description' => '待补充研究方案后重新提交。', 'created_at' => '2024-08-20 10:30:00'],
            ['id' => 104, 'code' => 'KY-2024-009', 'name' => '知识图谱构建与检索', 'owner_id' => 5, 'department_id' => 1, 'status' => 'approved', 'start_date' => '2024-05-01', 'end_date' => '2026-04-30', 'description' => '领域知识图谱建设。', 'created_at' => '2024-04-18 16:40:00'],
            ['id' => 105, 'code' => 'KY-2023-031', 'name' => '绿色制造工艺优化', 'owner_id' => 4, 'department_id' => 2, 'status' => 'closing', 'start_date' => '2023-07-01', 'end_date' => '2026-06-30', 'description' => '进入结题准备阶段。', 'created_at' => '2023-06-25 11:00:00'],
            ['id' => 106, 'code' => 'KY-2023-004', 'name' => '科研管理流程数字化', 'owner_id' => 3, 'department_id' => 1, 'status' => 'draft', 'start_date' => '2026-01-01', 'end_date' => '2027-12-31', 'description' => '草稿，尚未提交审核。', 'created_at' => '2025-12-02 08:15:00'],
            ['id' => 107, 'code' => 'KY-2022-012', 'name' => '基础算法性能基准库', 'owner_id' => 5, 'department_id' => 1, 'status' => 'archived', 'start_date' => '2022-03-01', 'end_date' => '2024-02-28', 'description' => '已归档。', 'created_at' => '2022-02-21 13:00:00']
        ]);

        self::insert($db, 'project_members', [
            ['project_id' => 101, 'user_id' => 3, 'member_role' => '负责人'],
            ['project_id' => 101, 'user_id' => 4, 'member_role' => '参与人'],
            ['project_id' => 102, 'user_id' => 4, 'member_role' => '负责人'],
            ['project_id' => 106, 'user_id' => 3, 'member_role' => '负责人']
        ]);

        self::insert($db, 'project_progress', [
            ['id' => 1, 'project_id' => 101, 'author_id' => 3, 'content' => '完成需求分析并确定技术路线。', 'percent' => 30, 'created_at' => '2025-03-15 10:00:00'],
            ['id' => 2, 'project_id' => 101, 'author_id' => 3, 'content' => '原型系统上线试运行。', 'percent' => 65, 'created_at' => '2025-10-08 15:30:00']
        ]);

        self::insert($db, 'project_milestones', [
            ['id' => 1, 'project_id' => 101, 'name' => '方案评审', 'due_date' => '2025-04-30', 'status' => 'done'],
            ['id' => 2, 'project_id' => 101, 'name' => '中期检查', 'due_date' => '2026-01-31', 'status' => 'done'],
            ['id' => 3, 'project_id' => 101, 'name' => '结题验收', 'due_date' => '2026-12-31', 'status' => 'pending']
        ]);

        self::insert($db, 'achievements', [
            ['id' => 201, 'title' => '基于图神经网络的科研实体识别', 'type' => 'paper', 'owner_id' => 3, 'department_id' => 1, 'status' => 'approved', 'publication_date' => '2025-11-20', 'description' => 'EI 收录论文。'],
            ['id' => 202, 'title' => '一种复合材料成型装置', 'type' => 'patent', 'owner_id' => 4, 'department_id' => 2, 'status' => 'submitted', 'publication_date' => '2026-01-08', 'description' => '发明专利申请中。'],
            ['id' => 203, 'title' => '科研项目管理系统 V1.0', 'type' => 'software', 'owner_id' => 3, 'department_id' => 1, 'status' => 'draft', 'publication_date' => '2026-02-01', 'description' => '软件著作权待登记。'],
            ['id' => 204, 'title' => '青年科技创新奖', 'type' => 'award', 'owner_id' => 5, 'department_id' => 1, 'status' => 'approved', 'publication_date' => '2025-06-18', 'description' => '校级奖励。']
        ]);

        self::insert($db, 'achievement_authors', [
            ['achievement_id' => 201, 'user_id' => 3, 'author_order' => 1],
            ['achievement_id' => 201, 'user_id' => 4, 'author_order' => 2]
        ]);

        self::insert($db, 'project_achievements', [
            ['project_id' => 101, 'achievement_id' => 201]
        ]);

        self::insert($db, 'fund_budgets', [
            ['id' => 301, 'project_id' => 101, 'category' => '设备费', 'amount_cents' => 50000000],
            ['id' => 302, 'project_id' => 101, 'category' => '劳务费', 'amount_cents' => 20000000],
            ['id' => 303, 'project_id' => 102, 'category' => '材料费', 'amount_cents' => 80000000]
        ]);

        self::insert($db, 'fund_allocations', [
            ['id' => 401, 'budget_id' => 301, 'amount_cents' => 30000000, 'received_date' => '2025-04-10', 'note' => '第一批到账'],
            ['id' => 402, 'budget_id' => 301, 'amount_cents' => 20000000, 'received_date' => '2025-10-15', 'note' => '第二批到账'],
            ['id' => 403, 'budget_id' => 302, 'amount_cents' => 10000000, 'received_date' => '2026-01-20', 'note' => '首批劳务费']
        ]);

        self::insert($db, 'fund_expenses', [
            ['id' => 501, 'budget_id' => 301, 'applicant_id' => 3, 'amount_cents' => 1250000, 'status' => 'submitted', 'description' => '服务器配件采购', 'created_at' => '2026-03-11 09:30:00'],
            ['id' => 502, 'budget_id' => 302, 'applicant_id' => 3, 'amount_cents' => 800000, 'status' => 'approved', 'description' => '研究生劳务发放', 'created_at' => '2026-02-20 14:10:00'],
            ['id' => 503, 'budget_id' => 303, 'applicant_id' => 4, 'amount_cents' => 2300000, 'status' => 'returned', 'description' => '材料采购（需补充发票信息）', 'created_at' => '2026-01-28 11:05:00']
        ]);

        self::insert($db, 'approval_records', [
            ['id' => 601, 'project_id' => 102, 'reviewer_id' => 2, 'stage' => '院系初审', 'decision' => 'pending', 'comment' => '', 'created_at' => '2026-02-27 10:00:00'],
            ['id' => 602, 'expense_id' => 501, 'reviewer_id' => 2, 'stage' => '经费审批', 'decision' => 'pending', 'comment' => '', 'created_at' => '2026-03-11 09:35:00'],
            ['id' => 603, 'achievement_id' => 202, 'reviewer_id' => 2, 'stage' => '成果审核', 'decision' => 'approved', 'comment' => '材料齐全，同意登记。', 'created_at' => '2026-01-10 15:20:00'],
            ['id' => 604, 'expense_id' => 503, 'reviewer_id' => 2, 'stage' => '经费审批', 'decision' => 'returned', 'comment' => '请补充发票信息后重提。', 'created_at' => '2026-01-30 16:45:00']
        ]);

        self::insert($db, 'attachments', [
            ['id' => 1, 'project_id' => 101, 'uploader_id' => 3, 'original_name' => '项目中期报告.pdf', 'storage_key' => 'demo/101/report.pdf', 'created_at' => '2026-01-20 09:00:00']
        ]);

        self::insert($db, 'announcements', [
            ['id' => 701, 'author_id' => 2, 'title' => '2026 年度科研项目申报通知', 'body' => '本年度项目申报自 3 月 1 日起开放，请负责人提前准备材料。', 'created_at' => '2026-02-25 09:00:00'],
            ['id' => 702, 'author_id' => 1, 'title' => '系统维护公告', 'body' => '本周日 22:00-24:00 进行系统维护，期间暂停服务。', 'created_at' => '2026-02-18 18:30:00']
        ]);

        self::insert($db, 'notifications', [
            ['id' => 801, 'user_id' => 3, 'body' => '您负责的项目「智能科研数据分析平台」有一条新的进度记录。', 'read_at' => null, 'created_at' => '2026-03-12 08:10:00'],
            ['id' => 802, 'user_id' => 3, 'body' => '经费支出申请「服务器配件采购」已进入审批环节。', 'read_at' => null, 'created_at' => '2026-03-11 09:40:00'],
            ['id' => 803, 'user_id' => 3, 'body' => '公告「2026 年度科研项目申报通知」已发布。', 'read_at' => '2026-02-25 10:00:00', 'created_at' => '2026-02-25 09:05:00']
        ]);

        self::insert($db, 'todos', [
            ['id' => 1, 'user_id' => 1, 'title' => '整理项目月度进度', 'date' => '2026-12-10', 'priority' => 'high', 'category' => 'work', 'color' => 'blue', 'description' => '汇总各在研项目进度并更新工作台。', 'done' => 0, 'created_at' => '2026-12-07 09:00:00'],
            ['id' => 2, 'user_id' => 1, 'title' => '提交经费报销单', 'date' => '2026-12-15', 'priority' => 'normal', 'category' => 'meeting', 'color' => 'orange', 'description' => '整理发票并提交财务报销流程。', 'done' => 0, 'created_at' => '2026-12-07 09:10:00'],
            ['id' => 3, 'user_id' => 1, 'title' => '复核成果登记材料', 'date' => '2026-12-31', 'priority' => 'low', 'category' => 'other', 'color' => 'green', 'description' => '复核本月新增成果的附件与作者信息。', 'done' => 0, 'created_at' => '2026-12-07 09:20:00']
        ]);

        self::insert($db, 'operation_logs', [
            ['id' => 1, 'user_id' => 1, 'action' => '登录系统', 'detail' => '工作台', 'created_at' => '2026-03-12 09:02:00'],
            ['id' => 2, 'user_id' => 2, 'action' => '审批通过', 'detail' => '一种复合材料成型装置', 'created_at' => '2026-01-10 15:20:00'],
            ['id' => 3, 'user_id' => 3, 'action' => '更新进度', 'detail' => '智能科研数据分析平台', 'created_at' => '2025-10-08 15:30:00']
        ]);

        $db->commit();
    }

    private static function ensureTodosTable(PDO $db, string $driver): void
    {
        if ($driver === 'sqlite') {
            $db->exec("CREATE TABLE IF NOT EXISTS todos (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id), title VARCHAR(255) NOT NULL, date DATE NOT NULL, priority VARCHAR(20) NOT NULL DEFAULT 'normal', category VARCHAR(40) NOT NULL DEFAULT 'work', color VARCHAR(20) NOT NULL DEFAULT 'blue', description TEXT, done INTEGER NOT NULL DEFAULT 0 CHECK(done IN (0,1)), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
        } else {
            $db->exec("CREATE TABLE IF NOT EXISTS todos (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, title VARCHAR(255) NOT NULL, date DATE NOT NULL, priority VARCHAR(20) NOT NULL DEFAULT 'normal', category VARCHAR(40) NOT NULL DEFAULT 'work', color VARCHAR(20) NOT NULL DEFAULT 'blue', description TEXT, done TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
    }

    private static function insert(PDO $db, string $table, array $rows): void
    {
        if (!$rows) return;
        $columns = [];
        foreach ($rows as $row) {
            foreach (array_keys($row) as $column) {
                if (!in_array($column, $columns, true)) $columns[] = $column;
            }
        }
        $placeholders = implode(',', array_fill(0, count($columns), '?'));
        $stmt = $db->prepare('INSERT INTO ' . $table . ' (' . implode(',', $columns) . ') VALUES (' . $placeholders . ')');
        foreach ($rows as $row) {
            $values = [];
            foreach ($columns as $column) {
                $values[] = $row[$column] ?? null;
            }
            try {
                $stmt->execute($values);
            } catch (\PDOException $e) {
                throw new \RuntimeException('Seed insert failed on ' . $table . ' (' . json_encode($row, JSON_UNESCAPED_UNICODE) . '): ' . $e->getMessage(), 0, $e);
            }
        }
    }
}
