<?php
declare(strict_types=1);
use App\Controllers\Api\AdminController;
use App\Controllers\Api\ArchiveController;
use App\Controllers\Api\AchievementsController;
use App\Controllers\Api\ApprovalsController;
use App\Controllers\Api\AuthController;
use App\Controllers\Api\ContentController;
use App\Controllers\Api\DashboardController;
use App\Controllers\Api\FundsController;
use App\Controllers\Api\HealthController;
use App\Controllers\Api\ProfileController;
use App\Controllers\Api\ProjectsController;
use App\Controllers\Api\ProjectExecutionController;
use App\Controllers\Api\ProjectLifecycleController;
use App\Controllers\Api\ResearchersController;
use App\Controllers\Api\TodosController;

$auth = new AuthController();
$dashboard = new DashboardController();
$health = new HealthController();

return [
    'GET /api/v1/health' => [$health, 'show'],
    'GET /api/v1/csrf' => [$auth, 'csrf'],
    'POST /api/v1/auth/login' => [$auth, 'login'],
    'POST /api/v1/auth/register' => [$auth, 'register'],
    'POST /api/v1/auth/forgot-password' => [$auth, 'forgotPassword'],
    'POST /api/v1/auth/reset-password' => [$auth, 'resetPassword'],
    'POST /api/v1/auth/logout' => [$auth, 'logout'],
    'GET /api/v1/me' => [$auth, 'me'],
    'GET /api/v1/dashboard' => [$dashboard, 'show'],

    // 科研资料档案库（Backend11B）
    'GET /api/v1/documents/projects' => [ArchiveController::class, 'projects'],
    'POST /api/v1/projects/{id}/attachments' => [ArchiveController::class, 'uploadProject'],
    'GET /api/v1/projects/{id}/attachments/{attachmentId}' => [ArchiveController::class, 'downloadProject'],
    'DELETE /api/v1/projects/{id}/attachments/{attachmentId}' => [ArchiveController::class, 'deleteProject'],
    'GET /api/v1/documents/achievements' => [ArchiveController::class, 'achievements'],
    'POST /api/v1/achievements/{id}/attachments' => [ArchiveController::class, 'uploadAchievement'],
    'GET /api/v1/achievements/{id}/attachments/{attachmentId}' => [ArchiveController::class, 'downloadAchievement'],
    'DELETE /api/v1/achievements/{id}/attachments/{attachmentId}' => [ArchiveController::class, 'deleteAchievement'],

    // 科研项目
    'GET /api/v1/projects' => [ProjectsController::class, 'index'],
    'POST /api/v1/projects' => [ProjectsController::class, 'store'],
    'GET /api/v1/projects/{id}' => [ProjectsController::class, 'show'],
    'PATCH /api/v1/projects/{id}' => [ProjectsController::class, 'update'],
    'POST /api/v1/projects/{id}/submit' => [ProjectsController::class, 'submit'],
    'DELETE /api/v1/projects/{id}' => [ProjectsController::class, 'destroy'],
    'GET /api/v1/projects/{id}/members' => [ProjectsController::class, 'members'],
    'GET /api/v1/projects/{id}/progress' => [ProjectsController::class, 'progress'],
    'GET /api/v1/projects/{id}/milestones' => [ProjectsController::class, 'milestones'],
    'GET /api/v1/projects/{id}/gantt' => [ProjectsController::class, 'gantt'],
    'GET /api/v1/projects/{id}/attachments' => [ProjectsController::class, 'attachments'],

    // 项目执行管理（Backend05）
    'POST /api/v1/projects/{id}/start' => [ProjectExecutionController::class, 'start'],
    'POST /api/v1/projects/{id}/members' => [ProjectExecutionController::class, 'addMember'],
    'PATCH /api/v1/projects/{id}/members/{memberId}' => [ProjectExecutionController::class, 'updateMember'],
    'DELETE /api/v1/projects/{id}/members/{memberId}' => [ProjectExecutionController::class, 'removeMember'],
    'POST /api/v1/projects/{id}/progress' => [ProjectExecutionController::class, 'addProgress'],
    'POST /api/v1/projects/{id}/milestones' => [ProjectExecutionController::class, 'addMilestone'],
    'PATCH /api/v1/projects/{id}/milestones/{milestoneId}' => [ProjectExecutionController::class, 'updateMilestone'],
    'DELETE /api/v1/projects/{id}/milestones/{milestoneId}' => [ProjectExecutionController::class, 'removeMilestone'],

    // Backend06
    'POST /api/v1/projects/{id}/midterm' => [ProjectLifecycleController::class, 'midterm'],
    'POST /api/v1/projects/{id}/close' => [ProjectLifecycleController::class, 'close'],
    'POST /api/v1/projects/{id}/archive' => [ProjectLifecycleController::class, 'archive'],
    'POST /api/v1/projects/{id}/reopen-legacy' => [ProjectLifecycleController::class, 'reopenLegacy'],
    'GET /api/v1/projects/{id}/review-history' => [ProjectLifecycleController::class, 'history'],

    // 科研人员
    'GET /api/v1/researchers' => [ResearchersController::class, 'index'],
    'GET /api/v1/researchers/{id}' => [ResearchersController::class, 'show'],
    'GET /api/v1/researchers/{id}/portfolio' => [ResearchersController::class, 'portfolio'],
    'DELETE /api/v1/researchers/{id}' => [ResearchersController::class, 'destroy'],

    // 科研成果
    'GET /api/v1/achievements' => [AchievementsController::class, 'index'],
    'POST /api/v1/achievements' => [AchievementsController::class, 'store'],
    'GET /api/v1/achievements/{id}' => [AchievementsController::class, 'show'],
    'PATCH /api/v1/achievements/{id}' => [AchievementsController::class, 'update'],
    'POST /api/v1/achievements/{id}/submit' => [AchievementsController::class, 'submit'],
    'DELETE /api/v1/achievements/{id}' => [AchievementsController::class, 'destroy'],
    'GET /api/v1/achievements/{id}/authors' => [AchievementsController::class, 'authors'],
    'GET /api/v1/achievements/{id}/attachments' => [AchievementsController::class, 'attachments'],

    // 经费
    'GET /api/v1/funds/summary' => [FundsController::class, 'summary'],
    'GET /api/v1/funds/budgets' => [FundsController::class, 'budgets'],
    'GET /api/v1/funds/budgets/{id}' => [\App\Controllers\Api\BudgetController::class, 'show'],
    'POST /api/v1/funds/budgets' => [\App\Controllers\Api\BudgetController::class, 'store'],
    'PATCH /api/v1/funds/budgets/{id}' => [\App\Controllers\Api\BudgetController::class, 'update'],
    'GET /api/v1/funds/allocations' => [FundsController::class, 'allocations'],
    'GET /api/v1/funds/allocations/{id}' => [\App\Controllers\Api\AllocationController::class, 'show'],
    'POST /api/v1/funds/allocations' => [\App\Controllers\Api\AllocationController::class, 'store'],
    'GET /api/v1/funds/expenses' => [FundsController::class, 'expenses'],
    'GET /api/v1/funds/expenses/{id}' => [FundsController::class, 'expenseShow'],
    'POST /api/v1/funds/expenses' => [\App\Controllers\Api\ExpenseController::class, 'store'],
    'PATCH /api/v1/funds/expenses/{id}' => [\App\Controllers\Api\ExpenseController::class, 'update'],
    'POST /api/v1/funds/expenses/{id}/submit' => [\App\Controllers\Api\ExpenseController::class, 'submit'],
    'DELETE /api/v1/funds/expenses/{id}' => [\App\Controllers\Api\ExpenseController::class, 'destroy'],

    // 审批
    'GET /api/v1/approvals' => [ApprovalsController::class, 'index'],
    'GET /api/v1/approvals/{id}' => [ApprovalsController::class, 'show'],
    'POST /api/v1/approvals/{id}/decision' => [ApprovalsController::class, 'decision'],

    // 通知公告与消息
    'GET /api/v1/announcements' => [ContentController::class, 'announcements'],
    'POST /api/v1/announcements' => [ContentController::class, 'announcementStore'],
    'GET /api/v1/announcements/{id}' => [ContentController::class, 'announcementShow'],
    'PATCH /api/v1/announcements/{id}' => [ContentController::class, 'announcementUpdate'],
    'DELETE /api/v1/announcements/{id}' => [ContentController::class, 'announcementDestroy'],
    'GET /api/v1/notifications' => [ContentController::class, 'notifications'],
    'PATCH /api/v1/notifications/{id}' => [ContentController::class, 'notificationUpdate'],

    // 日历待办
    'GET /api/v1/todos' => [TodosController::class, 'index'],
    'POST /api/v1/todos' => [TodosController::class, 'store'],
    'GET /api/v1/todos/{id}' => [TodosController::class, 'show'],
    'PATCH /api/v1/todos/{id}' => [TodosController::class, 'update'],
    'DELETE /api/v1/todos/{id}' => [TodosController::class, 'destroy'],
    'PATCH /api/v1/todos/{id}/toggle' => [TodosController::class, 'toggle'],

    // 后台管理
    'GET /api/v1/admin/users' => [AdminController::class, 'users'],
    'POST /api/v1/admin/users' => [AdminController::class, 'userStore'],
    'GET /api/v1/admin/users/{id}' => [AdminController::class, 'userShow'],
    'PATCH /api/v1/admin/users/{id}' => [AdminController::class, 'userUpdate'],
    'POST /api/v1/admin/users/{id}/reset-password' => [AdminController::class, 'resetUserPassword'],
    'DELETE /api/v1/admin/users/{id}' => [AdminController::class, 'userDestroy'],
    'GET /api/v1/admin/departments' => [AdminController::class, 'departments'],
    'GET /api/v1/admin/departments/{id}' => [AdminController::class, 'departmentShow'],
    'GET /api/v1/admin/roles' => [AdminController::class, 'roles'],
    'GET /api/v1/admin/operation-logs' => [AdminController::class, 'logs'],

    // 个人资料
    'GET /api/v1/profile' => [ProfileController::class, 'show'],
    'PATCH /api/v1/profile' => [ProfileController::class, 'update'],
    'GET /api/v1/achievement-categories' => [\App\Controllers\Api\AchievementReportsController::class, 'categories'],
    'GET /api/v1/achievement-statistics' => [\App\Controllers\Api\AchievementReportsController::class, 'statistics'],

];

