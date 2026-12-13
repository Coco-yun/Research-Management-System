import { api, listAll, requestUrl, getCsrfToken } from '../core/api.js?v=20261212ae';
import { can, currentUser } from '../core/auth.js?v=20261212ae';
import { navigate } from '../core/router.js?v=20261212ae';
import { el, stateBlock, badge, pageHead, dataTable, pagination, toast, confirmDialog } from '../core/ui.js?v=20261212ae';
import { dateTime } from '../core/format.js?v=20261212ae';

const categories={projects:[['project','项目资料'],['finance','项目经费凭证'],['closure','项目结项资料']],achievements:[['achievement','科研成果附件']]};
const categoryLabels={project:'项目资料',finance:'项目经费凭证',closure:'项目结项资料',achievement:'科研成果附件',legacy:'历史附件'};
const validKind=k=>Object.hasOwn(categories,k);
const idOK=id=>/^[1-9][0-9]*$/.test(String(id));
const fileLimit=10*1024*1024;
function parentPath(kind,id){if(!validKind(kind)||!idOK(id))throw Error('关联记录编号无效');return `/${kind}/${id}`;}
export function canEditTarget(kind,row){
 const u=currentUser();if(!validKind(kind)||!u||!idOK(u.id)||!can(`${kind}.view`)||!can(`${kind}.edit`))return false;
 const scope=u.role==='admin'||(u.role==='secretary'&&Number(u.departmentId)>0&&String(u.departmentId)===String(row.departmentId))||(u.role==='researcher'&&String(u.id)===String(row.ownerId));
 return scope&&(kind==='projects'?['draft','returned','approved','active']:['draft','returned']).includes(row.status);
}
export function documentPath(kind,targetId,id){const path=`${parentPath(kind,targetId)}/attachments`;if(id===undefined)return path;if(!idOK(id))throw Error('附件编号无效');return `${path}/${id}`;}
async function responseError(res){
 let body;try{body=await res.json();}catch{}
 if(res.status===401)window.dispatchEvent(new CustomEvent('auth:unauthorized'));
 return Error(body?.error?.message||(res.status===413?'文件超出服务器上传限制。':`请求失败（${res.status}）`));
}
export async function uploadDocument(kind,targetId,category,file){
 if(!validKind(kind)||!categories[kind].some(([c])=>c===category))throw Error('请选择正确的资料分类');
 if(!file||!Number.isFinite(file.size)||file.size<1||file.size>fileLimit)throw Error('请选择不超过 10 MiB 的非空文件');
 if(!/\.(pdf|png|jpe?g|txt|docx|xlsx|pptx)$/i.test(file.name))throw Error('不支持该文件格式');
 const fd=new FormData();fd.append('file',file,file.name);fd.append('category',category);
 const res=await fetch(requestUrl(documentPath(kind,targetId)),{method:'POST',headers:{Accept:'application/json','X-CSRF-Token':getCsrfToken()},credentials:'same-origin',body:fd});
 if(!res.ok)throw await responseError(res);const json=await res.json();if(!idOK(json.data?.id))throw Error('上传结果未确认，请先刷新附件列表，避免重复上传。');return json.data;
}
export async function downloadDocument(kind,row){
 const res=await fetch(requestUrl(documentPath(kind,row.targetId,row.id)),{credentials:'same-origin',headers:{Accept:'application/octet-stream'}});
 if(!res.ok)throw await responseError(res);
 if(!/^application\/octet-stream(?:;|$)/i.test(res.headers.get('Content-Type')||'')||!/^attachment\b/i.test(res.headers.get('Content-Disposition')||''))throw Error('下载响应异常，请刷新后重试');
 const blob=await res.blob();if(blob.size<1||blob.size>fileLimit)throw Error('文件大小异常');
 const url=URL.createObjectURL(blob);const a=el('a',{href:url,download:String(row.fileName||'document').replace(/[\\/:*?"<>|\u0000-\u001f]/g,'_')});
 try{document.body.append(a);a.click();}finally{a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);}
}
function selectControl(options,label){return el('select',{'aria-label':label},options.map(([v,t])=>el('option',{value:v,text:t})));}
function uploadForm(kind,targetId,reload,targetControl=null){
 const category=selectControl(categories[kind],'资料分类');
 const file=el('input',{type:'file',accept:'.pdf,.png,.jpg,.jpeg,.txt,.docx,.xlsx,.pptx','aria-label':'选择科研资料'});
 const msg=el('div',{class:'field-error',role:'alert',hidden:true});let busy=false;
 const button=el('button',{class:'btn btn-primary',type:'button',onclick:async()=>{
  if(busy)return;msg.hidden=true;const target=targetControl?targetControl.value:targetId;
  try{if(!idOK(target))throw Error('请选择关联业务记录');busy=true;button.disabled=true;await uploadDocument(kind,target,category.value,file.files?.[0]);file.value='';toast('资料上传成功','success');await reload();}
  catch(e){msg.textContent=(e.message||'上传失败')+'。若结果未确认，请先刷新列表，避免重复上传。';msg.hidden=false;}
  finally{busy=false;button.disabled=false;}
 }},'上传资料');
 return el('div',{class:'card card-body mt-4'},[
  el('h3',{text:'上传科研资料'}),targetControl?el('div',{class:'field'},[el('label',{text:'关联业务记录'}),targetControl]):null,
  el('div',{class:'field'},[el('label',{text:'资料分类'}),category]),
  el('div',{class:'field'},[el('label',{text:'文件'}),file]),
  el('p',{class:'muted',text:'支持 PDF、图片、TXT；DOCX、XLSX、PPTX 需服务器启用 zip。单文件不超过 10 MiB，PHP 配置可能设有更低限制。经费凭证归属项目，不直接关联某一笔报销。'}),msg,button
 ]);
}
function documentTable(kind,rows,reload,{showTarget=true}={}){
 const columns=[{title:'文件名称',key:'fileName'},{title:'分类',render:r=>categoryLabels[r.category]||'未分类'},
  ...(showTarget?[{title:'关联记录',render:r=>el('button',{class:'btn btn-sm',type:'button',onclick:()=>navigate(parentPath(kind,r.targetId))},r.targetName||'查看')}]:[]),
  {title:'上传人',key:'uploaderName'},{title:'上传时间',render:r=>dateTime(r.uploadedAt)},
  {title:'状态',render:r=>r.available?badge('可下载','success'):badge(r.managed?'文件缺失/不可用':'历史记录待核对','warning')},
  {title:'操作',render:r=>{
   const download=el('button',{class:'btn btn-sm',type:'button',disabled:!r.available,onclick:async()=>{download.disabled=true;try{await downloadDocument(kind,r);}catch(e){toast(e.message||'下载失败','error');}finally{download.disabled=!r.available;}}},'下载');
   let deleting=false;
   const remove=r.canDelete&&can(`${kind}.edit`)?el('button',{class:'btn btn-sm btn-danger',type:'button',onclick:async()=>{
    if(deleting)return;if(!await confirmDialog({title:'删除科研资料',message:`确认删除 ${r.fileName}？删除后无法通过系统恢复。`,confirmText:'删除',danger:true})||deleting)return;
    deleting=true;remove.disabled=true;try{const result=await api(documentPath(kind,r.targetId,r.id),{method:'DELETE'});if(result.data?.deleted!==true)throw Error('删除结果未确认，请刷新核对');toast(result.data.fileRemoved?'资料已删除':'记录已删除，服务器文件需管理员清理',result.data.fileRemoved?'success':'warning');await reload();}catch(e){toast(e.message||'删除失败','error');}finally{deleting=false;remove.disabled=false;}
   }},'删除'):null;
   return el('div',{class:'row-actions'},[download,remove]);
  }}];
 return dataTable(columns,rows,{empty:'暂无科研资料'});
}
function listingPanel(kind,targetId=null){
 const slot=el('div',{},stateBlock({loading:true,title:'正在加载资料…'}));let page=1,generation=0;
 const keyword=el('input',{type:'search',placeholder:'文件名称 / 关联记录','aria-label':'资料关键词'});
 const category=selectControl([['','全部分类'],...categories[kind]],'筛选分类');
 const load=async(next=page)=>{
  const seq=++generation;page=next;slot.replaceChildren(stateBlock({loading:true,title:'正在加载资料…'}));
  const params=new URLSearchParams({page:String(page),pageSize:'20'});if(targetId!==null)params.set('targetId',String(targetId));
  if(keyword.value.trim())params.set('keyword',keyword.value.trim());if(category.value)params.set('category',category.value);
  try{const json=await api(`/documents/${kind}?${params}`);if(seq!==generation)return;if(!Array.isArray(json.data))throw Error('资料列表响应格式无效');
   if(page>1&&!json.data.length&&Number(json.meta?.total||0)<(page-1)*20+1){await load(page-1);return;}
   slot.replaceChildren(documentTable(kind,json.data,()=>load(),{showTarget:targetId===null}),pagination(json.meta,load));}
  catch(e){if(seq===generation)slot.replaceChildren(stateBlock({title:'资料加载失败',message:e.message||'请重试',action:el('button',{class:'btn',onclick:()=>load()},'重新加载')}));}
 };
 const form=el('form',{class:'flex gap-2 wrap mb-3',onsubmit:e=>{e.preventDefault();load(1);}},[keyword,category,el('button',{class:'btn',type:'submit'},'筛选')]);
 const wrap=el('section',{class:'card card-body mt-4'},[el('h3',{text:targetId===null?'资料列表':kind==='projects'?'项目附件':'成果附件'}),form,slot]);load();return {wrap,reload:load};
}
export function documentPanel(kind,row){
 if(!can(`${kind}.view`))return stateBlock({title:'无资料查看权限'});
 const listing=listingPanel(kind,row.id);return el('div',{},[listing.wrap,canEditTarget(kind,row)?uploadForm(kind,row.id,()=>listing.reload(1)):el('p',{class:'muted mt-2',text:'当前业务状态或权限仅允许查看资料。'})]);
}
async function targetChooser(kind,slot,reload){
 slot.replaceChildren(stateBlock({loading:true,title:'正在加载可关联业务…'}));
 try{
  const {data}=await listAll(`/${kind}`);const targets=data.filter(row=>idOK(row.id)&&canEditTarget(kind,row));
  if(!targets.length){slot.replaceChildren(stateBlock({title:'暂无可上传的关联记录',message:'请先新增业务记录，或检查记录状态及权限。'}));return;}
  const select=selectControl([['','请选择关联业务'],...targets.map(row=>[String(row.id),kind==='projects'?`${row.code||''} ${row.name}`:row.title])],'关联业务记录');
  slot.replaceChildren(uploadForm(kind,null,reload,select));
 }catch(e){slot.replaceChildren(stateBlock({title:'无法加载关联记录',message:e.message,action:el('button',{class:'btn',onclick:()=>navigate(`/${kind}`)},'从业务详情上传')}));}
}
export const archiveView={render(){
 const allowed=Object.keys(categories).filter(k=>can(`${k}.view`));const wrap=el('div',{},pageHead('科研资料档案库','按项目或成果统一管理可见科研资料；历史附件仅展示登记信息。'));
 if(!allowed.length){wrap.append(stateBlock({title:'无资料访问权限'}));return wrap;}
 const body=el('div',{}),tabs=el('div',{class:'flex gap-2 wrap mt-4'});wrap.append(tabs,body);
 const show=kind=>{
  for(const b of tabs.children)b.className='btn'+(b.dataset.kind===kind?' btn-primary':'');
  const listing=listingPanel(kind),uploadSlot=el('div',{});let loaded=false;
  const upload=can(`${kind}.edit`)?el('button',{class:'btn btn-primary mt-4',type:'button',onclick:()=>{if(!loaded){loaded=true;targetChooser(kind,uploadSlot,()=>listing.reload(1));}else{uploadSlot.hidden=!uploadSlot.hidden;}}},'上传资料'):null;
  body.replaceChildren(upload,uploadSlot,listing.wrap);
 };
 for(const k of allowed)tabs.append(el('button',{class:'btn',type:'button',dataset:{kind:k},onclick:()=>show(k)},k==='projects'?'项目资料':'成果资料'));
 show(allowed[0]);return wrap;
}};
