# Backend05 — 项目执行管理
基线：P0A + Backend01 + Backend02 + Backend04。Backend03 的数据修改保留在本机 MySQL 中。
仅覆盖本包中的文件；不需要数据库迁移、安装或 seed。前端不修改。

## 新增接口
全部路径相对 `/api/v1/projects/{id}`。所有写入要求登录会话、X-CSRF-Token、JSON 请求体（删除与启动可为空）。

| 方法 | 后缀 | JSON 示例 |
|---|---|---|
| POST | /start | {} |
| POST | /members | {"userId":4,"memberRole":"参与人"} |
| PATCH | /members/{memberId} | {"memberRole":"核心成员"} |
| DELETE | /members/{memberId} | {} |
| POST | /progress | {"percent":70,"content":"完成阶段试验"} |
| POST | /milestones | {"name":"阶段试验","dueDate":"2027-01-31"} |
| PATCH | /milestones/{milestoneId} | {"status":"done"} |
| DELETE | /milestones/{milestoneId} | {} |

旧 GET members/progress/milestones 路由保留；memberId 为用户 ID。新增接口仅提供后端能力，不自动增加前端按钮。
角色范围仍为管理员全校、科研秘书本院、科研人员本人负责项目。成员身份不自动扩大读写权限。仅管理员可新增/调整跨院系成员；可添加启用的科研人员。负责人由项目资料决定，不通过成员接口转移。历史负责人记录不自动重写。
项目启动只允许 approved -> active。成员修改允许 draft/returned/approved/active；进度与里程碑写入允许 approved/active；已归档、审核中和结项中锁定。进度采用追加记录，整数 0–100，不能低于最近记录；里程碑已完成后锁定。此处里程碑完成不等于正式中期检查或结项审批。写操作使用数据库事务、MySQL 项目行锁和操作日志。

## 验收
`php tests/project_execution_test.php`：纯规则、输入验证、路由检查。
`php scripts/check_project_execution.php`：只读实际数据库字段检查。
Backend04 的 tests/login_guard_test.php、tests/session_test.php、tests/scope_test.php 可重新执行。
构建环境没有 PDO MySQL/SQLite 驱动，未运行真实数据库写入和 HTTP 登录联调。请在测试库中使用上述 API 测试，不直接改正式业务记录。此前 Backend04 的真实三角色验收仍待确认。未启用的经费审批记录 602 保持不变。
