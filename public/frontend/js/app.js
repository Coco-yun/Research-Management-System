import { api } from './core/api.js?v=20261212ae';
import {
  restoreSession, isAuthenticated, currentUser, can, hasRole, clearSession, logout
} from './core/auth.js?v=20261212ae';
import { defineRoutes, startRouter, navigate } from './core/router.js?v=20261212ae';
import { el, mountApp, toast, stateBlock } from './core/ui.js?v=20261212ae';
import * as loginView from './pages/login.js?v=20261212ae';
import * as dashboardView from './pages/dashboard.js?v=20261212ae';
import * as calendarView from './pages/calendar.js?v=20261212ae';
import * as analyticsView from './pages/analytics.js?v=20261212ae';
import * as business from './pages/business.js?v=20261212ae';
import * as collab from './pages/collab.js?v=20261212ae';
import { archiveView } from './pages/documents.js?v=20261212ae';


const menuGroups = [
  { title: '工作台', items: [
    { path: '/dashboard', label: '工作台', icon: '▦' },
    { path: '/calendar', label: '日历', icon: '▣' },
    { path: '/analytics', label: '数据看板', icon: '▤' }
  ] },
  { title: '科研业务', items: [
    { path: '/projects', label: '科研项目', icon: '▤' },
    { path: '/researchers', label: '科研人员', icon: '◉', hideFor: ['researcher'] },
    { path: '/achievements', label: '科研成果', icon: '◆' },
    { path: '/funds', label: '经费管理', icon: '¥' },
    { path: '/documents', label: '科研资料档案库', icon: '▧' }
  ] },
  { title: '流程协作', items: [
    { path: '/approvals', label: '审批中心', icon: '✓' },
    { path: '/announcements', label: '通知公告', icon: '◧' },
    { path: '/messages', label: '我的消息', icon: '✉' }
  ] },
  { title: '系统管理', roles: ['admin'], items: [
    { path: '/admin/users', label: '用户与角色', icon: '⚙' },
    { path: '/admin/departments', label: '院系管理', icon: '▥' },
    { path: '/admin/logs', label: '操作日志', icon: '≡' }
  ] },
  { title: '个人中心', items: [{ path: '/profile', label: '个人资料', icon: '☻' }] }
];

const routes = [
  { path: '/login', view: loginView, auth: false, title: '登录' },
  { path: '/dashboard', view: dashboardView, auth: true, title: '工作台', subtitle: '科研业务概览', permission: 'dashboard.view' },
  { path: '/calendar', view: calendarView, auth: true, title: '日历', subtitle: '项目里程碑与业务日程' },
  { path: '/analytics', view: analyticsView, auth: true, title: '数据看板', subtitle: '项目、成果、经费与审批多维分析' },

  { path: '/projects', view: business.projectsView, auth: true, permission: 'projects.view', title: '科研项目', subtitle: '项目申报与全过程管理' },
  { path: '/projects/new', view: business.projectFormView, auth: true, permission: 'projects.edit', title: '新建项目', subtitle: '仅提交已定义字段' },
  { path: '/projects/:id', view: business.projectDetailView, auth: true, permission: 'projects.view', title: '项目详情', subtitle: '项目信息与进度' },
  { path: '/projects/:id/edit', view: business.projectFormView, auth: true, permission: 'projects.edit', title: '编辑项目', subtitle: '修改项目基础信息' },
  { path: '/researchers', view: business.researchersView, auth: true, permission: 'researchers.view', title: '科研人员', subtitle: '人员档案与资料维护' },
  { path: '/researchers/:id', view: business.researcherDetailView, auth: true, permission: 'researchers.view', title: '人员档案', subtitle: '科研人员档案' },
  { path: '/achievements', view: business.achievementsView, auth: true, permission: 'achievements.view', title: '科研成果', subtitle: '成果登记与作者排序' },
  { path: '/achievements/new', view: business.achievementFormView, auth: true, permission: 'achievements.edit', title: '登记成果', subtitle: '成果信息登记' },
  { path: '/achievements/:id', view: business.achievementDetailView, auth: true, permission: 'achievements.view', title: '成果详情', subtitle: '成果信息与作者排序' },
  { path: '/achievements/:id/edit', view: business.achievementFormView, auth: true, permission: 'achievements.edit', title: '编辑成果', subtitle: '修改成果登记信息' },
  { path: '/documents', view: archiveView, auth: true, permissionsAny: ['projects.view','achievements.view'], title: '科研资料档案库', subtitle: '科研附件分类与归档' },
  { path: '/funds', view: business.fundsView, auth: true, permission: 'funds.view', title: '经费管理', subtitle: '预算、到账与支出申请' },
  { path: '/funds/expenses/:id', view: business.expenseDetailView, auth: true, permission: 'funds.view', title: '支出申请详情', subtitle: '经费支出申请' },

  { path: '/approvals', view: collab.approvalsView, auth: true, permission: 'approvals.view', title: '审批中心', subtitle: '待办审批与申请记录' },
  { path: '/approvals/:id', view: collab.approvalDetailView, auth: true, permission: 'approvals.view', title: '审批详情', subtitle: '审批记录与意见' },
  { path: '/announcements', view: collab.announcementsView, auth: true, permission: 'announcements.view', title: '通知公告', subtitle: '公告列表与详情' },
  { path: '/announcements/new', view: collab.announcementFormView, auth: true, permission: 'announcements.edit', title: '发布公告', subtitle: '公告发布入口' },
  { path: '/announcements/:id', view: collab.announcementDetailView, auth: true, permission: 'announcements.view', title: '公告详情', subtitle: '公告正文' },
  { path: '/announcements/:id/edit', view: collab.announcementFormView, auth: true, permission: 'announcements.edit', title: '编辑公告', subtitle: '修改公告内容' },
  { path: '/messages', view: collab.messagesView, auth: true, permission: 'notifications.view', title: '我的消息', subtitle: '个人消息与未读状态' },

  { path: '/admin/users', view: collab.adminUsersView, auth: true, title: '用户与角色', subtitle: '账号、角色与权限', roles: ['admin'] },
  { path: '/admin/users/new', view: collab.adminUserFormView, auth: true, title: '新增用户', subtitle: '账号与角色', roles: ['admin'] },
  { path: '/admin/users/:id/reset-password', view: collab.adminPasswordResetView, auth: true, permission: 'admin.manage', roles: ['admin'], title: '安全重置密码' },
  { path: '/admin/users/:id/edit', view: collab.adminUserFormView, auth: true, title: '编辑用户', subtitle: '修改账号与角色', roles: ['admin'] },
  { path: '/admin/departments', view: collab.adminDepartmentsView, auth: true, title: '院系管理', subtitle: '院系基础数据', roles: ['admin'] },
  { path: '/admin/logs', view: collab.adminLogsView, auth: true, title: '操作日志', subtitle: '系统操作审计记录', roles: ['admin'] },
  { path: '/profile', view: collab.profileView, auth: true, title: '个人资料', subtitle: '当前账号信息' }
];

defineRoutes(routes);

function allowedMenu(path){const route=routes.find(r=>r.path===path);return (!route?.permission||can(route.permission))&&(!route?.permissionsAny||route.permissionsAny.some(can));}
function visibleGroups(user) {
  return menuGroups
    .filter(group => !group.roles || group.roles.includes(user.role))
    .map(group => ({
      ...group,
      items: group.items.filter(item => (!item.hideFor || !item.hideFor.includes(user.role)) && allowedMenu(item.path))
    }));
}

function headerNavItem(label, path, activePath) {
  const active = activePath === path || (path !== '/dashboard' && activePath.startsWith(`${path}/`));
  return el('a', {
    class: `header-nav-item${active ? ' active' : ''}`,
    href: `#${path}`,
    title: label
  }, label);
}

const RAIL_KEY = 'ui:rail';
function isRail() {
  try { return localStorage.getItem(RAIL_KEY) === '1'; } catch (e) { return false; }
}
function header(user, activePath) {
  const mainPaths = ['/dashboard', '/calendar', '/analytics', '/projects', '/achievements', '/funds', '/approvals', '/announcements', '/messages'];
  return el('header', { class: 'global-header' }, [
    el('div', { class: 'header-brand' }, [
      el('span', { class: 'brand-mark', text: '科' }),
      el('span', { text: '科研管理系统' })
    ]),
    el('nav', { class: 'header-nav' }, mainPaths.filter(allowedMenu).map(path => headerNavItem(
      ({ '/dashboard': '工作台', '/calendar': '日历', '/analytics': '数据看板', '/projects': '科研项目', '/achievements': '科研成果', '/funds': '经费管理', '/approvals': '审批中心', '/announcements': '通知公告', '/messages': '我的消息' })[path],
      path,
      activePath
    ))),
    el('div', { class: 'header-tools' }, [
      el('button', {
        class: 'header-icon side-toggle', type: 'button', title: '收起/展开侧栏', 'data-tip': '展开侧栏',
        onclick: () => {
          const frame = document.querySelector('.app-frame');
          if (!frame) return;
          const rail = !frame.classList.contains('is-rail');
          frame.classList.toggle('is-rail', rail);
          try { localStorage.setItem(RAIL_KEY, rail ? '1' : '0'); } catch (e) { /* ignore */ }
          const btn = document.querySelector('.side-toggle');
          if (btn) { btn.setAttribute('data-tip', rail ? '展开侧栏' : '收起侧栏'); }
        }
      }, '☰'),
      el('button', {
        class: 'header-icon', type: 'button', title: '搜索', 'data-tip': '搜索',
        onclick: () => document.querySelector('.search-box input')?.focus()
      }, '⌕'),
      el('button', { class: 'header-icon', type: 'button', title: '我的消息', 'data-tip': '我的消息', onclick: () => navigate('/messages') }, '✉'),
      el('button', { class: 'header-icon has-dot', type: 'button', title: '通知公告', 'data-tip': '通知公告', onclick: () => navigate('/announcements') }, '◧'),
      el('button', {
        class: 'header-avatar', type: 'button', title: '个人资料', 'data-tip': '个人资料', onclick: () => navigate('/profile')
      }, (user.realName || user.username || '用').slice(0, 1))
    ])
  ]);
}

function sidebar(user, activePath) {
  const nav = visibleGroups(user).map(group => el('div', { class: 'nav-group' }, [
    el('div', { class: 'nav-group-title', text: group.title }),
    ...group.items.map(item => el('a', {
      class: `nav-item${activePath === item.path || (item.path === '/projects' && activePath.startsWith('/projects/')) ? ' active' : ''}`,
      href: `#${item.path}`,
      title: item.label
    }, [
      el('span', { class: 'nav-icon', text: item.icon }),
      el('span', { text: item.label }),
      (item.path === '/approvals' && window.__approvalPending ? el('span', { class: 'nav-count', text: String(window.__approvalPending) }) : null) ||
      (item.count ? el('span', { class: 'nav-count', text: String(item.count) }) : null)
    ]))
  ]));

  const logoutButton = el('button', {
    class: 'nav-item logout-btn', type: 'button', style: { width: '100%' },
    onclick: async () => {
      await logout();
      toast('已退出登录', 'success');
      navigate('/login', { replace: true });
    }
  }, [el('span', { class: 'nav-icon', text: '⇥' }), el('span', { text: '退出登录' })]);

  return el('aside', { class: 'sidebar' }, [
    el('div', { class: 'sidebar-brand' }, [
      el('span', { class: 'brand-mark', text: '科' }),
      el('span', { text: '科研管理系统' })
    ]),
    el('div', { class: 'profile-mini' }, [
      el('div', { class: 'avatar-lg', text: (user.realName || user.username || '用').slice(0, 1) }),
      el('div', { class: 'welcome', text: '欢迎回来' }),
      el('div', { class: 'name', text: user.realName || user.username })
    ]),
    el('nav', { class: 'sidebar-nav' }, nav),
    el('div', { class: 'sidebar-foot' }, logoutButton)
  ]);
}

function globalSearch() {
  const box = el('div', { class: 'search-box search-live' });
  const input = el('input', {
    type: 'search', placeholder: '搜索项目、成果、公告、审批…',
    'aria-label': '全局搜索', autocomplete: 'off'
  });
  const results = el('div', { class: 'search-results', hidden: true });
  box.append(el('span', { text: '⌕', 'aria-hidden': 'true' }), input, results);

  const sources = [
    ['/projects', '项目', row => `/projects/${row.id}`, row => row.name],
    ['/achievements', '成果', row => `/achievements/${row.id}`, row => row.title],
    ['/announcements', '公告', row => `/announcements/${row.id}`, row => row.title],
    ['/approvals', '审批', row => `/approvals/${row.id}`, row => row.targetTitle],
    ['/researchers', '人员', row => `/researchers/${row.id}`, row => row.realName]
  ];

  let timer = null;
  async function run() {
    const keyword = input.value.trim();
    if (!keyword) { results.hidden = true; results.replaceChildren(); return; }
    try {
      const groups = await Promise.all(sources.filter(([path])=>allowedMenu(path)).map(async ([path, type, toPath, titleOf]) => {
        const json = await api(`${path}?keyword=${encodeURIComponent(keyword)}&pageSize=5`, { mock: false });
        return (json.data || []).slice(0, 3).map(row => ({ type, title: titleOf(row) || '未命名记录', path: toPath(row) }));
      }));
      const items = groups.flat();
      results.replaceChildren(...(items.length ? items.map(item => el('button', {
        class: 'search-result', type: 'button',
        onclick: () => { results.hidden = true; input.value = ''; navigate(item.path); }
      }, [
        el('span', { class: 'result-type', text: item.type }),
        el('span', { text: item.title })
      ])) : [el('div', { class: 'search-empty', text: '没有找到匹配内容' })]));
      results.hidden = false;
    } catch {
      results.replaceChildren(el('div', { class: 'search-empty', text: '搜索失败，请稍后重试。' }));
      results.hidden = false;
    }
  }

  input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 180); });
  input.addEventListener('keydown', event => {
    if (event.key === 'Enter') results.querySelector('.search-result')?.click();
    if (event.key === 'Escape') results.hidden = true;
  });
  document.addEventListener('click', event => { if (!box.contains(event.target)) results.hidden = true; });

  return box;
}

function shell(route, content, aside, user) {
  return el('div', { class: 'app-frame' + (isRail() ? ' is-rail' : '') }, [
    header(user, route.path),
    el('div', { class: 'app-body' }, [
      sidebar(user, route.path),
      el('div', { class: 'main-column' }, [
        el('div', { class: 'main-topbar' }, [
          el('div', { class: 'topbar-title' }, [
            el('h1', { text: route.title }),
            el('p', { text: route.subtitle || '' })
          ]),
          globalSearch()
        ]),
        el('div', { class: 'main-content' }, content)
      ]),
      aside ? el('div', { class: 'aside-column' }, aside) : null
    ])
  ]);
}

function forbidden(message) {
  return el('div', { class: 'card card-body' }, [
    el('h2', { text: '无访问权限' }),
    el('p', { class: 'muted mt-2', text: message || '当前账号无权访问该页面，请联系管理员。' }),
    el('button', { class: 'btn mt-4', onclick: () => navigate('/dashboard') }, '返回工作台')
  ]);
}

let renderGeneration = 0;
async function resolve(ctx) {
  const generation = ++renderGeneration;
  const { route, path } = ctx;
  if (!route) {
    mountApp(el('div', { class: 'card card-body' }, [
      el('h2', { text: '页面不存在' }),
      el('button', { class: 'btn mt-4', onclick: () => navigate('/dashboard') }, '返回工作台')
    ]));
    return;
  }
  if (route.auth && !isAuthenticated()) { navigate('/login', { replace: true }); return; }
  if (!route.auth && isAuthenticated() && path === '/login') { navigate('/dashboard', { replace: true }); return; }
  if ((route.permission && !can(route.permission)) || (route.permissionsAny && !route.permissionsAny.some(can))) { mountApp(forbidden()); return; }
  if (route.roles && !hasRole(...route.roles)) { mountApp(forbidden('该页面仅对指定角色开放。')); return; }

  try {
    const content = await route.view.render(ctx);
    if (generation !== renderGeneration) return;
    if (!route.auth) { mountApp(content); return; }
    const aside = route.view.renderAside ? await route.view.renderAside(ctx) : null;
    if (generation !== renderGeneration) return;
    const user = currentUser();
    if (!user) { navigate('/login', { replace: true }); return; }
    mountApp(shell(route, content, aside, user));
  } catch (error) {
    if (generation !== renderGeneration) return;
    if (route.auth && !currentUser()) { navigate('/login', { replace: true }); return; }
    mountApp(stateBlock({ title: '页面加载失败', message: error?.message || '请稍后重试。' }));
  }
}

window.addEventListener('auth:unauthorized', () => {
  ++renderGeneration;
  clearSession();
  toast('登录状态已失效，请重新登录。', 'error');
  navigate('/login', { replace: true });
});

async function init() {
  try {
    await restoreSession();
  } catch {
    toast('无法恢复会话，请确认后端服务已启动。', 'error');
  }
  await startRouter(resolve);
}

init();
