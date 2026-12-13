import { api, listAll } from '../core/api.js?v=20261212ae';
import { can } from '../core/auth.js?v=20261212ae';
import { navigate } from '../core/router.js?v=20261212ae';
import { el, pageHead, stateBlock, toast, confirmDialog } from '../core/ui.js?v=20261212ae';

function dateKey(date) {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function shortDate(value) {
  return String(value || '').slice(0, 10);
}

const SETTINGS_KEY = 'research-calendar-settings-v1';
const defaultSettings = {
  weekStart: 1,
  groups: { projects: true, approvals: true, announcements: true, expenses: true, todos: true }
};
const palette = {
  blue: { background: '#E7EDF6', color: '#4A5F7C', dot: '#6B7B92' },
  green: { background: '#e7f5f4', color: '#2aa6a0', dot: '#2aa6a0' },
  orange: { background: '#fbf1e1', color: '#b48641', dot: '#b48641' },
  red: { background: '#fbecec', color: '#b91c1c', dot: '#b91c1c' }
};

function loadSettings() {
  try {
    const saved = JSON.parse(localStorage.getItem(SETTINGS_KEY) || '{}');
    return {
      ...defaultSettings,
      ...saved,
      groups: { ...defaultSettings.groups, ...(saved.groups || {}) }
    };
  } catch {
    return { ...defaultSettings, groups: { ...defaultSettings.groups } };
  }
}

function saveSettings(settings) {
  localStorage.setItem(SETTINGS_KEY, JSON.stringify(settings));
}

function eventStyle(item) {
  const toneMap = { primary: 'blue', success: 'green', warning: 'orange', danger: 'red' };
  return palette[item.color || toneMap[item.tone] || 'blue'];
}

async function loadEvents() {
  const [projects, approvals, announcements, expenses, todos] = await Promise.all([
    (can('projects.view') ? listAll('/projects') : Promise.resolve({data:[]})),
    (can('approvals.view') ? listAll('/approvals') : Promise.resolve({data:[]})),
    (can('announcements.view') ? listAll('/announcements') : Promise.resolve({data:[]})),
    (can('funds.view') ? listAll('/funds/expenses') : Promise.resolve({data:[]})),
    (can('todos.manage') ? listAll('/todos') : Promise.resolve({data:[]}))
  ]);

  const projectRows = projects.data || [];
  const events = [];

  projectRows.forEach(project => {
    if (project.endDate) {
      events.push({
        date: shortDate(project.endDate),
        title: `项目结束：${project.name}`,
        path: `/projects/${project.id}`,
        tone: 'primary', group: 'projects'
      });
    }
  });

  const milestoneLists=[];
  for(let i=0;i<projectRows.length;i+=10) milestoneLists.push(...await Promise.all(projectRows.slice(i,i+10).map(project=>api(`/projects/${project.id}/milestones`))));
  milestoneLists.forEach((list, index) => {
    const project = projectRows[index];
    (list.data || []).forEach(item => {
      events.push({
        date: shortDate(item.dueDate),
        title: `${project.name} · ${item.name}`,
        path: `/projects/${project.id}`,
        tone: item.status === 'done' ? 'success' : 'warning', group: 'projects'
      });
    });
  });

  (approvals.data || []).forEach(item => {
    events.push({
      date: shortDate(item.createdAt),
      title: `审批提交：${item.targetTitle}`,
      path: `/approvals/${item.id}`,
      tone: item.decision === 'pending' ? 'warning' : 'primary', group: 'approvals'
    });
  });

  (announcements.data || []).forEach(item => {
    events.push({
      date: shortDate(item.createdAt),
      title: `公告发布：${item.title}`,
      path: `/announcements/${item.id}`,
      tone: 'danger', group: 'announcements'
    });
  });

  (expenses.data || []).forEach(item => {
    events.push({
      date: shortDate(item.createdAt),
      title: `支出申请：${item.description}`,
      path: `/funds/expenses/${item.id}`,
      tone: 'primary', group: 'expenses'
    });
  });

  (todos.data || []).forEach(item => {
    events.push({
      date: shortDate(item.date),
      title: `${item.done ? '✓ ' : ''}${item.title}`,
      tone: item.done ? 'success' : (item.priority === 'high' ? 'danger' : (item.priority === 'low' ? 'primary' : 'warning')),
      color: item.color,
      category: item.category || 'todo',
      group: 'todos',
      kind: 'todo',
      id: item.id
    });
  });

  return events.filter(item => item.date);
}

const priorityLabels = { high: '高', normal: '中', low: '低' };

function openModal(content) {
  const backdrop = el('div', { class: 'modal-backdrop' });
  const modal = el('div', { class: 'modal todo-modal', role: 'dialog', 'aria-modal': 'true' }, content);
  backdrop.append(modal);
  backdrop.addEventListener('click', event => { if (event.target === backdrop) backdrop.remove(); });
  document.body.append(backdrop);
  return { backdrop, modal, close: () => backdrop.remove() };
}

function openSettings(settings, onChanged) {
  const weekStartInput = el('select', {}, [
    el('option', { value: '1', text: '周一' }),
    el('option', { value: '0', text: '周日' })
  ]);
  weekStartInput.value = String(settings.weekStart);

  const groupLabels = [
    ['projects', '项目里程碑与项目结束'],
    ['approvals', '审批提交'],
    ['announcements', '公告发布'],
    ['expenses', '支出申请'],
    ['todos', '待办事项']
  ];
  const checks = {};
  const rows = groupLabels.map(([key, label]) => {
    checks[key] = el('input', { type: 'checkbox' });
    checks[key].checked = !!settings.groups[key];
    return el('label', { class: 'settings-row' }, [checks[key], el('span', { text: label })]);
  });

  const dialog = openModal([
    el('div', { class: 'modal-body' }, [
      el('h2', { text: '日历设置' }),
      el('div', { class: 'todo-form' }, [
        el('div', { class: 'field' }, [el('label', { text: '每周起始日' }), weekStartInput]),
        el('div', { class: 'field' }, [
          el('label', { text: '显示内容' }),
          el('div', { class: 'settings-list' }, rows)
        ])
      ])
    ]),
    el('div', { class: 'modal-foot' }, [
      el('button', { class: 'btn', type: 'button', onclick: () => dialog.close() }, '取消'),
      el('button', {
        class: 'btn btn-primary', type: 'button',
        onclick: () => {
          const next = {
            weekStart: Number(weekStartInput.value),
            groups: Object.fromEntries(Object.entries(checks).map(([key, input]) => [key, input.checked]))
          };
          saveSettings(next);
          dialog.close();
          toast('日历设置已保存', 'success');
          if (onChanged) onChanged(next);
        }
      }, '保存设置')
    ])
  ]);
}

async function openTodoForm(initialDate, onChanged, existing = null) {
  let saving=false;
  const titleInput = el('input', { placeholder: '例如：整理项目月度材料' });
  const dateInput = el('input', { type: 'date', value: initialDate || dateKey(new Date()) });
  const priorityInput = el('select', {}, [
    el('option', { value: 'high', text: '高优先级' }),
    el('option', { value: 'normal', text: '中优先级', selected: true }),
    el('option', { value: 'low', text: '低优先级' })
  ]);
  const categoryInput = el('select', {}, [
    el('option', { value: 'work', text: '工作' }),
    el('option', { value: 'meeting', text: '会议' }),
    el('option', { value: 'reminder', text: '提醒' }),
    el('option', { value: 'other', text: '其他' })
  ]);
  const colorInput = el('select', {}, [
    el('option', { value: 'blue', text: '蓝色' }),
    el('option', { value: 'green', text: '绿色' }),
    el('option', { value: 'orange', text: '橙色' }),
    el('option', { value: 'red', text: '红色' })
  ]);
  const descriptionInput = el('textarea', { placeholder: '备注信息（可选）', rows: '3' });

  if(existing){titleInput.value=existing.title;dateInput.value=shortDate(existing.date);priorityInput.value=existing.priority;categoryInput.value=existing.category;colorInput.value=existing.color;descriptionInput.value=existing.description||'';}
  const dialog = openModal([
    el('div', { class: 'modal-body' }, [
      el('h2', { text: existing?'编辑待办':'新建待办' }),
      el('div', { class: 'todo-form' }, [
        el('div', { class: 'field' }, [el('label', { text: '待办标题' }), titleInput]),
        el('div', { class: 'field-grid' }, [
          el('div', { class: 'field' }, [el('label', { text: '日期' }), dateInput]),
          el('div', { class: 'field' }, [el('label', { text: '优先级' }), priorityInput])
        ]),
        el('div', { class: 'field-grid' }, [
          el('div', { class: 'field' }, [el('label', { text: '分类' }), categoryInput]),
          el('div', { class: 'field' }, [el('label', { text: '颜色' }), colorInput])
        ]),
        el('div', { class: 'field' }, [el('label', { text: '备注' }), descriptionInput])
      ])
    ]),
    el('div', { class: 'modal-foot' }, [
      el('button', { class: 'btn', type: 'button', onclick: () => dialog.close() }, '取消'),
      el('button', {
        class: 'btn btn-primary', type: 'button',
        onclick: async () => {
          const title = titleInput.value.trim();
          const date = dateInput.value;
          if (!title || !date) { toast('请填写待办标题和日期', 'error'); return; }
          if(saving)return;saving=true;
          try { await api(existing?`/todos/${existing.id}`:'/todos', {
            method: existing?'PATCH':'POST',
            body: {
              title, date,
              priority: priorityInput.value,
              category: categoryInput.value,
              color: colorInput.value,
              description: descriptionInput.value.trim(),
              ...(existing?{}:{done:false})
            },
            mock: false
          });
          dialog.close();
          toast(existing?'待办已保存':'待办已创建', 'success');
          if (onChanged) await onChanged();
          } catch(e){toast(e.message||'保存失败','error');} finally{saving=false;}
        }
      }, existing?'保存待办':'创建待办')
    ])
  ]);
  titleInput.focus();
}

async function openTodoDetail(id, onChanged) {
  const json = await api(`/todos/${id}`, { mock: false });
  const todo = json.data;
  if (!todo) { toast('待办不存在或已删除', 'error'); return; }

  const dialog = openModal([
    el('div', { class: 'modal-body' }, [
      el('h2', { text: todo.title }),
      el('p', { class: 'mt-2 text-soft', text: `${todo.date} · ${todo.category || 'todo'} · ${priorityLabels[todo.priority] || '中'}优先级 · ${todo.done ? '已完成' : '未完成'}` }),
      todo.description ? el('p', { class: 'mt-2', text: todo.description }) : null
    ]),
    el('div', { class: 'modal-foot' }, [
      el('button', { class: 'btn', type: 'button', onclick: () => dialog.close() }, '关闭'),
      el('button',{class:'btn',type:'button',onclick:()=>{dialog.close();openTodoForm(todo.date,onChanged,todo);}},'编辑'),
      el('button', {
        class: 'btn btn-danger', type: 'button',
        onclick: async () => {
          const ok = await confirmDialog({ title: '删除待办', message: `确定删除「${todo.title}」吗？`, confirmText: '删除', danger: true });
          if (!ok) return;
          try {await api(`/todos/${id}`, { method: 'DELETE', mock: false });} catch(e){toast(e.message||'删除失败','error');return;}
          dialog.close();
          toast('待办已删除', 'success');
          if (onChanged) await onChanged();
        }
      }, '删除'),
      el('button', {
        class: 'btn btn-primary', type: 'button',
        onclick: async () => {
          try {await api(`/todos/${id}/toggle`, { method: 'PATCH', body: {}, mock: false });} catch(e){toast(e.message||'更新失败','error');return;}
          dialog.close();
          toast(todo.done ? '已恢复为未完成' : '已标记为完成', 'success');
          if (onChanged) await onChanged();
        }
      }, todo.done ? '恢复未完成' : '标记完成')
    ])
  ]);
}

async function handleEvent(item, onChanged) {
  if (item.kind === 'todo') {try{await openTodoDetail(item.id,onChanged);}catch(e){toast(e.message||'加载待办失败','error');}}
  else navigate(item.path);
}

export async function render() {
  const wrap = el('div', {});
  const status = el('div', {}, stateBlock({ loading: true, title: '正在加载日程…' }));
  const titleSlot = el('div', { class: 'calendar-month' });
  const gridSlot = el('div', {});
  const detailSlot = el('div', {});

  let cursor = new Date();
  cursor = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
  let selected = dateKey(new Date());
  let events = [];
  let settings = loadSettings();

  const refresh = async () => { events = await loadEvents(); draw(); };

  wrap.append(pageHead('日历', '项目里程碑、审批与公告日程', [
    el('button', {
      class: 'btn', type: 'button',
      onclick: () => openSettings(settings, next => { settings = next; refresh(); })
    }, '日历设置'),
    el('button', {
      class: 'btn btn-primary', type: 'button',
      onclick: () => openTodoForm(selected || dateKey(new Date()), refresh)
    }, '新建待办'),
    el('button', { class: 'btn', type: 'button', onclick: () => move(-1) }, '上个月'),
    el('button', { class: 'btn', type: 'button', onclick: () => { const now = new Date(); cursor = new Date(now.getFullYear(), now.getMonth(), 1); selected = dateKey(now); draw(); } }, '今天'),
    el('button', { class: 'btn', type: 'button', onclick: () => move(1) }, '下个月')
  ]));
  wrap.append(el('div', { class: 'calendar-shell' }, [
    el('div', { class: 'card calendar-card' }, [titleSlot, gridSlot, status]),
    el('div', { class: 'card calendar-detail' }, [
      el('div', { class: 'card-head' }, el('h3', { text: '当日日程' })),
      detailSlot
    ])
  ]));

  function move(delta) {
    cursor = new Date(cursor.getFullYear(), cursor.getMonth() + delta, 1);
    selected = null;
    draw();
  }

  function draw() {
    const year = cursor.getFullYear();
    const month = cursor.getMonth();
    titleSlot.textContent = `${year} 年 ${month + 1} 月`;

    const first = new Date(year, month, 1);
    const offset = settings.weekStart === 0 ? first.getDay() : (first.getDay() + 6) % 7;
    const start = new Date(year, month, 1 - offset);
    const today = dateKey(new Date());
    const visibleEvents = events.filter(item => settings.groups[item.group] !== false);

    const weekdays = settings.weekStart === 0
      ? ['日', '一', '二', '三', '四', '五', '六']
      : ['一', '二', '三', '四', '五', '六', '日'];
    const cells = weekdays.map(label => el('div', { class: 'calendar-weekday', text: label }));

    for (let index = 0; index < 42; index += 1) {
      const day = new Date(start.getFullYear(), start.getMonth(), start.getDate() + index);
      const key = dateKey(day);
      const dayEvents = visibleEvents.filter(item => item.date === key);
      const classes = ['calendar-day'];
      if (day.getMonth() !== month) classes.push('outside');
      if (key === today) classes.push('today');
      if (key === selected) classes.push('selected');

      const cell = el('div', { class: classes.join(' '), onclick: () => { selected = key; draw(); } }, [
        el('div', { class: 'calendar-daynum', text: String(day.getDate()) }),
        ...dayEvents.slice(0, 2).map(item => el('button', {
          class: 'calendar-event',
          type: 'button',
          title: item.title,
          style: eventStyle(item),
          onclick: event => { event.stopPropagation(); handleEvent(item, refresh); }
        }, item.title)),
        dayEvents.length > 2
          ? el('div', { class: 'calendar-more', text: `+${dayEvents.length - 2} 项` })
          : null
      ]);
      cells.push(cell);
    }

    gridSlot.replaceChildren(el('div', { class: 'calendar-grid' }, cells));
    status.hidden = true;

    const selectedEvents = selected ? visibleEvents.filter(item => item.date === selected) : [];
    detailSlot.replaceChildren(
      el('div', { class: 'calendar-detail-date', text: selected || '请选择日期' }),
      selectedEvents.length
        ? el('div', { class: 'calendar-detail-list' }, selectedEvents.map(item => el('button', {
          class: 'calendar-detail-item',
          type: 'button',
          onclick: () => handleEvent(item, refresh)
        }, [
          el('span', { class: 'calendar-dot', style: { background: eventStyle(item).dot } }),
          el('span', { text: item.title })
        ])))
        : el('div', { class: 'calendar-empty', text: selected ? '当天暂无日程' : '点击左侧日期查看当天安排' })
    );
  }

  try {
    events = await loadEvents();
    draw();
  } catch (error) {
    status.hidden = false;
    status.replaceChildren(stateBlock({ title: '日程加载失败', message: error?.message || '请稍后重试。' }));
  }

  return wrap;
}

export async function renderMini() {
  const wrap = el('div', { class: 'mini-calendar' });
  const title = el('div', { class: 'mini-cal-title' });
  const grid = el('div', {});
  const detail = el('div', { class: 'mini-cal-events' });

  let cursor = new Date();
  cursor = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
  let selected = dateKey(new Date());
  let events = [];
  const settings = loadSettings();

  const refreshMini = async () => { events = await loadEvents(); draw(); };

  const prev = el('button', { class: 'mini-cal-btn', type: 'button', text: '‹', title: '上个月', onclick: () => move(-1) });
  const next = el('button', { class: 'mini-cal-btn', type: 'button', text: '›', title: '下个月', onclick: () => move(1) });
  const today = el('button', {
    class: 'mini-cal-btn mini-cal-today', type: 'button', text: '今', title: '回到今天',
    onclick: () => {
      const now = new Date();
      cursor = new Date(now.getFullYear(), now.getMonth(), 1);
      selected = dateKey(now);
      draw();
    }
  });

  wrap.append(
    el('div', { class: 'mini-cal-head' }, [title, el('div', { class: 'mini-cal-nav' }, [prev, today, next])]),
    grid,
    detail,
    el('button', { class: 'board-link mini-cal-link', type: 'button', onclick: () => navigate('/calendar') }, '查看完整日历 →')
  );

  function move(delta) {
    cursor = new Date(cursor.getFullYear(), cursor.getMonth() + delta, 1);
    selected = null;
    draw();
  }

  function draw() {
    const year = cursor.getFullYear();
    const month = cursor.getMonth();
    title.textContent = `${year} 年 ${month + 1} 月`;

    const first = new Date(year, month, 1);
    const offset = settings.weekStart === 0 ? first.getDay() : (first.getDay() + 6) % 7;
    const start = new Date(year, month, 1 - offset);
    const todayKey = dateKey(new Date());
    const visibleEvents = events.filter(item => settings.groups[item.group] !== false);
    const cells = (settings.weekStart === 0
      ? ['日', '一', '二', '三', '四', '五', '六']
      : ['一', '二', '三', '四', '五', '六', '日']).map(label =>
      el('div', { class: 'mini-cal-weekday', text: label })
    );

    for (let index = 0; index < 42; index += 1) {
      const day = new Date(start.getFullYear(), start.getMonth(), start.getDate() + index);
      const key = dateKey(day);
      const classes = ['mini-cal-day'];
      if (day.getMonth() !== month) classes.push('outside');
      if (key === todayKey) classes.push('today');
      if (key === selected) classes.push('selected');
      if (visibleEvents.some(item => item.date === key)) classes.push('has-event');
      cells.push(el('div', {
        class: classes.join(' '), text: String(day.getDate()),
        onclick: () => { selected = key; draw(); }
      }));
    }
    grid.replaceChildren(el('div', { class: 'mini-cal-grid' }, cells));

    const selectedEvents = selected ? visibleEvents.filter(item => item.date === selected) : [];
    detail.replaceChildren(
      el('div', { class: 'mini-cal-detail-title', text: selected ? `${selected} 日程` : '选择日期查看日程' }),
      selectedEvents.length
        ? el('div', { class: 'mini-cal-detail-list' }, selectedEvents.slice(0, 4).map(item => el('button', {
          class: 'mini-cal-event', type: 'button', onclick: () => handleEvent(item, refreshMini)
        }, [
          el('span', { class: 'calendar-dot', style: { background: eventStyle(item).dot } }),
          el('span', { text: item.title })
        ])))
        : el('div', { class: 'mini-cal-empty', text: selected ? '当天暂无日程' : '点击日期查看安排' })
    );
  }

  try {
    events = await loadEvents();
    draw();
  } catch {
    detail.replaceChildren(el('div', { class: 'mini-cal-empty', text: '日程加载失败' }));
  }

  return wrap;
}
