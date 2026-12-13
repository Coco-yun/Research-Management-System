import { api } from '../core/api.js?v=20261212ae';
import { can } from '../core/auth.js?v=20261212ae';
import { navigate } from '../core/router.js?v=20261212ae';
import { el } from '../core/ui.js?v=20261212ae';

const statusLabels = {
  draft: '草稿', submitted: '已提交', returned: '已退回', approved: '已批准',
  active: '进行中', closing: '结题中', closed: '已结束', archived: '已归档'
};
const statusOrder = ['draft', 'submitted', 'returned', 'approved', 'active', 'closing', 'closed', 'archived'];
const decisionLabels = { pending: '待审批', approved: '已通过', returned: '已退回', rejected: '已驳回' };
const decisionOrder = ['pending', 'approved', 'returned', 'rejected'];
const decisionColors = ['#4a5f7c', '#6b7b92', '#8da5c6', '#c2ccd8'];

let dataPromise = null;

async function loadData(force = false) {
  if (!dataPromise || force) {
    dataPromise = (async () => {
      const dash = await api('/dashboard');
      let announcements = { data: [] };
      if (can('announcements.view')) {
        try { announcements = await api('/announcements?pageSize=3'); } catch { /* 无权限或接口异常时留空 */ }
      }
      return { dash: dash.data || {}, announcements: announcements.data || [] };
    })();
  }
  return dataPromise;
}

function notice(text) {
  return el('div', { class: 'wb-notice' }, [el('strong', { text: '真实数据 · ' }), text]);
}

function panelHead(title, sub, actionText, actionPath) {
  return el('div', { class: 'wb-panel-head' }, [
    el('div', {}, [
      el('div', { class: 'wb-panel-title', text: title }),
      el('div', { class: 'wb-panel-sub', text: sub })
    ]),
    actionText ? el('button', {
      class: 'wb-pill-btn', type: 'button', onclick: () => navigate(actionPath)
    }, actionText) : null
  ]);
}

export async function render() {
  dataPromise = null;
  const board = el('div', { class: 'wb-canvas' });

  const projectValue = el('strong', { class: 'wb-stat-value', text: '—' });
  const achievementValue = el('strong', { class: 'wb-stat-value', text: '—' });
  const statusSlot = el('div', { class: 'wb-bars' }, el('div', { class: 'wb-empty', text: '加载中…' }));
  const recentSlot = el('div', { class: 'wb-recent-list' }, el('div', { class: 'wb-empty', text: '加载中…' }));

  board.append(el('div', { class: 'wb-stats' }, [
    el('div', { class: 'wb-stat wb-stat--project' }, [
      el('div', { class: 'wb-stat-head' }, [
        el('span', { class: 'label', text: '项目总数' }),
        el('span', { class: 'wb-tag', text: '真实数据' })
      ]),
      projectValue,
      el('div', { class: 'wb-stat-note', text: '口径：按当前角色范围统计 projects 表记录数' })
    ]),
    el('div', { class: 'wb-stat wb-stat--achievement' }, [
      el('div', { class: 'wb-stat-head' }, [
        el('span', { class: 'label', text: '成果总数' }),
        el('span', { class: 'wb-tag', text: '真实数据' })
      ]),
      achievementValue,
      el('div', { class: 'wb-stat-note', text: '口径：按当前角色范围统计 achievements 表记录数' })
    ]),
    el('div', { class: 'wb-action' }, [
      el('div', { class: 'wb-action-head' }, [
        el('span', { text: '常用操作' }),
        el('span', { class: 'tag', text: '快捷入口' })
      ]),
      el('div', { class: 'wb-action-title', text: '开始办理' }),
      el('button', { class: 'wb-action-btn', type: 'button', onclick: () => navigate('/projects') }, '查看项目')
    ])
  ]));

  board.append(el('section', { class: 'wb-panel' }, [
    panelHead('项目状态摘要', '各状态项目数量分布', '查看项目列表', '/projects'),
    notice('项目状态分布来自 dashboard 聚合接口，按当前角色范围统计。'),
    statusSlot
  ]));

  board.append(el('section', { class: 'wb-panel' }, [
    panelHead('近期业务动态', '最近更新的项目与业务记录', '前往审批中心', '/approvals'),
    recentSlot
  ]));

  try {
    const { dash } = await loadData();
    projectValue.textContent = String(dash.counts?.projects ?? 0);
    achievementValue.textContent = String(dash.counts?.achievements ?? 0);
    window.__approvalPending = Number(dash.approvalStatistics?.visiblePending || 0);

    const counts = Object.fromEntries((dash.projectStatuses || []).map(r => [r.status, Number(r.total)]));
    const keys = [...statusOrder.filter(k => k in counts), ...Object.keys(counts).filter(k => !statusOrder.includes(k))];
    const max = Math.max(1, ...keys.map(k => counts[k] || 0));
    statusSlot.replaceChildren(...(keys.length ? keys.map(key => {
      const value = counts[key] || 0;
      return el('div', { class: 'wb-bar-item' }, [
        el('div', { class: 'wb-bar-track', title: `${statusLabels[key] || key}：${value} 个` },
          el('div', { class: 'wb-bar-fill', style: { height: `${Math.round((value / max) * 100)}%` } })),
        el('div', { class: 'wb-bar-label', text: statusLabels[key] || key })
      ]);
    }) : [el('div', { class: 'wb-empty', text: '暂无项目数据' })]));

    const recent = (dash.recentProjects || []).slice(0, 4);
    recentSlot.replaceChildren(...(recent.length ? recent.map(row => el('div', {
      class: 'wb-recent-row', role: 'button', tabindex: '0',
      onclick: () => navigate(`/projects/${row.id}`),
      onkeydown: event => { if (event.key === 'Enter') navigate(`/projects/${row.id}`); }
    }, [
      el('div', { class: 'wb-recent-icon', text: (row.name || '项').slice(0, 1) }),
      el('div', { class: 'wb-recent-main' }, [
        el('div', { class: 'wb-recent-title', text: row.name || '未命名项目' }),
        el('div', { class: 'wb-recent-sub', text: `${row.code || '—'} · ${row.ownerName || '—'} · ${String(row.createdAt || '').slice(0, 10)}` })
      ]),
      el('span', { class: 'wb-tag', text: statusLabels[row.status] || row.status || '—' })
    ])) : [el('div', { class: 'wb-empty', text: '暂无近期动态' })]));
  } catch (error) {
    projectValue.textContent = '—';
    achievementValue.textContent = '—';
    statusSlot.replaceChildren(el('div', { class: 'wb-empty', text: error?.message || '数据加载失败' }));
    recentSlot.replaceChildren(el('div', { class: 'wb-empty', text: error?.message || '数据加载失败' }));
  }

  return board;
}

export async function renderAside() {
  const approvalSlot = el('div', { class: 'wb-donut-layout' }, el('div', { class: 'muted', text: '加载中…' }));
  const announcementSlot = el('div', { class: 'wb-ann-list' }, el('div', { class: 'muted', text: '加载中…' }));

  try {
    const { dash, announcements } = await loadData();
    const counts = Object.fromEntries((dash.approvalDecisions || []).map(r => [r.decision, Number(r.total)]));
    const keys = [...decisionOrder.filter(k => k in counts), ...Object.keys(counts).filter(k => !decisionOrder.includes(k))];
    const total = keys.reduce((n, k) => n + (counts[k] || 0), 0);
    let acc = 0;
    const stops = keys.map((key, index) => {
      const start = total ? (acc / total) * 100 : 0;
      acc += counts[key] || 0;
      const end = total ? (acc / total) * 100 : 0;
      return `${decisionColors[index % decisionColors.length]} ${start}% ${end}%`;
    }).join(', ');
    approvalSlot.replaceChildren(
      el('div', { class: 'wb-donut', style: { background: `conic-gradient(${stops})` } }, [
        el('div', { class: 'wb-donut-center' }, [el('strong', { text: String(total) }), '审批记录'])
      ]),
      el('div', { class: 'wb-legend' }, keys.map((key, index) =>
        el('div', { class: 'wb-legend-row' }, [
          el('span', {}, [
            el('i', { class: 'wb-legend-dot', style: { background: decisionColors[index % decisionColors.length] } }),
            decisionLabels[key] || key
          ]),
          el('strong', { text: String(counts[key] || 0) })
        ])
      ))
    );

    announcementSlot.replaceChildren(...(announcements.length ? announcements.map(row => el('div', {
      class: 'wb-ann-item', role: 'button', tabindex: '0',
      onclick: () => navigate(`/announcements/${row.id}`),
      onkeydown: event => { if (event.key === 'Enter') navigate(`/announcements/${row.id}`); }
    }, [
      el('div', { class: 'wb-ann-icon', text: '公' }),
      el('div', { class: 'wb-ann-main' }, [
        el('div', { class: 'wb-ann-title', text: row.title || '未命名公告' }),
        el('div', { class: 'wb-ann-sub', text: `${row.authorName || '—'} · ${String(row.createdAt || '').slice(0, 10)}` })
      ])
    ])) : [el('div', { class: 'wb-empty', text: can('announcements.view') ? '暂无公告' : '暂无权限查看公告' })]));
  } catch (error) {
    approvalSlot.replaceChildren(el('div', { class: 'wb-empty', text: error?.message || '加载失败' }));
    announcementSlot.replaceChildren(el('div', { class: 'wb-empty', text: error?.message || '加载失败' }));
  }

  return el('div', {}, [
    el('section', { class: 'wb-aside-card' }, [
      el('div', { class: 'wb-aside-head' }, [
        el('h3', { text: '审批待办' }),
        el('p', { text: '待处理事项概览' })
      ]),
      notice('审批统计来自 dashboard 聚合接口。'),
      approvalSlot,
      el('button', { class: 'wb-aside-btn', type: 'button', onclick: () => navigate('/approvals') }, '进入审批中心')
    ]),
    el('section', { class: 'wb-aside-card' }, [
      el('div', { class: 'wb-aside-head' }, [
        el('h3', { text: '通知公告' }),
        el('p', { text: '最新发布信息' })
      ]),
      notice('公告列表来自 announcements 接口。'),
      announcementSlot,
      el('button', { class: 'wb-aside-btn', type: 'button', onclick: () => navigate('/announcements') }, '查看全部公告')
    ])
  ]);
}
