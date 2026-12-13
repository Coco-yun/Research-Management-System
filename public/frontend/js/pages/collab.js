import { api, listAll } from '../core/api.js?v=20261212ae';
import { navigate } from '../core/router.js?v=20261212ae';
import { currentUser, can, clearSession } from '../core/auth.js?v=20261212ae';
import { el, stateBlock, badge, pageHead, saveToast, confirmDialog, toast } from '../core/ui.js?v=20261212ae';
import { dateTime } from '../core/format.js?v=20261212ae';
import { createListPage, createDetailPage, createFormPage, destructiveButton } from './factory.js?v=20261212ae';
import { approvalTimeline, portfolioPanel } from './business.js?v=20261212ae';

const decisionMap = {
  pending: ['待审批', 'primary'], approved: ['已通过', 'success'],
  returned: ['已退回', 'warning'], rejected: ['已驳回', 'danger']
};
const roleLabels = { admin: '系统管理员', secretary: '科研秘书', researcher: '科研人员' };

export const approvalsView = createListPage({
  title: '审批中心', subtitle: '我的待办与我发起的申请',
  path: '/approvals', listPath: '/approvals',
  filters: [
    { key: 'keyword', label: '事项/申请人', placeholder: '输入关键词' },
    { key: 'decision', label: '审批状态', type: 'select', options: Object.entries(decisionMap).map(([code, [label]]) => [code, label]) }
  ],
  columns: [
    { title: '审批事项', key: 'targetTitle' },
    { title: '类型', render: row => ({ project: '项目', achievement: '成果', expense: '经费支出' }[row.targetType] || row.targetType) },
    { title: '申请人', key: 'subjectName' }, { title: '审批阶段', key: 'stage' },
    { title: '状态', render: row => badge(decisionMap[row.decision]?.[0] || row.decision, decisionMap[row.decision]?.[1] || '') },
    { title: '提交时间', render: row => dateTime(row.createdAt) },
    { title: '操作', render: row => el('button', { class: 'btn btn-sm', onclick: () => navigate(`/approvals/${row.id}`) }, '查看') }
  ]
});

export const approvalDetailView = {
  async render(ctx) {
    const wrap = el('div', {});
    const slot = el('div', {}, stateBlock({ loading: true, title: '正在加载审批详情…' }));
    wrap.append(pageHead('审批详情', '审批记录与意见', [el('button', { class: 'btn', onclick: () => navigate('/approvals') }, '返回列表')]), slot);

    try {
      const json = await api(`/approvals/${ctx.params.id}`, { mock: false });
      const record = json.data;
      if (!record) { slot.replaceChildren(stateBlock({ title: '记录不存在' })); return wrap; }

      const actionable = can('approvals.decide') && record.decision === 'pending' && String(record.reviewerId) === String(currentUser()?.id);
      let busy = false;
      const comment = el('textarea', { placeholder: '请填写审批意见' });
      const decide = async decision => {
        if (!actionable || busy) return;
        if (decision === 'returned' && !comment.value.trim()) { toast('退回必须填写意见', 'error'); return; }
        const ok = await confirmDialog({
          title: decision === 'approved' ? '确认通过' : '确认退回',
          message: decision === 'approved' ? '通过该审批事项？' : '退回该审批事项？请确认已填写意见。',
          confirmText: decision === 'approved' ? '通过' : '退回',
          danger: decision === 'returned'
        });
        if (!ok || busy) return;
        busy = true;
        try {
          const result = await api(`/approvals/${record.id}/decision`, {
            method: 'POST', body: { decision, comment: comment.value }, mock: false
          });
          saveToast(result, decision === 'approved' ? '已通过' : '已退回');
          navigate('/approvals');
        } catch (error) {
          slot.prepend(el('div', { class: 'field-error', text: error?.message || '操作失败' }));
        } finally { busy = false; }
      };

      const historySlot=el('div',{class:'card card-body mt-4'},stateBlock({loading:true,title:'正在加载审批历史时间轴…'}));
      listAll('/approvals').then(({data})=>{
        const rows=data.filter(r=>r.targetType===record.targetType&&String(r.targetId)===String(record.targetId));
        if(!rows.some(r=>String(r.id)===String(record.id)))throw Error('审批记录发生变化，请刷新页面。');
        historySlot.replaceChildren(el('h3',{text:'审批历史时间轴'}),approvalTimeline(rows));
      }).catch(e=>historySlot.replaceChildren(stateBlock({title:'审批历史加载失败',message:e.message})));
      slot.replaceChildren(
        el('div', { class: 'card card-body' }, [
          el('dl', { class: 'dl' }, [
            el('dt', { text: '审批事项' }), el('dd', { text: record.targetTitle }),
            el('dt', { text: '申请人' }), el('dd', { text: record.subjectName }),
            el('dt', { text: '审批阶段' }), el('dd', { text: record.stage }),
            el('dt', { text: '当前状态' }), el('dd', {}, badge(decisionMap[record.decision]?.[0] || record.decision, decisionMap[record.decision]?.[1] || '')),
            el('dt', { text: '已有意见' }), el('dd', { text: record.comment || '—' }),
            el('dt', { text: '提交时间' }), el('dd', { text: dateTime(record.createdAt) })
          ]),
          actionable ? el('div', { class: 'field mt-4' }, [el('label', { text: '审批意见' }), comment]) : null,
          actionable ? el('div', { class: 'flex gap-2' }, [
            el('button', { class: 'btn btn-primary', onclick: () => decide('approved') }, '通过'),
            el('button', { class: 'btn', onclick: () => decide('returned') }, '退回')
          ]) : null
        ]),historySlot
      );
    } catch (error) {
      slot.replaceChildren(stateBlock({ title: '加载失败', message: error?.message || '请稍后重试。' }));
    }
    return wrap;
  }
};

export const announcementsView = createListPage({
  title: '通知公告', subtitle: '公告列表与详情',
  path: '/announcements', listPath: '/announcements', canCreate: () => can('announcements.edit'), createPath: '/announcements/new', createLabel: '发布公告',
  rowActions: (row, reload) => el('div', { class: 'row-actions' }, [
    el('button', {
      class: 'btn btn-sm', type: 'button', onclick: () => navigate(`/announcements/${row.id}`)
    }, '查看'),
    el('button', {
      class: 'btn btn-sm', type: 'button', onclick: () => navigate(`/announcements/${row.id}/edit`)
    }, '编辑'),
    destructiveButton('删除', async () => {
      await api(`/announcements/${row.id}`, { method: 'DELETE', mock: false });
      toast('公告已删除', 'success');
      if (reload) reload();
    })
  ]),
  filters: [{ key: 'keyword', label: '标题', placeholder: '输入关键词' }],
  columns: [
    { title: '标题', key: 'title' }, { title: '发布人', key: 'authorName' },
    { title: '发布时间', render: row => dateTime(row.createdAt) }
  ]
});

export const announcementDetailView = createDetailPage({
  title: '公告详情', subtitle: '公告正文', listPath: '/announcements',
  path: params => `/announcements/${params.id}`,
  fields: [
    { label: '标题', key: 'title' }, { label: '发布人', key: 'authorName' },
    { label: '发布时间', render: row => dateTime(row.createdAt) }, { label: '正文', key: 'body' }
  ]
});

export const announcementFormView = createFormPage({
  title: '发布公告', subtitle: '公告内容将保存到数据库', listPath: '/announcements',
  submitPath: '/announcements', successMessage: '公告已提交',
  editLoadPath: id => `/announcements/${id}`,
  editSubmitPath: id => `/announcements/${id}`,
  fields: [
    { name: 'title', label: '标题', required: true },
    { name: 'body', label: '正文', type: 'textarea', required: true }
  ]
});

export const messagesView = {
  async render() {
    const wrap = el('div', {});
    const markAll = el('button', {
      class: 'btn', type: 'button',
      onclick: async () => {
        if(markAll.disabled)return;markAll.disabled=true;
        try { const json = await listAll('/notifications');
          for(const row of json.data.filter(r=>!r.readAt)) await api(`/notifications/${row.id}`,{method:'PATCH',body:{}});
          toast('已将全部消息标记为已读', 'success'); location.reload();
        } catch(e){toast(e.message || '部分消息操作失败，请刷新核对','error');} finally{markAll.disabled=false;}
      }
    }, '全部标为已读');
    wrap.append(pageHead('我的消息', '个人消息与未读状态', [markAll]));
    const slot = el('div', {}, stateBlock({ loading: true, title: '正在加载…' }));
    wrap.append(slot);
    try {
      const json = await listAll('/notifications');
      const rows = json.data || [];
      const list = rows.map(row => {
        let right;
        const isRead = row.readAt;
        right = isRead
          ? badge('已读', '')
          : el('button', {
            class: 'btn btn-sm', type: 'button',
            onclick: async () => {
              if(right.disabled)return;right.disabled=true;
              try{await api(`/notifications/${row.id}`, { method: 'PATCH', body: {} });right.replaceWith(badge('已读',''));toast('已标记为已读','success');}
              catch(e){toast(e.message||'操作失败','error');}finally{right.disabled=false;}
            }
          }, '标记已读');
        return el('div', { class: 'list-row' }, [
          el('div', { class: 'mini-avatar', text: '消' }),
          el('div', { class: 'row-main' }, [
            el('div', { class: 'row-title', text: row.body }),
            el('div', { class: 'row-sub', text: dateTime(row.createdAt) })
          ]),
          right
        ]);
      });
      slot.replaceChildren(el('div', { class: 'card' }, el('div', { class: 'card-body' },
        rows.length ? list : stateBlock({ title: '暂无消息' })
      )));
    } catch (error) {
      slot.replaceChildren(stateBlock({ title: '加载失败', message: error?.message || '' }));
    }
    return wrap;
  }
};

export function validateResetPassword(password,confirm){
 if(typeof password!=='string'||new TextEncoder().encode(password).length<12||new TextEncoder().encode(password).length>72||!(/\S/.test(password))||password.includes('\0'))throw Error('密码需为12至72字节且不能为空白。');
 if(password!==confirm)throw Error('两次输入的密码不一致。');
 return password;
}
export const adminPasswordResetView={async render(ctx){
 const wrap=el('div',{},pageHead('安全重置密码','仅管理员可用；重置成功后旧密码及现有登录会话将失效。',[el('button',{class:'btn',type:'button',onclick:()=>navigate('/admin/users')},'返回用户列表')]));
 if(currentUser()?.role!=='admin'||!can('admin.manage')){wrap.append(stateBlock({title:'无访问权限'}));return wrap;}
 const id=ctx.params.id;if(!/^[1-9][0-9]*$/.test(String(id))){wrap.append(stateBlock({title:'账号编号无效'}));return wrap;}
 try{
  const {data:target}=await api(`/admin/users/${id}`);if(!target||String(target.id)!==String(id))throw Error('账号不存在');
  const password=el('input',{type:'password',autocomplete:'new-password','aria-label':'新密码',required:true});const repeat=el('input',{type:'password',autocomplete:'new-password','aria-label':'确认新密码',required:true});
  const error=el('div',{class:'field-error',role:'alert',hidden:true});let busy=false;
  const submit=el('button',{class:'btn btn-primary',type:'submit'},'确认重置');
  const form=el('form',{class:'card card-body mt-4',onsubmit:async e=>{
   e.preventDefault();if(busy)return;error.hidden=true;busy=true;submit.disabled=true;
   try{
    const value=validateResetPassword(password.value,repeat.value);const self=String(id)===String(currentUser()?.id);
    if(!await confirmDialog({title:'确认重置密码',message:`确认重置账号 ${target.username} 的密码？${self?'当前管理员将退出并需要重新登录。':'该账号此前的登录会话将失效。'}`,confirmText:'重置',danger:true}))return;
    const result=await api(`/admin/users/${id}/reset-password`,{method:'POST',body:{password:value}});if(result.data?.reset!==true)throw Error('重置结果未确认，请先核对账号登录状态。');
    password.value=repeat.value='';if(self){clearSession();navigate('/login',{replace:true});}else navigate('/admin/users');toast('密码已重置','success');
   }catch(err){password.value=repeat.value='';error.textContent=err.message||'密码重置失败';error.hidden=false;}
   finally{busy=false;submit.disabled=false;}
  }},[el('h3',{text:`账号：${target.username}（${target.realName||'未填写姓名'}）`}),el('p',{class:'muted',text:'为该用户设置独立密码，不使用统一默认密码。请通过安全方式通知本人。'}),el('div',{class:'field'},[el('label',{text:'新密码'}),password]),el('div',{class:'field'},[el('label',{text:'再次输入新密码'}),repeat]),error,submit]);wrap.append(form);
 }catch(e){wrap.append(stateBlock({title:'账号加载失败',message:e.message}));}return wrap;
}};

export const adminUsersView = createListPage({
  title: '用户与角色', subtitle: '账号、启用状态与角色分配',
  path: '/admin/users', listPath: '/admin/users', createPath: '/admin/users/new', createLabel: '新增用户',
  rowActions: (row, reload) => el('div', { class: 'row-actions' }, [
    el('button', {
      class: 'btn btn-sm', type: 'button',
      onclick: () => navigate(`/admin/users/${row.id}/edit`)
    }, '编辑'),
    currentUser()?.role==='admin'&&can('admin.manage')?el('button',{class:'btn btn-sm',type:'button',onclick:()=>navigate(`/admin/users/${row.id}/reset-password`)},'重置密码'):null,
    String(row.id)!==String(currentUser()?.id) ? destructiveButton('删除', async () => {
      await api(`/admin/users/${row.id}`, { method: 'DELETE', mock: false });
      toast('用户已删除', 'success');
      if (reload) reload();
    }) : null
  ]),
  filters: [
    { key: 'keyword', label: '账号/姓名', placeholder: '输入关键词' },
    { key: 'role', label: '角色', type: 'select', options: Object.entries(roleLabels) }
  ],
  columns: [
    { title: '账号', key: 'username' }, { title: '姓名', key: 'realName' },
    { title: '角色', render: row => roleLabels[row.role] || row.role },
    { title: '院系', key: 'departmentName' },
    { title: '状态', render: row => badge(row.active ? '启用' : '停用', row.active ? 'success' : 'danger') }
  ]
});

export const adminUserFormView = createFormPage({
  title: '新增用户', subtitle: '新增账号须设置至少12位初始密码', listPath: '/admin/users',
  submitPath: '/admin/users', successMessage: '用户已提交',
  editLoadPath: id => `/admin/users/${id}`,
  editSubmitPath: id => `/admin/users/${id}`,
  fields: [
    { name: 'username', label: '账号', required: true },
    { name: 'password', label: '初始密码（仅新增）', inputType: 'password', createOnly: true, required: true },
    { name: 'realName', label: '姓名', required: true },
    { name: 'role', label: '角色', type: 'select', required: true, options: Object.entries(roleLabels) },
    { name: 'departmentId', label: '院系 ID', inputType: 'number', required:true },
    {name:'active',label:'启用状态',type:'select',options:[['1','启用'],['0','停用']],editOnly:true}
  ]
});

export const adminDepartmentsView = createListPage({
  title: '院系管理', subtitle: '院系基础数据',
  path: '/admin/departments', listPath: '/admin/departments',
  rowActions: row => el('div', { class: 'row-actions' }, [
    el('button', {
      class: 'btn btn-sm', type: 'button',
      onclick: () => toast(`${row.name}（${row.code}）`, 'info')
    }, '查看')
  ]),
  columns: [{ title: '院系代码', key: 'code' }, { title: '院系名称', key: 'name' }]
});

export const adminLogsView = createListPage({
  title: '操作日志', subtitle: '系统操作审计记录',
  path: '/admin/operation-logs', listPath: '/admin/logs',
  filters: [{ key: 'keyword', label: '关键词', placeholder: '账号 / 操作 / 对象' }],
  columns: [
    { title: '账号', key: 'username' }, { title: '操作', key: 'action' },
    { title: '操作对象', key: 'target' }, { title: '时间', render: row => dateTime(row.createdAt) }
  ]
});

export const profileView = {
  async render() {
    const wrap = el('div', {});
    const slot = el('div', {});
    let state;
    try {
      state=(await api('/profile')).data;
      if(!state||String(state.id)!==String(currentUser()?.id))throw Error('个人资料与当前会话不一致，请重新登录。');
    }catch(error){wrap.append(pageHead('个人资料','当前账号信息'),stateBlock({title:'个人资料加载失败',message:error?.message}));return wrap;}
    const editButton = el('button', {
      class: 'btn btn-primary', type: 'button', onclick: showEdit
    }, '编辑资料');
    wrap.append(pageHead('个人资料', '当前账号信息', [editButton]), slot);

    function renderView() {
      slot.replaceChildren(el('div', { class: 'card card-body' }, el('dl', { class: 'dl' }, [
        el('dt', { text: '账号' }), el('dd', { text: state.username }),
        el('dt', { text: '姓名' }), el('dd', { text: state.realName }),
        el('dt', { text: '角色' }), el('dd', { text: roleLabels[state.role] || state.role }),
        el('dt', { text: '院系' }), el('dd', { text: state.departmentName }),
        el('dt', { text: '职称' }), el('dd', { text: state.title }),
        el('dt', { text: '研究方向' }), el('dd', { text: state.researchField })
      ])));
    }

    function showEdit() {
      const fields = [
        ['realName', '姓名'], ['title', '职称'], ['researchField', '研究方向']
      ];
      const controls = {};
      const form = el('div', { class: 'card card-body' }, fields.map(([key, label]) => {
        controls[key] = el('input', { value: state[key] || '' });
        return el('div', { class: 'field' }, [
          el('label', { text: label }), controls[key]
        ]);
      }));
      form.append(el('div', { class: 'flex gap-2' }, [
        el('button', {
          class: 'btn btn-primary', type: 'button',
          onclick: async () => {
            const payload = Object.fromEntries(fields.map(([key]) => [key, controls[key].value.trim()]));
            try {
              const result=await api('/profile', {method:'PATCH',body:payload});
              Object.assign(state,result.data||payload);
              toast('个人资料已保存','success');renderView();
            }catch(error){toast(error?.message||'保存失败','error');}
          }
        }, '保存'),
        el('button', { class: 'btn', type: 'button', onclick: renderView }, '取消')
      ]));
      slot.replaceChildren(form);
    }

    renderView();
    if(currentUser()?.role==='researcher'&&can('researchers.view'))wrap.append(portfolioPanel(currentUser().id));
    return wrap;
  }
};
