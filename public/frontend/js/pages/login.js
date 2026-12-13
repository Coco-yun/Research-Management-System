import { login } from '../core/auth.js?v=20261212ae';
import { api, fetchCsrf } from '../core/api.js?v=20261212ae';
import { navigate } from '../core/router.js?v=20261212ae';
import { el, applyFieldErrors, toast } from '../core/ui.js?v=20261212ae';

function field(labelText, control) {
  return el('div', { class: 'field' }, [el('label', { text: labelText }), control]);
}

function linkButton(label, onclick) {
  return el('button', { class: 'link-btn', type: 'button', onclick }, label);
}

export async function render() {
  const cardSlot = el('div', { class: 'login-card' });
  let mode = 'login';
  let presetUsername = '';
  let presetCode = '';

  function show(next) {
    mode = next;
    build();
  }

  function makeForm({ title, subtitle, fields, submitLabel, onSubmit, footer }) {
    const errorBox = el('div', { class: 'field-error', role: 'alert', hidden: true });
    const submit = el('button', { class: 'btn btn-primary btn-block', type: 'submit' }, submitLabel);
    const controls = {};
    const form = el('form', { novalidate: true, onsubmit: async event => {
      event.preventDefault();
      errorBox.hidden = true;
      const values = {};
      const errors = {};
      fields.forEach(item => {
        const value = item.type === 'password' ? controls[item.name].value : controls[item.name].value.trim();
        values[item.name] = value;
        if (item.required && !value) errors[item.name] = `请输入${item.label}`;
      });
      if (values.password !== undefined && values.confirm !== undefined && values.password !== values.confirm) {
        errors.confirm = '两次输入的密码不一致';
      }
      applyFieldErrors(form, errors);
      if (Object.keys(errors).length) return;

      submit.disabled = true;
      submit.textContent = '处理中…';
      try {
        await onSubmit(values);
      } catch (error) {
        applyFieldErrors(form, error?.fields || {});
        errorBox.textContent = error?.message || '操作失败，请稍后重试。';
        errorBox.hidden = false;
      } finally {
        submit.disabled = false;
        submit.textContent = submitLabel;
      }
    } }, [
      el('h2', { text: title }),
      el('p', { class: 'sub muted mt-1', text: subtitle }),
      errorBox,
      ...fields.map(item => {
        const control = el('input', {
          type: item.type || 'text',
          name: item.name,
          autocomplete: item.autocomplete || 'off',
          placeholder: item.placeholder || '',
          value: item.value || '',
          'data-field': item.name
        });
        controls[item.name] = control;
        return field(item.label, control);
      }),
      el('div', { class: 'mt-4' }, submit),
      footer
    ]);
    return form;
  }

  function build() {
    if (mode === 'login') {
      cardSlot.replaceChildren(makeForm({
        title: '账号登录',
        subtitle: '请使用科研管理系统账号登录。',
        submitLabel: '登录',
        fields: [
          { name: 'username', label: '账号', placeholder: '请输入账号', autocomplete: 'username', value: presetUsername, required: true },
          { name: 'password', label: '密码', type: 'password', placeholder: '请输入密码', autocomplete: 'current-password', required: true }
        ],
        onSubmit: async values => {
          await login(values.username, values.password);
          toast('登录成功', 'success');
          navigate('/dashboard', { replace: true });
        },
        footer: el('div', {}, [
          el('div', { class: 'login-links' }, [
            linkButton('忘记密码？', () => toast('请联系管理员处理密码重置。', 'error')),
            linkButton('注册新账号', () => toast('请联系管理员开通账号。', 'info'))
          ]),
          el('div', { class: 'demo-hint' }, '请使用管理员分配的账号')
        ])
      }));
      return;
    }

    if (mode === 'register') {
      cardSlot.replaceChildren(makeForm({
        title: '注册账号',
        subtitle: '注册后默认以科研人员角色登录。',
        submitLabel: '注册并登录',
        fields: [
          { name: 'username', label: '账号', placeholder: '3-30 位字母、数字或下划线', autocomplete: 'username', required: true },
          { name: 'realName', label: '姓名', placeholder: '请输入真实姓名', required: true },
          { name: 'password', label: '密码', type: 'password', placeholder: '至少 6 位', autocomplete: 'new-password', required: true },
          { name: 'confirm', label: '确认密码', type: 'password', placeholder: '请再次输入密码', autocomplete: 'new-password', required: true }
        ],
        onSubmit: async values => {
          await fetchCsrf();
          const json = await api('/auth/register', {
            method: 'POST',
            body: { username: values.username, realName: values.realName, password: values.password }
          });
          await login(values.username, values.password);
          toast(`注册成功，欢迎 ${json.data?.user?.realName || values.realName}`, 'success');
          navigate('/dashboard', { replace: true });
        },
        footer: el('div', { class: 'login-links mt-4' }, [
          linkButton('已有账号？返回登录', () => show('login'))
        ])
      }));
      return;
    }

    if (mode === 'forgot') {
      cardSlot.replaceChildren(makeForm({
        title: '找回密码',
        subtitle: '输入账号获取重置码，演示环境会直接显示重置码。',
        submitLabel: '获取重置码',
        fields: [
          { name: 'username', label: '账号', placeholder: '请输入注册账号', autocomplete: 'username', value: presetUsername, required: true }
        ],
        onSubmit: async values => {
          await fetchCsrf();
          const json = await api('/auth/forgot-password', {
            method: 'POST', body: { username: values.username }
          });
          presetUsername = values.username;
          presetCode = json.data?.demoCode || '';
          toast('重置码已生成', 'success');
          show('reset');
        },
        footer: el('div', { class: 'login-links mt-4' }, [
          linkButton('返回登录', () => show('login'))
        ])
      }));
      return;
    }

    cardSlot.replaceChildren(makeForm({
      title: '重置密码',
      subtitle: presetCode ? `演示重置码：${presetCode}（5 分钟内有效）` : '请输入账号、重置码和新密码。',
      submitLabel: '确认重置',
      fields: [
        { name: 'username', label: '账号', placeholder: '请输入账号', autocomplete: 'username', value: presetUsername, required: true },
        { name: 'code', label: '重置码', placeholder: '请输入 6 位重置码', value: presetCode, required: true },
        { name: 'password', label: '新密码', type: 'password', placeholder: '至少 6 位', autocomplete: 'new-password', required: true },
        { name: 'confirm', label: '确认新密码', type: 'password', placeholder: '请再次输入新密码', autocomplete: 'new-password', required: true }
      ],
      onSubmit: async values => {
        await fetchCsrf();
        await api('/auth/reset-password', {
          method: 'POST',
          body: { username: values.username, code: values.code, password: values.password }
        });
        presetCode = '';
        toast('密码已重置，请使用新密码登录', 'success');
        show('login');
      },
      footer: el('div', { class: 'login-links mt-4' }, [
        linkButton('重新获取重置码', () => show('forgot')),
        linkButton('返回登录', () => show('login'))
      ])
    }));
  }

  build();

  return el('div', { class: 'login-page' }, el('div', { class: 'login-shell' }, [
    el('aside', { class: 'login-aside' }, [
      el('div', {}, [
        el('div', { class: 'sidebar-brand mb-4' }, [el('span', { class: 'brand-mark', text: '科' }), '科研管理系统']),
        el('h1', {}, [el('span', { text: '科研业务' }), el('br'), el('span', { text: '一体化管理' })]),
        el('p', { class: 'mt-3', text: '统一管理科研项目、人员、成果、经费与审批协作。' })
      ]),
      el('ul', {}, [
        el('li', { text: '项目全过程管理与进度跟踪' }),
        el('li', { text: '成果登记与作者排序' }),
        el('li', { text: '经费预算、到账与支出申请' }),
        el('li', { text: '审批中心与消息通知' })
      ])
    ]),
    el('main', { class: 'login-main' }, cardSlot)
  ]));
}
