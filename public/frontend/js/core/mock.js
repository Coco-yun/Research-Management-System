// 演示数据适配器：所有响应带 __mock: true，写操作在浏览器本地持久化。
// 后端接口实现后，页面移除 { mock: true } 即可切换真实接口。

const delay = () => new Promise(resolve => setTimeout(resolve, 220));
const wrap = (data, meta) => ({ data, ...(meta ? { meta } : {}), __mock: true });

const departments = [
  { id: 1, code: 'CS', name: '计算机学院' },
  { id: 2, code: 'MSE', name: '材料科学与工程学院' },
  { id: 3, code: 'EM', name: '经济管理学院' }
];

const users = [
  { id: 1, username: 'admin', realName: '系统管理员', role: 'admin', departmentId: 1, departmentName: '计算机学院', active: true, title: '—', researchField: '—' },
  { id: 2, username: 'secretary', realName: '李秘书', role: 'secretary', departmentId: 1, departmentName: '计算机学院', active: true, title: '科研秘书', researchField: '科研管理' },
  { id: 3, username: 'zhang', realName: '张明远', role: 'researcher', departmentId: 1, departmentName: '计算机学院', active: true, title: '教授', researchField: '人工智能与数据挖掘' },
  { id: 4, username: 'chen', realName: '陈晓雯', role: 'researcher', departmentId: 2, departmentName: '材料科学与工程学院', active: true, title: '副教授', researchField: '高分子材料' },
  { id: 5, username: 'wang', realName: '王建国', role: 'researcher', departmentId: 1, departmentName: '计算机学院', active: false, title: '讲师', researchField: '软件工程' }
];

const projects = [
  { id: 101, code: 'KY-2025-001', name: '智能科研数据分析平台', ownerId: 3, ownerName: '张明远', departmentId: 1, departmentName: '计算机学院', status: 'active', startDate: '2025-01-10', endDate: '2026-12-31', description: '构建科研项目数据归集与分析能力。', createdAt: '2025-01-12T09:20:00+08:00' },
  { id: 102, code: 'KY-2025-002', name: '高性能复合材料结构研究', ownerId: 4, ownerName: '陈晓雯', departmentId: 2, departmentName: '材料科学与工程学院', status: 'submitted', startDate: '2025-03-01', endDate: '2027-02-28', description: '面向工程应用的新材料性能研究。', createdAt: '2025-02-26T14:05:00+08:00' },
  { id: 103, code: 'KY-2024-017', name: '区域创新政策效果评估', ownerId: 3, ownerName: '张明远', departmentId: 1, departmentName: '计算机学院', status: 'returned', startDate: '2024-09-01', endDate: '2026-08-31', description: '待补充研究方案后重新提交。', createdAt: '2024-08-20T10:30:00+08:00' },
  { id: 104, code: 'KY-2024-009', name: '知识图谱构建与检索', ownerId: 5, ownerName: '王建国', departmentId: 1, departmentName: '计算机学院', status: 'approved', startDate: '2024-05-01', endDate: '2026-04-30', description: '领域知识图谱建设。', createdAt: '2024-04-18T16:40:00+08:00' },
  { id: 105, code: 'KY-2023-031', name: '绿色制造工艺优化', ownerId: 4, ownerName: '陈晓雯', departmentId: 2, departmentName: '材料科学与工程学院', status: 'closing', startDate: '2023-07-01', endDate: '2026-06-30', description: '进入结题准备阶段。', createdAt: '2023-06-25T11:00:00+08:00' },
  { id: 106, code: 'KY-2023-004', name: '科研管理流程数字化', ownerId: 3, ownerName: '张明远', departmentId: 1, departmentName: '计算机学院', status: 'draft', startDate: '2026-01-01', endDate: '2027-12-31', description: '草稿，尚未提交审核。', createdAt: '2025-12-02T08:15:00+08:00' },
  { id: 107, code: 'KY-2022-012', name: '基础算法性能基准库', ownerId: 5, ownerName: '王建国', departmentId: 1, departmentName: '计算机学院', status: 'archived', startDate: '2022-03-01', endDate: '2024-02-28', description: '已归档。', createdAt: '2022-02-21T13:00:00+08:00' }
];

const projectMembers = {
  101: [{ id: 1, userId: 3, userName: '张明远', memberRole: '负责人' }, { id: 2, userId: 4, userName: '陈晓雯', memberRole: '参与人' }],
  102: [{ id: 3, userId: 4, userName: '陈晓雯', memberRole: '负责人' }],
  106: [{ id: 4, userId: 3, userName: '张明远', memberRole: '负责人' }]
};
const projectProgress = {
  101: [
    { id: 1, projectId: 101, authorId: 3, authorName: '张明远', content: '完成需求分析并确定技术路线。', percent: 30, createdAt: '2025-03-15T10:00:00+08:00' },
    { id: 2, projectId: 101, authorId: 3, authorName: '张明远', content: '原型系统上线试运行。', percent: 65, createdAt: '2025-10-08T15:30:00+08:00' }
  ]
};
const projectMilestones = {
  101: [
    { id: 1, projectId: 101, name: '方案评审', dueDate: '2025-04-30', status: 'done' },
    { id: 2, projectId: 101, name: '中期检查', dueDate: '2026-01-31', status: 'done' },
    { id: 3, projectId: 101, name: '结题验收', dueDate: '2026-12-31', status: 'pending' }
  ]
};
const attachments = {
  101: [{ id: 1, fileName: '项目中期报告.pdf', uploaderName: '张明远', uploadedAt: '2026-01-20T09:00:00+08:00' }]
};

const achievements = [
  { id: 201, title: '基于图神经网络的科研实体识别', type: 'paper', ownerId: 3, ownerName: '张明远', departmentId: 1, departmentName: '计算机学院', status: 'approved', publicationDate: '2025-11-20', description: 'EI 收录论文。', createdAt: '2025-11-21T10:00:00+08:00' },
  { id: 202, title: '一种复合材料成型装置', type: 'patent', ownerId: 4, ownerName: '陈晓雯', departmentId: 2, departmentName: '材料科学与工程学院', status: 'submitted', publicationDate: '2026-01-08', description: '发明专利申请中。', createdAt: '2026-01-09T09:00:00+08:00' },
  { id: 203, title: '科研项目管理系统 V1.0', type: 'software', ownerId: 3, ownerName: '张明远', departmentId: 1, departmentName: '计算机学院', status: 'draft', publicationDate: '2026-02-01', description: '软件著作权待登记。', createdAt: '2026-02-02T16:00:00+08:00' },
  { id: 204, title: '青年科技创新奖', type: 'award', ownerId: 5, ownerName: '王建国', departmentId: 1, departmentName: '计算机学院', status: 'approved', publicationDate: '2025-06-18', description: '校级奖励。', createdAt: '2025-06-19T11:00:00+08:00' }
];
const achievementAuthors = {
  201: [{ id: 1, achievementId: 201, userId: 3, userName: '张明远', authorOrder: 1 }, { id: 2, achievementId: 201, userId: 4, userName: '陈晓雯', authorOrder: 2 }]
};

const budgets = [
  { id: 301, projectId: 101, projectName: '智能科研数据分析平台', category: '设备费', amountCents: 50000000 },
  { id: 302, projectId: 101, projectName: '智能科研数据分析平台', category: '劳务费', amountCents: 20000000 },
  { id: 303, projectId: 102, projectName: '高性能复合材料结构研究', category: '材料费', amountCents: 80000000 }
];
const allocations = [
  { id: 401, budgetId: 301, amountCents: 30000000, receivedDate: '2025-04-10', note: '第一批到账' },
  { id: 402, budgetId: 301, amountCents: 20000000, receivedDate: '2025-10-15', note: '第二批到账' },
  { id: 403, budgetId: 302, amountCents: 10000000, receivedDate: '2026-01-20', note: '首批劳务费' }
];
const expenses = [
  { id: 501, budgetId: 301, projectId: 101, projectName: '智能科研数据分析平台', category: '设备费', applicantId: 3, applicantName: '张明远', amountCents: 1250000, status: 'submitted', description: '服务器配件采购', createdAt: '2026-03-11T09:30:00+08:00' },
  { id: 502, budgetId: 302, projectId: 101, projectName: '智能科研数据分析平台', category: '劳务费', applicantId: 3, applicantName: '张明远', amountCents: 800000, status: 'approved', description: '研究生劳务发放', createdAt: '2026-02-20T14:10:00+08:00' },
  { id: 503, budgetId: 303, projectId: 102, projectName: '高性能复合材料结构研究', category: '材料费', applicantId: 4, applicantName: '陈晓雯', amountCents: 2300000, status: 'returned', description: '材料采购（需补充发票信息）', createdAt: '2026-01-28T11:05:00+08:00' }
];

const approvals = [
  { id: 601, targetType: 'project', targetId: 102, targetTitle: '高性能复合材料结构研究', subjectName: '陈晓雯', stage: '院系初审', reviewerId: 2, reviewerName: '李秘书', decision: 'pending', comment: '', createdAt: '2026-02-27T10:00:00+08:00' },
  { id: 602, targetType: 'expense', targetId: 501, targetTitle: '服务器配件采购', subjectName: '张明远', stage: '经费审批', reviewerId: 2, reviewerName: '李秘书', decision: 'pending', comment: '', createdAt: '2026-03-11T09:35:00+08:00' },
  { id: 603, targetType: 'achievement', targetId: 202, targetTitle: '一种复合材料成型装置', subjectName: '陈晓雯', stage: '成果审核', reviewerId: 2, reviewerName: '李秘书', decision: 'approved', comment: '材料齐全，同意登记。', createdAt: '2026-01-10T15:20:00+08:00' },
  { id: 604, targetType: 'expense', targetId: 503, targetTitle: '材料采购', subjectName: '陈晓雯', stage: '经费审批', reviewerId: 2, reviewerName: '李秘书', decision: 'returned', comment: '请补充发票信息后重提。', createdAt: '2026-01-30T16:45:00+08:00' }
];

const announcements = [
  { id: 701, authorId: 2, authorName: '李秘书', title: '2026 年度科研项目申报通知', body: '本年度项目申报自 3 月 1 日起开放，请负责人提前准备材料。', status: 'published', createdAt: '2026-02-25T09:00:00+08:00' },
  { id: 702, authorId: 1, authorName: '系统管理员', title: '系统维护公告', body: '本周日 22:00-24:00 进行系统维护，期间暂停服务。', status: 'published', createdAt: '2026-02-18T18:30:00+08:00' }
];

const notifications = [
  { id: 801, userId: 3, body: '您负责的项目「智能科研数据分析平台」有一条新的进度记录。', readAt: null, createdAt: '2026-03-12T08:10:00+08:00' },
  { id: 802, userId: 3, body: '经费支出申请「服务器配件采购」已进入审批环节。', readAt: null, createdAt: '2026-03-11T09:40:00+08:00' },
  { id: 803, userId: 3, body: '公告「2026 年度科研项目申报通知」已发布。', readAt: '2026-02-25T10:00:00+08:00', createdAt: '2026-02-25T09:05:00+08:00' }
];

const roles = [
  { code: 'admin', name: '系统管理员', permissions: ['dashboard.view'] },
  { code: 'secretary', name: '科研秘书', permissions: ['dashboard.view'] },
  { code: 'researcher', name: '科研人员', permissions: ['dashboard.view'] }
];

const operationLogs = [
  { id: 1, username: 'admin', action: '登录系统', target: '工作台', createdAt: '2026-03-12T09:02:00+08:00' },
  { id: 2, username: 'secretary', action: '审批通过', target: '一种复合材料成型装置', createdAt: '2026-01-10T15:20:00+08:00' },
  { id: 3, username: 'zhang', action: '更新进度', target: '智能科研数据分析平台', createdAt: '2025-10-08T15:30:00+08:00' }
];

const todos = [
  { id: 1, title: '整理项目月度进度', date: '2026-12-10', priority: 'high', done: false, description: '汇总各在研项目进度并更新工作台。', createdAt: '2026-12-07T09:00:00+08:00' },
  { id: 2, title: '提交经费报销单', date: '2026-12-15', priority: 'normal', done: false, description: '整理发票并提交财务报销流程。', createdAt: '2026-12-07T09:10:00+08:00' },
  { id: 3, title: '复核成果登记材料', date: '2026-12-31', priority: 'low', done: false, description: '复核本月新增成果的附件与作者信息。', createdAt: '2026-12-07T09:20:00+08:00' }
];

const STORAGE_KEY = 'research-system-mock-v1';
const collections = { projects, achievements, users, departments, announcements, approvals, expenses, notifications, budgets, allocations, operationLogs, todos };

function loadPersisted() {
  try {
    const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
    Object.entries(collections).forEach(([key, list]) => {
      if (Array.isArray(saved[key])) list.splice(0, list.length, ...saved[key]);
    });
  } catch { /* 忽略损坏的本地缓存 */ }
}

function persist() {
  try {
    const payload = {};
    Object.entries(collections).forEach(([key, list]) => { payload[key] = list; });
    localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
  } catch { /* 存储不可用时仅保留当前会话 */ }
}

loadPersisted();

function parse(path) {
  const [clean = '/', queryString = ''] = String(path).split('?');
  const query = {};
  if (queryString) new URLSearchParams(queryString).forEach((value, key) => { query[key] = value; });
  return { clean, query };
}
function paginate(list, query) {
  const page = Math.max(1, Number(query.page || 1));
  const pageSize = Math.max(1, Number(query.pageSize || 10));
  return wrap(list.slice((page - 1) * pageSize, page * pageSize), { page, pageSize, total: list.length });
}
function keywordMatch(query, ...values) {
  const kw = String(query.keyword || '').trim().toLowerCase();
  return !kw || values.some(value => String(value ?? '').toLowerCase().includes(kw));
}

function getList(clean, query) {
  switch (clean) {
    case '/projects': return paginate(projects.filter(item =>
      keywordMatch(query, item.code, item.name) && (!query.status || item.status === query.status) &&
      (!query.departmentId || item.departmentId === Number(query.departmentId)) &&
      (!query.ownerId || item.ownerId === Number(query.ownerId))), query);
    case '/researchers': return paginate(users.filter(item => item.role === 'researcher' && keywordMatch(query, item.username, item.realName)), query);
    case '/achievements': return paginate(achievements.filter(item => keywordMatch(query, item.title) && (!query.type || item.type === query.type)), query);
    case '/funds/budgets': return paginate(budgets, query);
    case '/funds/allocations': return paginate(allocations, query);
    case '/funds/expenses': return paginate(expenses.filter(item => keywordMatch(query, item.description, item.projectName) && (!query.status || item.status === query.status)), query);
    case '/approvals': return paginate(approvals.filter(item => keywordMatch(query, item.targetTitle, item.subjectName) && (!query.decision || item.decision === query.decision)), query);
    case '/announcements': return paginate(announcements.filter(item => keywordMatch(query, item.title, item.body)), query);
    case '/notifications': return paginate(notifications.filter(item => keywordMatch(query, item.body) && (!query.unread || item.readAt === null)), query);
    case '/admin/users': return paginate(users.filter(item => keywordMatch(query, item.username, item.realName)), query);
    case '/admin/departments': return paginate(departments, query);
    case '/admin/roles': return paginate(roles, query);
    case '/admin/operation-logs': return paginate(operationLogs.filter(item =>
      keywordMatch(query, item.username, item.action, item.target)), query);
    case '/todos': return paginate(todos.filter(item => keywordMatch(query, item.title, item.description)), query);
    default: return null;
  }
}

function getDetail(clean) {
  const patterns = [
    [/^\/projects\/(\d+)$/, id => projects.find(item => item.id === Number(id))],
    [/^\/projects\/(\d+)\/members$/, id => projectMembers[id] || []],
    [/^\/projects\/(\d+)\/progress$/, id => projectProgress[id] || []],
    [/^\/projects\/(\d+)\/milestones$/, id => projectMilestones[id] || []],
    [/^\/projects\/(\d+)\/attachments$/, id => attachments[id] || []],
    [/^\/researchers\/(\d+)$/, id => users.find(item => item.id === Number(id))],
    [/^\/achievements\/(\d+)$/, id => achievements.find(item => item.id === Number(id))],
    [/^\/achievements\/(\d+)\/authors$/, id => achievementAuthors[id] || []],
    [/^\/funds\/expenses\/(\d+)$/, id => expenses.find(item => item.id === Number(id))],
    [/^\/approvals\/(\d+)$/, id => approvals.find(item => item.id === Number(id))],
    [/^\/announcements\/(\d+)$/, id => announcements.find(item => item.id === Number(id))],
    [/^\/admin\/users\/(\d+)$/, id => users.find(item => item.id === Number(id))],
    [/^\/admin\/departments\/(\d+)$/, id => departments.find(item => item.id === Number(id))],
    [/^\/todos\/(\d+)$/, id => todos.find(item => item.id === Number(id))]
  ];
  for (const [regex, loader] of patterns) {
    const matched = clean.match(regex);
    if (matched) return wrap(loader(matched[1]) || null);
  }
  return null;
}

function collectionFor(clean) {
  const map = [
    [/^\/projects(?:\/|$)/, projects],
    [/^\/achievements(?:\/|$)/, achievements],
    [/^\/admin\/users(?:\/|$)/, users],
    [/^\/researchers(?:\/|$)/, users],
    [/^\/admin\/departments(?:\/|$)/, departments],
    [/^\/announcements(?:\/|$)/, announcements],
    [/^\/approvals(?:\/|$)/, approvals],
    [/^\/funds\/expenses(?:\/|$)/, expenses],
    [/^\/funds\/budgets(?:\/|$)/, budgets],
    [/^\/funds\/allocations(?:\/|$)/, allocations],
    [/^\/notifications(?:\/|$)/, notifications],
    [/^\/todos(?:\/|$)/, todos]
  ];
  const hit = map.find(([regex]) => regex.test(clean));
  return hit ? hit[1] : null;
}

function logAction(action, target) {
  operationLogs.unshift({
    id: Date.now(), username: 'admin', action, target,
    createdAt: new Date().toISOString()
  });
}

function applyWrite(method, clean, payload) {
  const toggleMatch = clean.match(/^\/todos\/(\d+)\/toggle$/);
  if (toggleMatch) {
    const record = todos.find(item => item.id === Number(toggleMatch[1]));
    if (!record) return wrap(null);
    record.done = !record.done;
    logAction(record.done ? '完成待办' : '恢复待办', record.title);
    persist();
    return wrap(record);
  }

  const decisionMatch = clean.match(/^\/approvals\/(\d+)\/decision$/);
  if (decisionMatch) {
    const record = approvals.find(item => item.id === Number(decisionMatch[1]));
    if (!record) return wrap(null);
    record.decision = payload.decision || record.decision;
    record.comment = payload.comment || '';
    logAction(payload.decision === 'approved' ? '审批通过' : '审批退回', record.targetTitle);
    persist();
    return wrap(record);
  }

  const list = collectionFor(clean);
  if (!list) return wrap({ ...payload, id: payload.id || Date.now(), mockSaved: true });

  const idMatch = clean.match(/\/(\d+)$/);
  if (method === 'POST' && !idMatch) {
    const record = {
      ...payload,
      id: Number(payload.id) || Date.now(),
      createdAt: new Date().toISOString(),
      mockSaved: true
    };
    if (list === users) {
      record.active = true;
      const dept = departments.find(item => item.id === Number(record.departmentId));
      record.departmentName = dept?.name || record.departmentName || '—';
      record.title = record.title || '—';
      record.researchField = record.researchField || '—';
    }
    if (list === projects) {
      const owner = users.find(item => item.id === Number(record.ownerId));
      const dept = departments.find(item => item.id === Number(record.departmentId));
      record.ownerName = owner?.realName || record.ownerName || '—';
      record.departmentName = dept?.name || record.departmentName || '—';
      record.status = record.status || 'draft';
    }
    if (list === achievements) {
      const owner = users.find(item => item.id === Number(record.ownerId));
      const dept = departments.find(item => item.id === Number(record.departmentId));
      record.ownerName = owner?.realName || record.ownerName || '—';
      record.departmentName = dept?.name || record.departmentName || '—';
      record.status = record.status || 'draft';
    }
    list.push(record);
    logAction('新建记录', record.name || record.title || record.realName || '记录');
    persist();
    return wrap(record);
  }

  if (!idMatch) return wrap(null);
  const index = list.findIndex(item => item.id === Number(idMatch[1]));
  if (index < 0) return wrap(null);

  if (method === 'DELETE') {
    const [removed] = list.splice(index, 1);
    logAction('删除记录', removed.name || removed.title || removed.realName || '记录');
    persist();
    return wrap({ deleted: true, mockSaved: true });
  }

  Object.assign(list[index], payload);
  logAction('更新记录', list[index].name || list[index].title || list[index].realName || '记录');
  persist();
  return wrap(list[index]);
}

function summaryPayload() {
  return {
    projects: projects.length,
    achievements: achievements.length,
    approvals: approvals.filter(item => item.decision === 'pending').length,
    messages: notifications.filter(item => !item.readAt).length
  };
}

export async function mockAdapter(path, method = 'GET', body = {}) {
  await delay();
  const { clean, query } = parse(path);

  if (method === 'GET') {
    if (clean === '/dashboard') return wrap({ counts: summaryPayload() });
    if (clean === '/profile') return wrap(users[0]);
    if (clean === '/funds/summary') {
      const budgetCents = budgets.reduce((sum, item) => sum + Number(item.amountCents || 0), 0);
      const receivedCents = allocations.reduce((sum, item) => sum + Number(item.amountCents || 0), 0);
      const spentCents = expenses.filter(item => item.status === 'approved')
        .reduce((sum, item) => sum + Number(item.amountCents || 0), 0);
      return wrap({ budgetCents, receivedCents, balanceCents: receivedCents - spentCents });
    }
    return getDetail(clean) || getList(clean, query) || wrap(null);
  }

  if (['POST', 'PATCH', 'PUT'].includes(method)) {
    return applyWrite(method, clean, body && typeof body === 'object' ? body : {});
  }
  if (method === 'DELETE') return applyWrite(method, clean, {});
  return wrap(null);
}
