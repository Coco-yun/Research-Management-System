import { api, listAll } from '../core/api.js?v=20261212ae';
import { currentUser, can } from '../core/auth.js?v=20261212ae';
import { navigate } from '../core/router.js?v=20261212ae';
import { el, stateBlock, badge, pageHead, dataTable, toast, confirmDialog } from '../core/ui.js?v=20261212ae';
import { money, dateOnly } from '../core/format.js?v=20261212ae';
import { createListPage, createFormPage, createDetailPage, destructiveButton } from './factory.js?v=20261212ae';
import { documentPanel, canEditTarget } from './documents.js?v=20261212ae';

const projectStatus = {
  draft: ['草稿', ''], submitted: ['已提交', 'primary'], returned: ['已退回', 'danger'],
  approved: ['已批准', 'success'], active: ['进行中', 'success'], closing: ['结题中', 'warning'],
  closed: ['已结束', ''], archived: ['已归档', '']
};
const achievementStatus = {
  draft: ['草稿', ''], submitted: ['已提交', 'primary'], approved: ['已批准', 'success'], returned: ['已退回', 'danger']
};
const expenseStatus = {
  draft: ['草稿', ''], submitted: ['已提交', 'primary'], approved: ['已批准', 'success'], returned: ['已退回', 'danger']
};
const typeLabels = { paper: '论文', patent: '专利', software: '软件著作权', award: '奖励' };
const roleLabels = { admin: '系统管理员', secretary: '科研秘书', researcher: '科研人员' };

const statusCell = (map, key) => row => badge(map[row[key]]?.[0] || row[key] || '未知', map[row[key]]?.[1] || '');
const detailButton = pathFn => row => el('button', { class: 'btn btn-sm', onclick: () => navigate(pathFn(row)) }, '查看');

function actionButtons({ viewPath, editPath, deletePath, label = '记录' }) {
  return (row, reload) => el('div', { class: 'row-actions' }, [
    el('button', { class: 'btn btn-sm', type: 'button', onclick: () => navigate(viewPath(row)) }, '查看'),
    editPath && (!['项目','成果'].includes(label) || draft(row)) && (label==='项目'?can('projects.edit'):label==='成果'?can('achievements.edit'):true) ? el('button', {
      class: 'btn btn-sm', type: 'button', onclick: () => navigate(editPath(row))
    }, '编辑') : null,
    deletePath && (label==='人员'?currentUser()?.role==='admin':label==='项目'?can('projects.edit')&&draft(row):label==='成果'?can('achievements.edit')&&draft(row):true) ? destructiveButton('删除', async () => {
      await api(deletePath(row), { method: 'DELETE', mock: false });
      toast(`${label}已删除`, 'success');
      if (reload) reload();
    }) : null
  ]);
}

const sameUser = id => String(id) === String(currentUser()?.id);
const draft = row => ['draft','returned'].includes(row.status);
const ownerFields = () => currentUser()?.id || '';
const deptFields = () => currentUser()?.departmentId || '';
function command(label, path, body = {}, back = '/projects', method = 'POST') {
  let busy = false;
  return el('button', { class:'btn btn-sm', type:'button', onclick:async () => {
    if (busy) return;
    if (!await confirmDialog({title:label,message:`确认${label}？`,confirmText:label}) || busy) return;
    busy=true;
    try { await api(path,{method,body}); toast(`${label}成功`,'success'); navigate(back); }
    catch(e) { toast(e.message || '操作失败','error'); }
    finally { busy=false; }
  }},label);
}
function entryCard(title, path, fields, back, {method='POST', idempotent=false}={}) {
  const controls = {};
  let busy=false, requestId=null, lastPayload=null;
  const error=el('div',{class:'field-error',hidden:true,role:'alert'});
  const button=el('button',{class:'btn btn-primary',type:'button',onclick:async()=>{
    if(busy)return;
    const body={}; error.hidden=true;
    try {
      for(const f of fields){const v=controls[f.name].value.trim(); if(f.required!==false&&!v)throw Error(`请填写${f.label}`); body[f.name]=v;}
      if (body.percent !== undefined) { if (!/^\d+$/.test(body.percent) || Number(body.percent)>100) throw Error('进度必须为0至100的整数'); body.percent=Number(body.percent); }
      if(idempotent){const payload=JSON.stringify(body);if(payload!==lastPayload){
        if(requestId)throw Error('此前请求结果未确认，请恢复原填写内容重试，或核对到账记录后重新打开表单。');
        if(!globalThis.crypto?.getRandomValues)throw Error('浏览器无法生成安全请求编号');
        requestId=Array.from(crypto.getRandomValues(new Uint8Array(16)),x=>x.toString(16).padStart(2,'0')).join('');lastPayload=payload;
      } body.requestId=requestId;}
      busy=true;button.disabled=true;await api(path,{method,body});toast(`${title}成功`,'success');
      if(location.hash==='#'+back)location.reload();else navigate(back);
    }catch(e){if(idempotent && [400,401,403,404,419,422].includes(e.status)){requestId=null;lastPayload=null;} error.textContent=e.message||'操作失败';error.hidden=false;}finally{busy=false;button.disabled=false;}
  }},'保存');
  return el('div',{class:'card card-body mt-4'},[el('h3',{text:title}),...fields.map(f=>{
    const c=el(f.type==='textarea'?'textarea':'input',{type:f.type||'text',value:f.value??'',placeholder:f.placeholder||''});controls[f.name]=c;
    return el('div',{class:'field'},[el('label',{text:f.label}),c]);
  }),error,button]);
}
function projectActions(row){
 const p=`/projects/${row.id}`, out=[]; const owner=sameUser(row.ownerId)&&currentUser()?.role==='researcher';
 const allowed=currentUser()?.role==='admin'||(currentUser()?.role==='secretary'&&String(currentUser()?.departmentId)===String(row.departmentId))||owner;
 if(!can('projects.edit'))return el('div',{});
 if(allowed&&draft(row))out.push(command('提交审核',`${p}/submit`));
 if(allowed&&row.status==='approved')out.push(command('启动项目',`${p}/start`));
 if(currentUser()?.role==='admin'&&row.status==='closed')out.push(command('归档项目',`${p}/archive`));
 if(allowed&&['draft','returned','approved','active'].includes(row.status))out.push(entryCard('新增成员',`${p}/members`,[{name:'userId',label:'科研人员 ID',type:'number'},{name:'memberRole',label:'成员角色（参与人 / 核心成员 / 协作成员）',value:'参与人'}],p));
 if(allowed&&['approved','active'].includes(row.status)){
  out.push(entryCard('登记进度',`${p}/progress`,[{name:'percent',label:'进度百分比（0–100）',type:'number'},{name:'content',label:'进度说明',type:'textarea'}],p));
  out.push(entryCard('新增里程碑',`${p}/milestones`,[{name:'name',label:'名称'},{name:'dueDate',label:'截止日期',type:'date'}],p));
 }
 if(owner&&row.status==='active'){
  out.push(entryCard('中期检查申请',`${p}/midterm`,[{name:'report',label:'检查报告',type:'textarea'}],'/projects'));
  out.push(entryCard('结项申请',`${p}/close`,[{name:'report',label:'结项报告',type:'textarea'}],'/projects'));
 }
 return el('div',{class:'mt-4'},out);
}

export function memberPanel(project){
 const path=`/projects/${project.id}/members`,slot=el('div',{class:'card card-body mt-4'},stateBlock({loading:true,title:'正在加载项目成员…'}));
 const roles=['参与人','核心成员','协作成员'];
 const load=async()=>{
  try{const json=await api(path);if(!Array.isArray(json.data))throw Error('成员列表响应无效');
   const columns=[{title:'成员 ID',key:'userId'},{title:'成员姓名',key:'userName'},{title:'成员角色',key:'memberRole'},{title:'操作',render:r=>{
    const uid=r.userId??r.id;const allowed=canEditTarget('projects',project)&&/^[1-9][0-9]*$/.test(String(uid))&&String(uid)!==String(project.ownerId)&&r.memberRole!=='负责人'&&(currentUser()?.role==='admin'||String(r.departmentId)===String(project.departmentId));
    if(!allowed)return '仅查看';
    const select=el('select',{'aria-label':'成员角色'},roles.map(role=>el('option',{value:role,text:role,selected:role===r.memberRole})));
    let busy=false;
    const save=el('button',{class:'btn btn-sm',type:'button',onclick:async()=>{
     if(busy)return;busy=true;save.disabled=true;try{if(!roles.includes(select.value))throw Error('请选择有效成员角色');await api(`${path}/${uid}`,{method:'PATCH',body:{memberRole:select.value}});toast('成员角色已更新','success');await load();}catch(e){toast(e.message||'更新失败','error');}finally{busy=false;save.disabled=false;}
    }},'保存角色');
    const remove=el('button',{class:'btn btn-sm btn-danger',type:'button',onclick:async()=>{
     if(busy||!await confirmDialog({title:'移除项目成员',message:`确认移除 ${r.userName}？只解除该成员与项目的关联，不删除用户账号。`,confirmText:'移除',danger:true})||busy)return;
     busy=true;remove.disabled=true;try{await api(`${path}/${uid}`,{method:'DELETE'});toast('成员已移除','success');await load();}catch(e){toast(e.message||'移除失败','error');}finally{busy=false;remove.disabled=false;}
    }},'移除成员');return el('div',{class:'row-actions'},[select,save,remove]);
   }}];slot.replaceChildren(el('h3',{text:'项目成员'}),dataTable(columns,json.data));
  }catch(e){slot.replaceChildren(el('h3',{text:'项目成员'}),stateBlock({title:'加载失败',message:e.message,action:el('button',{class:'btn',onclick:load},'重新加载')}));}
 };load();return slot;
}

export const projectsView = createListPage({
  title: '科研项目', subtitle: '项目申报、进度跟踪与成员维护',
  path: '/projects', listPath: '/projects',
  canCreate: () => can('projects.edit'), createPath: '/projects/new', createLabel: '新建项目',
  rowActions: actionButtons({
    viewPath: row => `/projects/${row.id}`,
    editPath: row => `/projects/${row.id}/edit`,
    deletePath: row => `/projects/${row.id}`,
    label: '项目'
  }),
  filters: [
    { key: 'keyword', label: '项目名称/编号', placeholder: '输入关键词' },
    { key: 'status', label: '状态', type: 'select', options: Object.entries(projectStatus).map(([code, [label]]) => [code, label]) },
    { key: 'departmentId', label: '院系', type: 'select', options: [['1', '计算机学院'], ['2', '材料科学与工程学院'], ['3', '经济管理学院']] }
  ],
  columns: [
    { title: '项目编号', key: 'code' },
    { title: '项目名称', key: 'name' },
    { title: '负责人', key: 'ownerName' },
    { title: '所属院系', key: 'departmentName' },
    { title: '状态', render: statusCell(projectStatus, 'status') },
    { title: '项目周期', render: row => `${dateOnly(row.startDate)} ~ ${dateOnly(row.endDate)}` }
  ]
});

function relatedSection(title, path) {
  const slot = el('div', { class: 'mt-4' }, stateBlock({ loading: true, title: '加载中…' }));
  api(path, { mock: false }).then(json => {
    const rows = json.data || [];
    slot.replaceChildren(el('div', { class: 'card' }, [
      el('div', { class: 'card-head' }, el('h3', { text: title })),
      el('div', { class: 'card-body' }, dataTable(
        rows.length
          ? [...Object.keys(rows[0]).filter(k => !['id', 'projectId'].includes(k)).map(key => ({ title: key, key })), ...(path.endsWith('/milestones') && can('projects.edit') ? [{title:'操作',render:r=>r.status==='pending'?command('完成里程碑',`${path}/${r.id}`,{status:'done'},'/projects','PATCH'):'—'}] : [])]
          : [{ title: '内容', key: '_empty' }],
        rows.length ? rows : [{ _empty: '暂无关联数据' }]
      ))
    ]));
  }).catch(() => slot.replaceChildren(stateBlock({ title: '加载失败' })));
  return slot;
}

// P2 read-only visual components. Do not infer events or planned dates from missing values.
function proCard(title, body) {
  return el('section',{class:'card mt-4'},[
    el('div',{class:'card-head'},el('h3',{text:title})),el('div',{class:'card-body'},body)
  ]);
}
function asyncPanel(title, load, render) {
  const slot=el('div',{class:'mt-4'},stateBlock({loading:true,title:`正在加载${title}…`}));
  Promise.resolve().then(load).then(data=>slot.replaceChildren(proCard(title,render(data))))
    .catch(e=>slot.replaceChildren(proCard(title,stateBlock({title:'加载失败',message:e?.message||'请刷新重试'}))));
  return slot;
}
export function calendarDay(value) {
  if(typeof value!=='string'||!/^\d{4}-\d{2}-\d{2}$/.test(value))return null;
  const ms=Date.parse(`${value}T00:00:00Z`);
  return Number.isFinite(ms)&&new Date(ms).toISOString().slice(0,10)===value ? ms/86400000 : null;
}
export function scheduleModel(data) {
  const start=calendarDay(data.startDate),end=calendarDay(data.endDate);
  const validPlan=start!==null&&end!==null&&end>=start;
  const milestones=(Array.isArray(data.milestones)?data.milestones:[]).map(m=>({...m,day:calendarDay(m.dueDate)}));
  const days=milestones.map(m=>m.day).filter(d=>d!==null);
  if(validPlan)days.push(start,end);
  const min=days.length?Math.min(...days):null,max=days.length?Math.max(...days):null;
  const raw=data.progressPercent;
  const percent=raw!==null&&raw!==undefined&&raw!==''&&Number.isFinite(Number(raw))&&Number(raw)>=0&&Number(raw)<=100?Number(raw):null;
  return {start,end,validPlan,milestones,min,max,percent};
}
function svgNode(tag,attrs={},text=null){
  const n=document.createElementNS('http://www.w3.org/2000/svg',tag);
  Object.entries(attrs).forEach(([k,v])=>n.setAttribute(k,String(v)));
  if(text!==null)n.textContent=String(text);return n;
}
function scheduleChart(data) {
  const m=scheduleModel(data), children=[];
  children.push(el('p',{class:'muted',text:`计划周期：${data.startDate||'未登记'} 至 ${data.endDate||'未登记'}；最新实际进度：${m.percent===null?'未登记':m.percent+'%'}${data.progressRecordedAt?'（记录时间：'+data.progressRecordedAt+'）':''}`}));
  if(!m.validPlan)children.push(el('p',{class:'muted',text:'项目计划起止日期缺失或无效，不绘制虚构计划区间。'}));
  if(m.min!==null){
    const plotted=m.milestones.filter(x=>x.day!==null), height=86+Math.max(1,plotted.length)*28;
    const svg=svgNode('svg',{viewBox:`0 0 760 ${height}`,role:'img','aria-label':'项目计划周期及里程碑截止日期',width:'760',height});
    const left=200,right=730, span=Math.max(1,m.max-m.min);
    const x=d=>left+(d-m.min)/span*(right-left);
    const date=d=>new Date(d*86400000).toISOString().slice(0,10);
    const ticks=[...new Set(Array.from({length:5},(_,i)=>Math.round(m.min+(m.max-m.min)*i/4)))];
    for(const d of ticks){svg.append(svgNode('line',{x1:x(d),x2:x(d),y1:28,y2:height-12,stroke:'#94a3b8','stroke-opacity':.35}),svgNode('text',{x:x(d),y:19,'text-anchor':'middle','font-size':10,fill:'currentColor'},date(d)));}
    if(m.validPlan){
      const w=Math.max(3,x(m.end)-x(m.start));
      svg.append(svgNode('text',{x:5,y:48,'font-size':12,fill:'currentColor'},'项目计划周期'),svgNode('rect',{x:x(m.start),y:35,width:w,height:16,rx:3,fill:'#8DA5C6'}));
      if(m.percent!==null&&m.percent>0)svg.append(svgNode('rect',{x:x(m.start),y:35,width:w*m.percent/100,height:16,rx:3,fill:'#4A5F7C'}));
    }
    plotted.forEach((r,i)=>{const y=70+i*28,px=x(r.day),label=String(r.name||'里程碑');const t=svgNode('text',{x:5,y:y+4,'font-size':12,fill:'currentColor'},Array.from(label).slice(0,14).join('')+(Array.from(label).length>14?'…':''));t.append(svgNode('title',{},label));const mark=svgNode('polygon',{points:`${px},${y-6} ${px+6},${y} ${px},${y+6} ${px-6},${y}`,fill:r.status==='done'?'#27835a':'#4A5F7C'});mark.append(svgNode('title',{},`${label} · ${r.dueDate}`));svg.append(t,mark);});
    children.push(el('div',{style:{overflowX:'auto'}},svg),el('p',{class:'muted',text:'浅色条：计划区间；深色条：最新登记的完成比例（不代表实际完成日期）；菱形：截止日，绿色为已完成。'}));
  }else children.push(stateBlock({title:'暂无有效计划日期'}));
  children.push(dataTable([{title:'里程碑',key:'name'},{title:'截止日',render:r=>r.day===null?'未登记或无效':r.dueDate},{title:'状态',render:r=>badge(r.status==='done'?'已完成':r.status==='pending'?'待完成':r.status||'未知',r.status==='done'?'success':'')},{title:'日期检查',render:r=>r.day===null?'—':m.validPlan&&(r.day<m.start||r.day>m.end)?'超出项目计划':'—'}],m.milestones));
  return el('div',{},children);
}
function ganttPanel(row){return asyncPanel('科研项目甘特图',async()=> (await api(`/projects/${row.id}/gantt`)).data,scheduleChart);}
export function sortApprovalRows(rows){return [...rows].sort((a,b)=>String(a.createdAt||'').localeCompare(String(b.createdAt||''))||Number(a.id)-Number(b.id));}
export function approvalTimeline(rows){
  const labels={pending:'待审批',approved:'已通过',returned:'已退回',rejected:'已驳回'};
  const sorted=sortApprovalRows(rows);
  return el('div',{},[el('p',{class:'muted',text:'按审批记录创建时间排列。历史表未记录实际处理时间，不将创建时间标作审批完成时间；仅展示当前账号有权查看的记录。'}),
    sorted.length?el('ol',{style:{margin:'12px 0',paddingLeft:'24px'}},sorted.map(r=>el('li',{style:{borderLeft:'2px solid #94a3b8',padding:'0 0 16px 14px'}},[
      el('div',{class:'flex gap-2'},[el('strong',{text:r.stage||'审批节点'}),badge(labels[r.decision]||r.decision||'未知',r.decision==='approved'?'success':r.decision==='pending'?'primary':'warning')]),
      el('p',{class:'muted',text:`记录创建：${r.createdAt||'未登记'} · 审批人：${r.reviewerName||'未登记'}`}),
      el('p',{text:`审批意见：${r.comment||'暂无意见'}`})
    ]))):stateBlock({title:'暂无审批记录'})]);
}
function projectTimeline(row){return asyncPanel('审批历史时间轴',async()=> (await api(`/projects/${row.id}/review-history`)).data,rows=>{
 if(!Array.isArray(rows))throw Error('审批历史响应无效');
 const repair=currentUser()?.role==='admin'&&can('projects.edit')&&row.status==='closing'&&!rows.some(r=>r.decision==='pending'||(r.stage==='结项验收'&&r.decision==='approved'));
 return el('div',{},[approvalTimeline(rows),repair?el('div',{class:'mt-4'},[el('p',{class:'muted',text:'仅用于无待处理审批且无已通过结项记录的历史异常项目。恢复前请核对历史数据。'}),entryCard('恢复历史结项项目',`/projects/${row.id}/reopen-legacy`,[{name:'reason',label:'恢复原因（必填）',type:'textarea'}],`/projects/${row.id}`)]):null]);
});}
export function portfolioPanel(id){
  return asyncPanel('科研数字档案',async()=> (await api(`/researchers/${id}/portfolio`)).data,data=>{
    const pr=data.projects, ar=data.achievements, tiles=[];
    if(Array.isArray(pr))tiles.push(['关联项目',pr.length],['负责项目',pr.filter(r=>r.participation==='owner').length]);
    if(Array.isArray(ar))tiles.push(['关联成果',ar.length],['已批准成果',ar.filter(r=>r.status==='approved').length]);
    return el('div',{},[
      el('p',{class:'muted',text:'档案仅汇总本人或当前角色有权查看的项目及成果；包含负责人、项目成员及成果作者关联。历史缺失作者记录不会被自动补造。'}),
      el('div',{class:'metric-grid'},tiles.map(([label,value])=>el('div',{class:'metric-card mist'},[el('div',{class:'metric-label',text:label}),el('div',{class:'metric-value num',text:value})]))),
      el('h3',{class:'mt-4',text:'科研项目经历'}),Array.isArray(pr)?dataTable([{title:'编号',key:'code'},{title:'项目名称',key:'name'},{title:'参与身份',render:r=>r.participation==='owner'?'负责人':r.memberRole||'项目成员'},{title:'状态',render:r=>statusCell(projectStatus,'status')(r)},{title:'项目周期',render:r=>`${dateOnly(r.startDate)} ~ ${dateOnly(r.endDate)}`},{title:'操作',render:detailButton(r=>`/projects/${r.id}`)}],pr):stateBlock({title:'无项目查看权限'}),
      el('h3',{class:'mt-4',text:'科研成果'}),Array.isArray(ar)?dataTable([{title:'成果名称',key:'title'},{title:'类别',render:r=>typeLabels[r.type]||r.type},{title:'参与身份',render:r=>r.participation==='owner'?'负责人':'作者'},{title:'作者排序',render:r=>r.authorOrder??'未登记'},{title:'状态',render:r=>statusCell(achievementStatus,'status')(r)},{title:'发表/登记日期',key:'publicationDate'},{title:'操作',render:detailButton(r=>`/achievements/${r.id}`)}],ar):stateBlock({title:'无成果查看权限'}),
      ...(Array.isArray(ar)?[el('h3',{class:'mt-4',text:'可见成果分类统计'}),dataTable([{title:'类型',key:'name'},{title:'登记数量',key:'total'},{title:'已批准',key:'approved'}],Object.entries(typeLabels).map(([k,name])=>({name,total:ar.filter(r=>r.type===k).length,approved:ar.filter(r=>r.type===k&&r.status==='approved').length})))]:[])
    ]);
  });
}

export const projectDetailView = createDetailPage({
  title: '项目详情', subtitle: '项目基础信息与关联内容', listPath: '/projects',
  path: params => `/projects/${params.id}`,
  fields: [
    { label: '项目编号', key: 'code' }, { label: '项目名称', key: 'name' },
    { label: '负责人', key: 'ownerName' }, { label: '所属院系', key: 'departmentName' },
    { label: '状态', render: row => badge(projectStatus[row.status]?.[0] || row.status, projectStatus[row.status]?.[1] || '') },
    { label: '开始日期', render: row => dateOnly(row.startDate) },
    { label: '结束日期', render: row => dateOnly(row.endDate) },
    { label: '创建时间', key: 'createdAt' },
    { label: '简介', key: 'description' }
  ],
  extra: row => el('div', {}, [
    ganttPanel(row),
    projectActions(row),
    memberPanel(row),
    relatedSection('进度记录', `/projects/${row.id}/progress`),
    relatedSection('里程碑', `/projects/${row.id}/milestones`),
    documentPanel('projects',row),
    projectTimeline(row)
  ])
});

export const projectFormView = createFormPage({
  title: '新建项目', subtitle: '保存草稿后，在详情页提交审核', listPath: '/projects',
  submitPath: '/projects', successMessage: '项目草稿已保存',
  editLoadPath: id => `/projects/${id}`,
  editSubmitPath: id => `/projects/${id}`,
  fields: [
    { name: 'code', label: '项目编号', required: true, placeholder: '如 KY-2026-001' },
    { name: 'name', label: '项目名称', required: true },
    { name: 'ownerId', label: '负责人 ID', required: true, inputType: 'number', defaultValue: ownerFields, hint: '当前接口尚未开放负责人选择器' },
    { name: 'departmentId', label: '所属院系 ID', required: true, inputType: 'number', defaultValue: deptFields },
    
    { name: 'startDate', label: '开始日期', inputType: 'date' },
    { name: 'endDate', label: '结束日期', inputType: 'date' },
    { name: 'description', label: '简介', type: 'textarea' }
  ]
});

export const researchersView = createListPage({
  title: '科研人员', subtitle: '人员档案与资料维护', path: '/researchers', listPath: '/researchers',
  rowActions: actionButtons({
    viewPath: row => `/researchers/${row.id}`,
    deletePath: row => `/researchers/${row.id}`,
    label: '人员'
  }),
  filters: [
    { key: 'keyword', label: '账号/姓名', placeholder: '输入关键词' },
    { key: 'departmentId', label: '院系', type: 'select', options: [['1', '计算机学院'], ['2', '材料科学与工程学院'], ['3', '经济管理学院']] }
  ],
  columns: [
    { title: '账号', key: 'username' }, { title: '姓名', key: 'realName' },
    { title: '角色', render: row => roleLabels[row.role] || row.role },
    { title: '院系', key: 'departmentName' }, { title: '职称', key: 'title' },
    { title: '研究方向', key: 'researchField' },
    { title: '启用状态', render: row => badge(row.active ? '启用' : '停用', row.active ? 'success' : 'danger') }
  ]
});

export const researcherDetailView = createDetailPage({
  title: '人员档案', subtitle: '基本资料与科研数字档案', listPath: '/researchers',
  path: params => `/researchers/${params.id}`,
  extra: row => portfolioPanel(row.id),
  fields: [
    { label: '账号', key: 'username' }, { label: '姓名', key: 'realName' },
    { label: '角色', render: row => roleLabels[row.role] || row.role },
    { label: '院系', key: 'departmentName' }, { label: '职称', key: 'title' },
    { label: '研究方向', key: 'researchField' },
    { label: '启用状态', render: row => badge(row.active ? '启用' : '停用', row.active ? 'success' : 'danger') }
  ]
});

export const achievementsView = createListPage({
  title: '科研成果', subtitle: '成果登记、作者排序与关联项目',
  path: '/achievements', listPath: '/achievements',   canCreate: () => can('achievements.edit'), createPath: '/achievements/new', createLabel: '登记成果',
  rowActions: actionButtons({
    viewPath: row => `/achievements/${row.id}`,
    editPath: row => `/achievements/${row.id}/edit`,
    deletePath: row => `/achievements/${row.id}`,
    label: '成果'
  }),
  filters: [
    { key: 'keyword', label: '成果名称', placeholder: '输入关键词' },
    { key: 'type', label: '类型', type: 'select', options: Object.entries(typeLabels) },
    { key: 'status', label: '状态', type: 'select', options: Object.entries(achievementStatus).map(([code, [label]]) => [code, label]) }
  ],
  columns: [
    { title: '成果名称', key: 'title' },
    { title: '类型', render: row => typeLabels[row.type] || row.type },
    { title: '负责人', key: 'ownerName' }, { title: '院系', key: 'departmentName' },
    { title: '状态', render: statusCell(achievementStatus, 'status') },
    { title: '发表/登记日期', render: row => dateOnly(row.publicationDate) }
  ]
});

export const achievementDetailView = createDetailPage({
  title: '成果详情', subtitle: '成果信息与作者排序', listPath: '/achievements',
  path: params => `/achievements/${params.id}`,
  fields: [
    { label: '成果名称', key: 'title' }, { label: '类型', render: row => typeLabels[row.type] || row.type },
    { label: '负责人', key: 'ownerName' }, { label: '院系', key: 'departmentName' },
    { label: '状态', render: row => badge(achievementStatus[row.status]?.[0] || row.status, achievementStatus[row.status]?.[1] || '') },
    { label: '发表/登记日期', render: row => dateOnly(row.publicationDate) },
    { label: '简介', key: 'description' }
  ],
  extra: row => el('div', {}, [
    can('achievements.edit') && draft(row) ? command('提交成果审核',`/achievements/${row.id}/submit`,{},'/achievements') : null,
    relatedSection('作者排序', `/achievements/${row.id}/authors`),
    documentPanel('achievements',row)
  ])
});

export const achievementFormView = createFormPage({
  title: '登记成果', subtitle: '保存草稿后，在详情页提交审核', listPath: '/achievements',
  submitPath: '/achievements', successMessage: '成果草稿已保存',
  editLoadPath: id => `/achievements/${id}`,
  editSubmitPath: id => `/achievements/${id}`,
  fields: [
    { name: 'title', label: '成果名称', required: true },
    { name: 'type', label: '类型', type: 'select', required: true, options: Object.entries(typeLabels) },
    { name: 'ownerId', label: '负责人 ID', required: true, inputType: 'number', defaultValue: ownerFields },
    { name: 'departmentId', label: '院系 ID', required: true, inputType: 'number', defaultValue: deptFields },
    { name:'authorIds',label:'作者 ID（逗号分隔，含负责人）',idList:true },
    { name:'projectIds',label:'关联项目 ID（逗号分隔）',idList:true },
    { name: 'publicationDate', label: '发表/登记日期', inputType: 'date' },
    { name: 'description', label: '简介', type: 'textarea' }
  ]
});

export const fundsView = {
  async render(ctx) {
    const wrap = el('div', {});
    const keyword = ctx?.query?.keyword || '';
    wrap.append(pageHead('经费管理', keyword ? `支出申请筛选：${keyword}` : '项目预算、到账记录与支出申请'));

    const slot = el('div', {}, stateBlock({ loading: true, title: '正在加载经费概览…' }));
    wrap.append(slot);

    try {
      const [summary, budgets, expenses, allocations] = await Promise.all([
        api('/funds/summary', { mock: false }),
        listAll('/funds/budgets'),
        listAll(`/funds/expenses?keyword=${encodeURIComponent(keyword)}`),
        listAll('/funds/allocations')
      ]);
      const s = summary.data || {};
      const cards = el('div', { class: 'metric-grid' }, [
        el('div', { class: 'metric-card mist' }, [
          el('div', { class: 'metric-label' }, '预算总额'),
          el('div', { class: 'metric-value num', text: money(s.budgetCents) }),
          el('div', { class: 'metric-note', text: '来自数据库' })
        ]),
        el('div', { class: 'metric-card cream' }, [
          el('div', { class: 'metric-label' }, '已到账'),
          el('div', { class: 'metric-value num', text: money(s.receivedCents) }),
          el('div', { class: 'metric-note', text: '来自数据库' })
        ]),
        el('div', { class: 'metric-card deep' }, [
          el('div', { class: 'metric-label' }, '可用余额'),
          el('div', { class: 'metric-value num', text: money(s.availableCents) }),
          el('div', { class: 'metric-note', text: '按整数分计算后展示' })
        ])
      ]);
      const budgetTable = el('div', { class: 'card mt-4' }, [
        el('div', { class: 'card-head' }, el('h3', { text: '项目预算' })),
        el('div', { class: 'card-body' }, dataTable([
          {title:'预算ID',key:'id'}, { title: '项目', key: 'projectName' }, { title: '科目', key: 'category' },
          { title: '金额', render: row => money(row.amountCents) },
          ...(can('funds.budgets.manage')?[{title:'操作',render:row=>el('button',{class:'btn btn-sm',onclick:()=>slot.append(entryCard('调整预算',`/funds/budgets/${row.id}`,[{name:'amountCents',label:'新金额（分）',type:'number',value:row.amountCents}],'/funds',{method:'PATCH'}))},'调整')}]:[])
        ], budgets.data || []))
      ]);
      const expenseTable = el('div', { class: 'card mt-4' }, [
        el('div', { class: 'card-head' }, el('h3', { text: '支出申请' })),
        el('div', { class: 'card-body' }, dataTable([
          { title: '项目', key: 'projectName' }, { title: '申请人', key: 'applicantName' },
          { title: '金额', render: row => money(row.amountCents) },
          { title: '状态', render: row => badge(expenseStatus[row.status]?.[0] || row.status, expenseStatus[row.status]?.[1] || '') },
          { title: '说明', key: 'description' },
          { title: '操作', render: row => el('button', {
            class: 'btn btn-sm', type: 'button', onclick: () => navigate(`/funds/expenses/${row.id}`)
          }, '查看') }
        ], expenses.data || []))
      ]);
      const forms=[];
      const amount={name:'amountCents',label:'金额（分，例如100元填写10000）',type:'number'};
      const bid={name:'budgetId',label:'预算 ID',type:'number'};
      if(can('funds.budgets.manage')){
        forms.push(entryCard('登记预算','/funds/budgets',[{name:'projectId',label:'项目 ID',type:'number'},{name:'category',label:'预算科目'},amount],'/funds'));
      }
      if(can('funds.allocations.manage'))forms.push(entryCard('登记到账','/funds/allocations',[bid,amount,{name:'receivedDate',label:'到账日期',type:'date'},{name:'note',label:'备注',required:false}],'/funds',{idempotent:true}));
      if(can('funds.expenses.manage'))forms.push(entryCard('新增支出草稿','/funds/expenses',[bid,amount,{name:'description',label:'支出说明',type:'textarea'}],'/funds'));
      const allocationTable=el('div',{class:'card mt-4'},[el('div',{class:'card-head'},el('h3',{text:'到账记录'})),el('div',{class:'card-body'},dataTable([{title:'到账ID',key:'id'},{title:'预算ID',key:'budgetId'},{title:'金额',render:r=>money(r.amountCents)},{title:'日期',key:'receivedDate'},{title:'备注',key:'note'}],allocations.data||[]))]);
      slot.replaceChildren(cards, budgetTable, allocationTable, expenseTable, ...forms);
    } catch (error) {
      slot.replaceChildren(stateBlock({ title: '加载失败', message: error?.message || '请稍后重试。' }));
    }
    return wrap;
  }
};

export const expenseDetailView = createDetailPage({
  title: '支出申请详情', subtitle: '经费支出申请信息', listPath: '/funds', path: params => `/funds/expenses/${params.id}`,
  fields: [
    { label: '项目', key: 'projectName' }, { label: '申请人', key: 'applicantName' },
    { label: '科目', key: 'category' }, { label: '金额', render: row => money(row.amountCents) },
    { label: '状态', render: row => badge(expenseStatus[row.status]?.[0] || row.status, expenseStatus[row.status]?.[1] || '') },
    { label: '说明', key: 'description' }, { label: '创建时间', key: 'createdAt' }
  ],
  extra: row => can('funds.expenses.manage') && draft(row) ? el('div',{},[entryCard('编辑支出',`/funds/expenses/${row.id}`,[{name:'amountCents',label:'金额（分）',type:'number',value:row.amountCents},{name:'description',label:'说明',value:row.description,type:'textarea'}],'/funds',{method:'PATCH'}),command('提交支出审核',`/funds/expenses/${row.id}/submit`,{},'/funds')]) : el('div',{})
});
