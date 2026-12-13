export function el(tag, attrs = {}, children = []) {
  const node = document.createElement(tag);
  for (const [key, value] of Object.entries(attrs || {})) {
    if (value === null || value === undefined || value === false) continue;
    if (key === 'class') node.className = value;
    else if (key === 'text') node.textContent = value;
    else if (key === 'style' && typeof value === 'object') Object.assign(node.style, value);
    else if (key === 'dataset') Object.assign(node.dataset, value);
    else if (key.startsWith('on') && typeof value === 'function') node.addEventListener(key.slice(2).toLowerCase(), value);
    else node.setAttribute(key, value === true ? '' : String(value));
  }
  const list = Array.isArray(children) ? children : [children];
  for (const child of list) {
    if (child === null || child === undefined || child === false) continue;
    node.append(child instanceof Node ? child : document.createTextNode(String(child)));
  }
  return node;
}

export function mountApp(node) {
  document.getElementById('app').replaceChildren(node);
  window.scrollTo(0, 0);
}

export function toast(message, type = 'info') {
  const root = document.getElementById('toast-root');
  const item = el('div', { class: `toast ${type}`, role: 'status' }, message);
  root.append(item);
  setTimeout(() => item.remove(), 4200);
}

export function saveToast(json, message) {
  toast(json?.__mock ? `${message}（演示模式：模拟提交，未写入数据库）` : message, 'success');
}

export function stateBlock({ title = '', message = '', loading = false, action = null }) {
  const children = [];
  if (loading) children.push(el('div', { class: 'spinner' }));
  if (title) children.push(el('h3', { text: title }));
  if (message) children.push(el('p', { text: message }));
  if (action) children.push(action);
  return el('div', { class: 'state-block' }, children);
}

export function mockNotice(description = '当前模块使用演示数据，后端业务接口尚未实现；任何提交都不会写入数据库。') {
  return el('div', { class: 'notice' }, [el('strong', { text: '演示数据（MOCK） · ' }), description]);
}

export function badge(text, tone = '') {
  return el('span', { class: `badge ${tone ? `badge-${tone}` : ''}`.trim(), text: String(text) });
}

export function statusBadge(code, map = {}) {
  const item = map[code] || [code || '未知', ''];
  return badge(item[0], item[1]);
}

export function dataTable(columns, rows, { empty = '暂无数据' } = {}) {
  if (!rows || rows.length === 0) return stateBlock({ title: empty, message: '调整筛选条件或新增记录后再试。' });
  const head = el('tr', {}, columns.map(col => el('th', { text: col.title })));
  const body = rows.map(row => el('tr', {}, columns.map(col => el('td', {}, col.render ? col.render(row) : (row[col.key] ?? '—')))));
  return el('div', { class: 'table-wrap table-frame' }, el('table', { class: 'data-table table-mech' }, [
    el('thead', {}, head), el('tbody', {}, body)
  ]));
}

export function applyFieldErrors(container, fields = {}) {
  container.querySelectorAll('.field > .field-error').forEach(node => node.remove());
  container.querySelectorAll('[aria-invalid="true"]').forEach(node => node.removeAttribute('aria-invalid'));
  for (const [name, message] of Object.entries(fields || {})) {
    const input = container.querySelector(`[data-field="${CSS.escape(name)}"]`);
    if (!input) continue;
    input.setAttribute('aria-invalid', 'true');
    const field = input.closest('.field') || input.parentElement;
    field.append(el('div', { class: 'field-error', role: 'alert', text: String(message) }));
  }
}

export function confirmDialog({ title = '请确认', message = '', confirmText = '确认', danger = false } = {}) {
  return new Promise(resolve => {
    const backdrop = el('div', { class: 'modal-backdrop' });
    const finish = value => { backdrop.remove(); resolve(value); };
    const modal = el('div', { class: 'modal modal-mech', role: 'dialog', 'aria-modal': 'true' }, [
      el('div', { class: 'modal-body' }, [el('h2', { text: title }), el('p', { class: 'mt-2 text-soft', text: message })]),
      el('div', { class: 'modal-foot' }, [
        el('button', { class: 'btn', type: 'button', onclick: () => finish(false) }, '取消'),
        el('button', { class: `btn ${danger ? 'btn-danger' : 'btn-primary'}`, type: 'button', onclick: () => finish(true) }, confirmText)
      ])
    ]);
    backdrop.append(modal);
    backdrop.addEventListener('click', event => { if (event.target === backdrop) finish(false); });
    document.body.append(backdrop);
  });
}

export function pagination(meta, onPage) {
  const page = Number(meta?.page || 1);
  const pageSize = Number(meta?.pageSize || 10);
  const total = Number(meta?.total || 0);
  const pages = Math.max(1, Math.ceil(total / pageSize));
  return el('div', { class: 'pagination pager' }, [
    el('span', { text: `共 ${total} 条 · 第 ${page} / ${pages} 页` }),
    el('button', { class: 'btn btn-sm', disabled: page <= 1, onclick: () => onPage(page - 1) }, '上一页'),
    el('button', { class: 'btn btn-sm', disabled: page >= pages, onclick: () => onPage(page + 1) }, '下一页')
  ]);
}

export function pageHead(title, subtitle, actions = []) {
  return el('div', { class: 'page-head' }, [
    el('div', { class: 'page-head-main' }, [
      el('span', { class: 'page-rail', 'aria-hidden': 'true' }),
      el('div', {}, [
        el('h2', { class: 'page-title', text: title }),
        subtitle ? el('p', { class: 'muted mt-1 page-sub', text: subtitle }) : null
      ])
    ]),
    el('div', { class: 'flex gap-2 wrap' }, actions)
  ]);
}

export function formatValue(value, fallback = '—') {
  return value === null || value === undefined || value === '' ? fallback : String(value);
}
