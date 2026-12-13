import { api } from '../core/api.js?v=20261212ae';
import { navigate } from '../core/router.js?v=20261212ae';
import {
  el, stateBlock, mockNotice, dataTable, pagination, pageHead,
  badge, applyFieldErrors, saveToast, confirmDialog, formatValue, toast
} from '../core/ui.js?v=20261212ae';

export function simpleField(label, control, name, required = false) {
  control.setAttribute('data-field', name);
  return el('div', { class: 'field' }, [
    el('label', { text: label }),
    required ? el('span', { class: 'required', text: ' *' }) : null,
    control
  ]);
}

export function input(type = 'text', value = '') {
  return el('input', { type, value });
}

export function select(options, value = '') {
  return el('select', {}, options.map(([code, label]) => el('option', { value: code, text: label, selected: code === value })));
}

export function createListPage(config) {
  return {
    async render(ctx) {
      const initialFilters = {};
      Object.entries(ctx?.query || {}).forEach(([key, value]) => {
        if (key !== 'page' && value) initialFilters[key] = value;
      });
      const state = { page: 1, pageSize: 10, filters: initialFilters };
      const wrap = el('div', {});
      const actions = [];
      if (config.createPath && (!config.canCreate || config.canCreate())) {
        actions.push(el('button', {
          class: 'btn btn-primary', type: 'button',
          onclick: () => navigate(config.createPath)
        }, config.createLabel || '新建'));
      }
      wrap.append(pageHead(config.title, config.subtitle, actions));

      if (config.mock === true) {
        wrap.append(mockNotice(config.mockDescription || '当前模块使用演示数据，后端业务接口尚未实现。'));
      }

      const filterBar = el('div', { class: 'filter-bar' });
      const tableSlot = el('div', {});
      const listCard = el('div', { class: 'card card-body' }, [filterBar, tableSlot]);
      wrap.append(listCard);

      (config.filters || []).forEach(filter => {
        const control = filter.type === 'select'
          ? select([['', '全部'], ...(filter.options || [])])
          : el('input', { type: filter.inputType || 'text', placeholder: filter.placeholder || '' });
        if (initialFilters[filter.key] !== undefined) control.value = initialFilters[filter.key];
        control.addEventListener('change', () => { state.filters[filter.key] = control.value; state.page = 1; load(); });
        if (filter.type !== 'select') control.addEventListener('input', () => { state.filters[filter.key] = control.value; });
        filterBar.append(el('div', { class: 'field' }, [
          el('label', { text: filter.label }), control
        ]));
      });
      if ((config.filters || []).length) {
        filterBar.append(el('div', { class: 'field control' }, el('button', {
          class: 'btn', type: 'button', onclick: () => load()
        }, '搜索')));
      }

      async function load() {
        tableSlot.replaceChildren(stateBlock({ loading: true, title: '正在加载…' }));
        const params = new URLSearchParams({ page: state.page, pageSize: state.pageSize });
        Object.entries(state.filters).forEach(([key, value]) => { if (value) params.set(key, value); });
        try {
          const json = await api(`${config.path}?${params.toString()}`, { mock: config.mock === true });
          const rows = json.data || [];
          const columns = [...(config.columns || [])];
          if (config.rowActions) {
            columns.push({
              title: '操作',
              render: row => el('div', { class: 'row-actions' }, config.rowActions(row, load))
            });
          }
          const rendered = dataTable(columns, rows, { empty: config.empty || '暂无数据' });
          tableSlot.replaceChildren(
            rendered,
            ...(json.meta ? [pagination(json.meta, page => { state.page = page; load(); })] : [])
          );
        } catch (error) {
          tableSlot.replaceChildren(stateBlock({
            title: '加载失败', message: error?.message || '请稍后重试。',
            action: el('button', { class: 'btn', onclick: load }, '重试')
          }));
        }
      }

      await load();
      return wrap;
    }
  };
}

export function createFormPage(config) {
  return {
    async render(ctx) {
      const wrap = el('div', {});
      const form = el('div', { class: 'card card-body' });
      const errorBox = el('div', { class: 'field-error', role: 'alert', hidden: true });
      const controls = {};

      const editId = ctx?.params?.id;
      const formFields = (config.fields || []).filter(field => editId ? !field.createOnly : !field.editOnly);
      let loadFailed = false;
      formFields.forEach(field => {
        const control = field.type === 'select'
          ? select(field.options || [])
          : field.type === 'textarea'
            ? el('textarea', { placeholder: field.placeholder || '' })
            : el('input', { type: field.inputType || 'text', placeholder: field.placeholder || '' });
        controls[field.name] = control;
        if (field.defaultValue !== undefined) control.value = String(typeof field.defaultValue === 'function' ? field.defaultValue() : field.defaultValue);
        control.setAttribute('data-field', field.name);
        form.append(el('div', { class: field.half ? 'field form-row-item' : 'field' }, [
          el('label', { text: field.label }),
          field.required ? el('span', { class: 'required', text: ' *' }) : null,
          control,
          field.hint ? el('div', { class: 'field-hint', text: field.hint }) : null
        ]));
      });

      if (editId && config.editLoadPath) {
        try {
          const json = await api(config.editLoadPath(editId), { mock: config.mock === true });
          const record = json.data || {};
          Object.entries(controls).forEach(([name, control]) => {
            if (record[name] !== undefined && record[name] !== null) control.value = Array.isArray(record[name]) ? record[name].join(',') : String(record[name]);
          });
        } catch (error) {
          errorBox.textContent = error?.message || '加载待编辑记录失败，禁止保存。';
          errorBox.hidden = false;
          loadFailed = true;
        }
      }

      const submit = el('button', {
        class: 'btn btn-primary', type: 'button', disabled: loadFailed,
        onclick: async () => {
          if (loadFailed || submit.disabled) return;
          errorBox.hidden = true;
          const payload = {};
          const fields = {};
          for (const field of formFields) {
            const value = field.inputType === 'password' ? controls[field.name].value : controls[field.name].value.trim();
            if (field.required && !value) fields[field.name] = `请填写${field.label}`;
            if (field.idList) {
              const ids = value ? value.split(/[,，]/).map(x => x.trim()) : [];
              if (ids.some(x => !/^[1-9]\d*$/.test(x) || !Number.isSafeInteger(Number(x)))) fields[field.name] = '请输入逗号分隔的正整数 ID';
              if (field.name !== 'authorIds' || ids.length) payload[field.name] = ids.map(Number);
            } else payload[field.name] = value;
          }
          applyFieldErrors(form, fields);
          if (Object.keys(fields).length) return;
          submit.disabled = true;
          submit.textContent = '提交中…';
          try {
            const method = editId ? 'PATCH' : 'POST';
            const submitPath = editId && config.editSubmitPath
              ? config.editSubmitPath(editId)
              : config.submitPath;
            const json = await api(submitPath, { method, body: payload, mock: config.mock === true });
            saveToast(json, config.successMessage || '保存成功');
            navigate(config.backPath || config.listPath);
          } catch (error) {
            applyFieldErrors(form, error?.fields || {});
            errorBox.textContent = error?.message || '提交失败。';
            errorBox.hidden = false;
          } finally {
            submit.disabled = false;
            submit.textContent = '保存';
          }
        }
      }, '保存');

      form.append(errorBox, el('div', { class: 'flex gap-2 mt-4' }, [
        submit,
        el('button', { class: 'btn', type: 'button', onclick: () => navigate(config.listPath) }, '取消')
      ]));

      const title = editId
        ? (config.editTitle || `编辑${config.title.replace(/^新建|^登记/, '')}`)
        : config.title;
      const subtitle = editId
        ? (config.editSubtitle || '修改后将保存到数据库。')
        : config.subtitle;
      wrap.append(pageHead(title, subtitle), form);
      return wrap;
    }
  };
}

export function createDetailPage(config) {
  return {
    async render(ctx) {
      const wrap = el('div', {});
      const slot = el('div', {}, stateBlock({ loading: true, title: '正在加载详情…' }));
      wrap.append(pageHead(
        config.title || '详情',
        config.subtitle || '',
        [el('button', { class: 'btn', onclick: () => navigate(config.listPath) }, '返回列表')]
      ), slot);

      try {
        const path = typeof config.path === 'function' ? config.path(ctx.params) : config.path;
        const json = await api(path, { mock: config.mock === true });
        const record = json.data;
        if (!record) {
          slot.replaceChildren(stateBlock({ title: '记录不存在', message: '该记录可能已被删除。' }));
          return wrap;
        }
        const dl = el('dl', { class: 'dl' }, (config.fields || []).flatMap(field => [
          el('dt', { text: field.label }),
          el('dd', {}, field.render ? field.render(record) : formatValue(record[field.key]))
        ]));
        const card = el('div', { class: 'card card-body' }, dl);
        slot.replaceChildren(
          ...(config.mock === true ? [mockNotice('详情数据为演示数据（MOCK）。')] : []),
          card,
          ...(config.extra ? [config.extra(record)] : [])
        );
      } catch (error) {
        slot.replaceChildren(stateBlock({ title: '加载失败', message: error?.message || '请稍后重试。' }));
      }
      return wrap;
    }
  };
}

export function destructiveButton(label, onConfirm) {
  return el('button', {
    class: 'btn btn-danger', type: 'button',
    onclick: async () => {
      const ok = await confirmDialog({ title: '请确认', message: '该操作不可逆，确定继续吗？', confirmText: '确认', danger: true });
      if (ok) { try { await onConfirm(); } catch (error) { toast(error?.message || '操作失败', 'error'); } }
    }
  }, label);
}
