# 科研管理系统｜前端开发需求与接入说明

> 本文是前端开发的业务与技术交接依据。**前端视觉设计由前端开发团队自主决定**：本项目不指定配色、布局风格、组件库、图标、动效或具体前端框架，也不提供 UI 原型。前端团队应先根据本文设计并提交页面方案，再进入完整开发。

- 项目：科研管理系统（PHP 后端基础）
- 后端：PHP 8.2+、PDO、MySQL 8.0.16+（建议）
- 当前数据库：21 张初版业务表
- 角色代码：`admin`、`secretary`、`researcher`
- API 前缀：`/api/v1`（当前通过 `index.php?path=` 访问）
- 需求状态：本文中“现有字段”代表 schema 已定义；“待确认/待扩展”不得由前端擅自造字段。

---

## 1. 前端团队拿到文件包后怎么做

1. 解压 `ResearchSystem_backend_handoff.zip`，先阅读根目录 `README.md` 和本文件。
2. **不要寻找或沿用旧交付包里的视觉原型**；本包已刻意移除所有 HTML 页面、PHP 页面模板、CSS、页面 JavaScript 和 UI 预览。
3. 前端团队自行提出技术方案（例如 Vue、React、原生 HTML/CSS/JS 或其他方案），并说明构建命令、目录结构、路由方案、状态管理、表单校验和组件方案。框架选择由团队与项目负责人确认。
4. 在独立前端目录或独立 Git 仓库开发，不直接修改 PHP 后端核心目录。推荐前端源代码独立存放，构建产物后续再集成。
5. 先做页面信息架构和高保真设计评审；设计确认后再开发页面，不以本文推定任何视觉样式。
6. 后端 API 未实现的模块先使用 Mock 数据适配器，所有 Mock 必须明确标记；不得伪装成真实保存成功。
7. 按第 8 节的 API 契约接入已实现接口；其他接口等待后端完成后逐项联调。
8. 每个模块交付页面、交互、字段清单、Mock 样例、接口依赖、权限状态和验收记录。

## 2. 系统目标与使用角色

系统用于管理科研人员、科研项目、科研成果、科研经费及相关审批协作。至少需要支持以下角色：

| 角色代码 | 角色定位 | 前端需要体现的工作范围 |
|---|---|---|
| `admin` | 系统管理员 | 系统级数据、账号/角色/院系配置、全局业务管理和操作审计 |
| `secretary` | 科研秘书 | 按所属院系管理科研项目、人员、成果、经费和待办审批 |
| `researcher` | 科研人员 | 维护本人资料，申报/查看本人负责或参与的项目，登记成果，查看本人相关经费与申请进度 |

**权限边界：** 上表是供前端设计的建议初版，不代表后端已完整实现。当前 `config/permissions.php` 仅配置 `dashboard.view`。真实权限必须由后端校验；前端隐藏菜单只是体验层控制，不能代替授权。项目负责人、院系负责人、审批人之间的最终职责和审批级别需要项目负责人确认。

## 3. 必须设计的功能模块

### 3.1 登录与账户

**必须设计：** 登录、登录失败提示、会话失效处理、退出登录、当前用户信息、无权限状态。

**交互要求：** 登录成功后进入工作台；未登录访问业务页面时跳转登录；接口返回 `401` 时清理前端用户态并提示重新登录；`403` 显示无权限说明，不应无限跳转。

**现有后端：** JSON 登录、注册、忘记密码、重置码、退出、当前用户接口已实现。演示环境会直接显示重置码，未接入真实邮件/短信与多因素认证。

### 3.2 工作台

**必须设计：** 按当前用户权限展示关键指标、待办入口、项目状态摘要、近期业务动态和常用操作入口。指标卡片需要有数据口径说明；没有接口的数据不要填入虚构数字。

**现有字段/接口：** 当前仅有项目数、成果数基础计数。预算执行、待审批数量、经费余额、趋势图、近期动态尚无对应聚合接口。

### 3.3 科研项目管理

**必须设计页面：** 项目列表、项目详情、项目新建/编辑、项目成员维护、项目进度记录、里程碑维护、项目附件区域、项目提交审核状态。

**列表功能：** 按项目名称/编号关键词、院系、负责人、状态、项目周期筛选；分页、排序；支持进入详情。筛选项应按真实后端字段实现。

**表单/详情现有字段：**
- `projects`：`code` 项目编号、`name` 项目名称、`owner_id` 负责人、`department_id` 所属院系、`status` 状态、`start_date` 开始日期、`end_date` 结束日期、`description` 简介、`created_at` 创建时间。
- `project_members`：`project_id`、`user_id`、`member_role`。
- `project_progress`：`project_id`、`author_id`、`content`、`percent`（0–100）、`created_at`。
- `project_milestones`：`project_id`、`name`、`due_date`、`status`。

**当前项目状态值：** `draft`、`submitted`、`returned`、`approved`、`active`、`closing`、`closed`、`archived`。前端展示中文标签可以自行设计，但提交 API 时必须使用约定状态代码；未经后端确认不要自行增加状态。

**待确认/待扩展字段：** 项目级别、类别、来源、主管部门、立项编号、合同编号、批准金额、项目联系人、结题日期、结题材料、延期原因等当前 schema 未定义。请先提交字段建议，不得直接在前端伪造为已保存字段。

### 3.4 科研人员管理

**必须设计页面：** 人员列表、人员详情/档案、本人资料编辑（编辑权限待确认）。

**现有字段：** `users` 的账号、姓名、角色、院系、启用状态；`researcher_profiles` 的职称、研究方向。密码字段绝不能展示或返回前端。

**待确认/待扩展：** 工号、手机号、邮箱、学历、学位、入职时间、导师、个人简介、头像、科研团队等。

### 3.5 科研成果管理

**必须设计页面：** 成果列表、成果登记/编辑、成果详情、作者排序、关联项目、附件区域。

**现有字段：** `achievements`：`title`、`type`、`owner_id`、`department_id`、`status`、`publication_date`、`description`；`achievement_authors`：`achievement_id`、`user_id`、`author_order`；`project_achievements`：项目与成果关联。

**待确认/待扩展：** 论文 DOI、期刊/会议名称、卷期页码、ISBN、专利号、授权日期、软件著作权登记号、获奖等级、成果级别、收录情况、引用次数、证明材料等。不同成果类型需要不同字段，建议前端先提出分类型表单方案。

### 3.6 科研经费管理

**必须设计页面：** 项目预算、经费到账记录、支出申请列表、支出申请详情、经费汇总。

**现有字段：**
- `fund_budgets`：`project_id`、`category`、`amount_cents`。
- `fund_allocations`：`budget_id`、`amount_cents`、`received_date`、`note`。
- `fund_expenses`：`budget_id`、`applicant_id`、`amount_cents`、`status`、`description`、`created_at`。

**金额规则：** 数据库存储单位为“分”，API 建议也传整数分（`amountCents`）；展示为元时仅在 UI 格式化，不能用浮点数做财务累计。

**待确认/待扩展：** 发票号、报销单号、费用科目编码、发票附件、支付状态、支付日期、财务凭证、预算调整、退回重提、预算冻结规则等。当前 `attachments` 只关联项目或成果，不能直接关联经费申请。

### 3.7 审批中心

**必须设计页面：** 我的待办、我发起的申请、审批详情、审批历史/意见。审批操作至少需要呈现通过、退回及填写意见的交互，但实际可用动作必须根据后端权限和状态决定。

**现有字段：** `approval_records` 可关联项目、成果或经费支出之一，记录 `reviewer_id`、`stage`、`decision`、`comment`、`created_at`。

**重要限制：** 当前只有审批记录表，没有完整的审批流程配置、当前节点、候选审批人、抄送、撤回、转交、会签或加签模型。前端不要自行定义正式审批流。需业务方先确认各类申请的审批步骤、审批角色、通过/退回状态和权限。

### 3.8 通知公告与消息

**必须设计页面：** 公告列表/详情、公告发布入口（仅授权角色）、个人消息列表、未读状态、标记已读。

**现有字段：** `announcements`：`author_id`、`title`、`body`、`created_at`；`notifications`：`user_id`、`body`、`read_at`、`created_at`。

**待扩展：** 公告草稿/定时发布/置顶/附件/撤回，消息标题、消息类型、业务关联 ID、跳转目标等。

### 3.9 用户、角色、院系与日志

**必须设计页面：** 用户列表、用户新增/编辑、启用/禁用、角色分配、院系列表；操作日志列表与详情。

**现有字段：** `users`、`roles`、`permissions`、`role_permissions`、`departments`、`operation_logs`。

**待确认：** 角色权限是否允许页面配置；院系是否有层级；是否需要导入用户；日志保留期限和导出权限。

### 3.10 个人资料与附件

个人资料至少展示账号、姓名、角色、院系、职称、研究方向。附件组件应展示文件名、上传人、上传时间和下载/预览入口。

当前附件表只支持项目或成果附件，文件大小、格式白名单、病毒扫描、访问授权和经费附件关联尚未完整实现。前端先设计交互，上传接口完成前不得假设上传已经成功。

## 4. 建议的导航信息架构（仅功能分组，不规定视觉样式）

- 工作台
- 科研业务：科研项目、科研人员、科研成果、经费管理
- 流程协作：审批中心、通知公告、我的消息
- 系统管理：用户与角色、院系管理、操作日志
- 个人中心：个人资料、退出登录

菜单可按角色显示不同入口。菜单顺序、侧栏/顶部/标签页等布局形式由前端团队自行设计。

## 5. 前端必须处理的通用状态

每个列表页至少有：首次加载、加载中、加载失败、无数据、搜索无结果、正常数据、分页边界。

每个表单至少有：初始、必填校验、字段格式错误、提交中、提交失败、提交成功、离开页面未保存提醒。

每个业务详情至少有：无权限、记录不存在、关联数据缺失、附件不可访问。

所有删除、撤回、作废等不可逆操作必须二次确认；涉及审批的按钮应展示操作影响和审批意见。

## 6. 数据和字段约定

| 规则 | 约定 |
|---|---|
| JSON 字段 | API 使用 camelCase；数据库字段由后端映射 |
| 日期 | `YYYY-MM-DD` |
| 时间 | ISO 8601，含时区 |
| 金额 | 整数分，例如 `amountCents` |
| 分页 | `page`、`pageSize`、`total` |
| 列表响应 | `{ "data": [], "meta": { "page": 1, "pageSize": 20, "total": 0 } }` |
| 错误响应 | `{ "error": { "code": "...", "message": "...", "fields": {} } }` |
| 密码 | 绝不返回、缓存或写入前端日志 |
| 权限 | 前端可据权限隐藏入口，后端必须再次校验 |

## 7. 当前数据库真实范围与待确认事项

当前 schema 包含 21 张表：

`departments`、`roles`、`permissions`、`role_permissions`、`users`、`researcher_profiles`、`projects`、`project_members`、`project_progress`、`project_milestones`、`achievements`、`achievement_authors`、`project_achievements`、`fund_budgets`、`fund_allocations`、`fund_expenses`、`approval_records`、`attachments`、`announcements`、`notifications`、`operation_logs`。

请前端团队在开工前把以下问题整理成清单交项目负责人确认：

1. 项目类型、级别、来源、立项/结题字段和附件要求。
2. 科研成果分类，以及论文、专利、软著、奖励等各自必填字段。
3. 经费预算科目、到账和支出审批规则、是否需要发票/报销材料。
4. 项目、成果、经费各自的审批节点、审批角色、退回和撤回规则。
5. 科研人员档案字段和数据维护权限。
6. 院系是否分级、秘书能否跨院系查看、管理员是否可配置权限。
7. 公告发布状态、附件、置顶和定时发布需求。
8. 附件允许的类型、单文件大小、总容量和下载权限。
9. 是否需要 Excel 导入/导出、统计报表和打印。
10. 数据是否需要软删除、操作审计、归档和保留期限。

**前端不得根据常见高校系统习惯自行填补上述业务规则。** 可以提出建议，但必须标记为待确认。

## 8. 当前 API 对接情况

### 8.1 接口基地址

开发服务器启动后：

`http://127.0.0.1:8000/index.php?path=/api/v1`

例如健康检查：

`GET http://127.0.0.1:8000/index.php?path=/api/v1/health`

当前采用 query path 路由，不要求 Apache 开启 URL Rewrite。后续可在服务器配置完成后再切换为简洁 REST URL。

### 8.2 已实现接口

| 方法 | path | 作用 | 当前状态 |
|---|---|---|---|
| GET | `/health` | PHP/API/数据库连通性检查 | 已实现 |
| GET | `/csrf` | 获取 CSRF token | 已实现 |
| POST | `/auth/login` | 登录 | 已实现 |
| POST | `/auth/register` | 注册 | 已实现 |
| POST | `/auth/forgot-password` | 获取重置码 | 已实现 |
| POST | `/auth/reset-password` | 重置密码 | 已实现 |
| POST | `/auth/logout` | 退出 | 已实现 |
| GET | `/me` | 当前用户与权限 | 已实现 |
| GET | `/dashboard` | 工作台基础计数 | 已实现 |
| GET/POST | `/projects`、`/projects/{id}` | 项目列表、详情、新建、编辑、删除 | 已实现 |
| GET | `/projects/{id}/members|progress|milestones|attachments` | 项目关联子资源 | 已实现 |
| GET | `/researchers`、`/researchers/{id}` | 科研人员列表、详情、删除 | 已实现 |
| GET/POST | `/achievements`、`/achievements/{id}` | 成果列表、详情、新建、编辑、删除 | 已实现 |
| GET | `/achievements/{id}/authors|attachments` | 成果作者与附件 | 已实现 |
| GET | `/funds/summary|budgets|allocations|expenses` | 经费汇总与列表 | 已实现 |
| GET | `/funds/expenses/{id}` | 支出申请详情 | 已实现 |
| GET | `/approvals`、`/approvals/{id}` | 审批列表与详情 | 已实现 |
| POST | `/approvals/{id}/decision` | 审批通过/退回 | 已实现 |
| GET/POST | `/announcements`、`/announcements/{id}` | 公告列表、详情、新建、编辑、删除 | 已实现 |
| GET | `/notifications`、`/notifications/{id}` | 消息列表与标记已读 | 已实现 |
| GET/POST | `/todos`、`/todos/{id}` | 待办 CRUD | 已实现 |
| PATCH | `/todos/{id}/toggle` | 待办完成状态切换 | 已实现 |
| GET/POST | `/admin/users`、`/admin/users/{id}` | 用户管理 | 已实现 |
| GET | `/admin/departments|roles|operation-logs` | 院系、角色、操作日志 | 已实现 |
| GET/PATCH | `/profile` | 个人资料读取与保存 | 已实现 |

注意：表中的 path 是 `/api/v1` 前缀之后的相对路径。所有业务接口均要求登录，写请求需携带 CSRF Token。

### 8.3 Session 与 CSRF 使用方式

1. 前端调用 `GET /csrf`，浏览器需保存同源 Session Cookie，并读取返回的 `csrfToken`。
2. 登录、退出等写请求使用 JSON 请求体，并在请求头中发送 `X-CSRF-Token: <csrfToken>`。
3. 登录成功响应会返回新 token，前端更新 token。
4. 每次页面刷新后可调用 `/me` 恢复用户态；若返回 `401`，视为未登录。
5. 使用 `fetch` 时同源请求建议配置 `credentials: 'same-origin'`。跨域部署需要单独设计 CORS、Cookie SameSite 和 CSRF 策略，不要直接在前端开放任意跨域。

### 8.4 请求示例

```javascript
const API = '/index.php?path=/api/v1';

// 先获取 CSRF token
const csrfRes = await fetch(`${API}/csrf`, { credentials: 'same-origin' });
const csrfJson = await csrfRes.json();
let csrfToken = csrfJson.data.csrfToken;

// 登录
const loginRes = await fetch(`${API}/auth/login`, {
  method: 'POST',
  credentials: 'same-origin',
  headers: {
    'Content-Type': 'application/json',
    'X-CSRF-Token': csrfToken
  },
  body: JSON.stringify({ username: 'admin', password: '由管理员设置的密码' })
});
const loginJson = await loginRes.json();
if (!loginRes.ok) throw new Error(loginJson.error?.message || '登录失败');
csrfToken = loginJson.data.csrfToken;

// 获取当前用户
const meRes = await fetch(`${API}/me`, { credentials: 'same-origin' });
const meJson = await meRes.json();
```

不要把示例中的账号/密码硬编码到产品代码；初始化管理员密码由部署人员设置。

### 8.5 仍属规划中的能力

以下能力当前未实现，前端也未调用：

| 模块 | 能力 | 状态 |
|---|---|---|
| 附件 | `/attachments` 文件上传/下载 | 待存储策略确认 |
| 工作流 | `POST /projects/{id}/submit` 等状态流转专用接口 | 当前通过 PATCH 状态字段实现 |
| 审批流 | 多级审批路由与条件分支 | 当前为单级通过/退回 |
| 权限 | 基于 `config/permissions.php` 的细粒度接口鉴权 | 配置已就绪，控制器未强制校验 |
| 邮件/短信 | 真实验证码投递与密码找回 | 演示环境直接显示重置码 |

当前前端页面已全部切换为真实 API，不再依赖 Mock 适配器。

## 9. 前后端集成方式

**推荐：前端独立开发、同源部署、通过 JSON API 通信。**

- 前端源代码：由前端团队独立管理 Git 仓库或独立目录。
- 开发期：前端本地开发服务器代理 API 请求到 PHP 后端；代理配置由前端框架决定。
- 集成期：前端构建产物（例如 `dist/`）经项目负责人审查后，放到 PHP 项目的 `public/` 下单独目录。
- PHP 后端：保留 `app/`、`config/`、`database/`、`routes/`、`scripts/`，不让前端覆盖。
- 登录态：优先使用同源 Session Cookie，不把 Session ID 放 localStorage。
- API 未完成：使用单独的 mock adapter；后端完成后替换 adapter，不重写页面。

前端团队最终交付时必须提供：完整源代码、依赖锁文件、安装/启动/构建命令、构建产物、API 配置说明、页面路由清单、Mock 与真实接口差异清单。

## 10. 前端验收标准

- 所有必需模块均有页面入口和完整主流程。
- 设计系统、页面布局和交互由前端团队自主设计，评审通过。
- 页面具备加载、空、错误、无权限和正常状态。
- 表单具备前端校验；服务端校验错误能准确展示到字段。
- 列表支持约定的分页、筛选、排序；不伪造后端未支持的筛选项。
- 权限菜单与后端 `/me` 权限字段一致；无权限 API 返回时正确处理。
- 金额以整数分传输，不做浮点累计。
- 不展示密码、Session token 或敏感配置。
- Mock 数据清晰标识，正式环境不混用演示数据。
- 所有写操作只在后端返回成功后提示保存成功。
- 提供桌面和移动端适配方案，键盘可操作，表单标签和错误提示可访问。

## 11. 前端提交物与评审流程

### 第一轮：设计方案（先提交，不急着全量编码）

- 信息架构/导航结构。
- 关键页面设计稿：登录、工作台、项目列表、项目详情/表单、成果、经费、审批、人员、系统管理。
- 主要交互流程：项目申报/审批、成果登记、经费申请/审批。
- 设计系统说明：色彩、字体、间距、组件、响应式断点（由前端团队决定）。

### 第二轮：前端基础工程

- 技术选型与目录结构。
- 登录与路由守卫。
- 全局用户态、API client、错误处理、Mock adapter。
- 通用表格、表单、上传、分页、消息提示等组件。

### 第三轮：业务页面

按项目 → 人员/成果 → 经费 → 审批/通知 → 系统管理顺序完成。

### 第四轮：接口联调与验收

每个模块提供接口对照表、成功/失败用例、权限用例、页面截图和未解决问题。不得把未实现接口标记为已联调。

## 12. 变更申请模板

如前端发现缺少字段、接口或流程，请按以下格式提出，不要直接修改数据库：

```text
模块：
页面/功能：
当前缺少的字段或接口：
前端需要它完成什么操作：
建议字段名称及类型：
是否必填：
数据来源/业务规则：
涉及角色和权限：
是否影响已有数据：
前端临时 Mock 方案：

等待项目负责人确认后，由后端更新数据库/API 契约。
```

---

## 13. 交接结论

前端团队的工作不是套用本包中的某个模板，而是根据本说明自主完成一套完整、可用、可维护的科研管理系统前端。本文约束的是**业务功能、数据边界、角色边界、接口协作和验收标准**，不约束视觉创意。后端当前仅有基础 API 与初版数据库，业务 CRUD、完整权限和审批流仍需后续开发。
