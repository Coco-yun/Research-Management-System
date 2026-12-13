# Backend06 项目生命周期后端
基线：P0A + Backend01/02/04/05，Backend03 为数据库数据修复。只覆盖本包文件。不运行 install/seed，不需要迁移表结构。

## 接口
均以 /api/v1/projects/{id} 为前缀，写入需要登录及 X-CSRF-Token。
- POST /midterm {"report":"中期报告"}：项目负责人（researcher），active 状态；院系科研秘书审核，项目保持 active，可继续记录进度；任一待审批存在则不能再次提交。
- POST /close {"report":"结项报告"}：项目负责人，active 状态，最新进度100%，所有已有里程碑 done；允许无里程碑项目；不强制中期通过。提交后 closing，由管理员审核；通过 closed，退回 active。
- POST /archive {}：管理员，closed 状态且无待审批，归档为 archived。
- POST /reopen-legacy {"reason":"核对历史记录后的恢复原因"}：管理员专用；仅 closing、无待审批且无已通过的结项记录时恢复 active，保留日志。不可批量自动执行。
- GET /review-history：按现有项目数据范围查看审批历史。
- 审批仍用 POST /api/v1/approvals/{id}/decision，{"decision":"approved"} 或 {"decision":"returned","comment":"退回原因"}。必须是被分配且仍有权限的审核人。申请报告存于 approval_records.comment，审核时追加意见而不是覆盖；不新增表。

## 验收
php tests/project_lifecycle_test.php
php tests/project_execution_test.php
php scripts/audit_workflow.php
原始演示库可能存在 closing 项目但没有结项审批，审计新增该项只读检查。先核对历史，再由管理员调用恢复接口；不会自动改动状态。现有经费审批仍不开放。原前端不增加按钮，新增接口须通过 API 客户端测试。当前只执行 PHP 语法、纯规则和路由测试；真实 MySQL 写入、权限及回滚需在测试库验证。
