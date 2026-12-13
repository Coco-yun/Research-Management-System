import { listAll } from '../core/api.js?v=20261212ae';
import { navigate } from '../core/router.js?v=20261212ae';
import { el, pageHead, stateBlock } from '../core/ui.js?v=20261212ae';
import { money } from '../core/format.js?v=20261212ae';

const SVG_NS = 'http://www.w3.org/2000/svg';
const statusLabels = {
  draft: '草稿', submitted: '已提交', returned: '已退回', approved: '已批准',
  active: '进行中', closing: '结题中', closed: '已结束', archived: '已归档'
};
const statusIcons = {
  draft: '▤', submitted: '↗', returned: '↩', approved: '✓',
  active: '▶', closing: '◷', closed: '■', archived: '▣'
};
const chartColors = ['#4A5F7C', '#6B7B92', '#8DA5C6', '#33445A', '#ADB6C5', '#C7D0DE'];

function svg(tag, attrs = {}, children = []) {
  const node = document.createElementNS(SVG_NS, tag);
  Object.entries(attrs).forEach(([key, value]) => node.setAttribute(key, String(value)));
  (Array.isArray(children) ? children : [children]).forEach(child => node.append(child));
  return node;
}

function countBy(rows, keyFn) {
  return rows.reduce((map, row) => {
    const key = keyFn(row) || '未分类';
    map[key] = (map[key] || 0) + 1;
    return map;
  }, Object.create(null));
}

function toPairs(map) {
  return Object.entries(map).map(([label, value]) => ({ label, value })).sort((a, b) => b.value - a.value);
}

function panel(title, subtitle, body, action = null, extraClass = '') {
  return el('section', { class: `analytics-panel ${extraClass}`.trim() }, [
    el('div', { class: 'analytics-panel-head' }, [
      el('div', {}, [el('h3', { text: title }), el('p', { class: 'muted', text: subtitle })]),
      action
    ]),
    body
  ]);
}

function viewButton(path) {
  return el('button', {
    class: 'btn btn-sm analytics-view-btn', type: 'button', onclick: () => navigate(path)
  }, '查看');
}

function miniTile({ label, value, icon = '▦', path, tone = 'blue', hint = '' }) {
  return el('button', {
    class: `analytics-mini-tile tone-${tone}${path ? ' is-clickable' : ''}`,
    type: 'button',
    title: path ? `查看${label}` : label,
    onclick: path ? () => navigate(path) : null
  }, [
    el('span', { class: 'mini-icon', text: icon }),
    el('span', { class: 'mini-value', text: String(value) }),
    el('span', { class: 'mini-label', text: label }),
    hint ? el('span', { class: 'mini-hint', text: hint }) : null
  ]);
}

function summaryStat(label, value, hint, path, tone = 'blue') {
  return el('button', {
    class: `analytics-summary-stat tone-${tone} is-clickable`,
    type: 'button', title: `查看${label}`, onclick: () => navigate(path)
  }, [
    el('span', { class: 'summary-stat-label', text: label }),
    el('strong', { class: 'summary-stat-value', text: String(value) }),
    el('span', { class: 'summary-stat-hint', text: hint })
  ]);
}

function barList(rows, color = '#4A5F7C', pathFn = null) {
  const max = Math.max(...rows.map(row => row.value), 1);
  return el('div', { class: 'analytics-bars' }, rows.map(row => el('div', {
    class: `analytics-bar-row${pathFn ? ' is-clickable' : ''}`,
    onclick: pathFn ? () => navigate(pathFn(row)) : null
  }, [
    el('span', { class: 'bar-label', text: row.label }),
    el('div', { class: 'bar-track' }, el('i', {
      style: { width: `${Math.round((row.value / max) * 100)}%`, background: color }
    })),
    el('strong', { text: String(row.value) })
  ])));
}

function donutBlock(parts, centerLabel, pathFn = null) {
  const total = parts.reduce((sum, item) => sum + item.value, 0);
  const divisor = total || 1;
  let acc = 0;
  const stops = parts.length ? parts.map((item, index) => {
    const start = (acc / divisor) * 100;
    acc += item.value;
    const end = (acc / divisor) * 100;
    return `${chartColors[index % chartColors.length]} ${start}% ${end}%`;
  }).join(', ') : '#E7EDF6 0% 100%';

  return el('div', { class: 'analytics-donut-wrap' }, [
    el('div', {
      class: 'analytics-donut',
      style: { background: `conic-gradient(${stops})` }
    }, el('div', { class: 'analytics-donut-center', text: String(total) })),
    el('div', { class: 'analytics-legend' }, (parts.length ? parts : [{ label: '暂无数据', value: 0 }]).map((item, index) => el('div', {
      class: `analytics-legend-row${pathFn ? ' is-clickable' : ''}`,
      onclick: pathFn ? () => navigate(pathFn(item)) : null
    }, [
      el('i', { style: { background: chartColors[index % chartColors.length] } }),
      el('span', { text: item.label }),
      el('strong', { text: String(item.value) })
    ]))),
    el('span', { class: 'sr-only', text: centerLabel })
  ]);
}

function lineChart(values, labels, options = {}) {
  if(!values.length)return stateBlock({title:'暂无趋势数据'});
  const { color = '#4A5F7C', fill = 'rgba(74,95,124,.16)', compact = false } = options;
  const width = compact ? 320 : 520;
  const height = compact ? 132 : 180;
  const padX = compact ? 24 : 34;
  const padY = compact ? 18 : 24;
  const max = Math.max(...values, 1);
  const coords = values.map((value, index) => [
    padX + (index * (width - padX * 2)) / Math.max(values.length - 1, 1),
    height - padY - (value / max) * (height - padY * 2)
  ]);
  const points = coords.map(([x, y]) => `${x},${y}`).join(' ');
  const areaPoints = `${padX},${height - padY} ${points} ${width - padX},${height - padY}`;

  const grid = [0, 0.33, 0.66, 1].map(ratio => svg('line', {
    x1: padX, x2: width - padX,
    y1: padY + ratio * (height - padY * 2),
    y2: padY + ratio * (height - padY * 2),
    stroke: '#E2E3DC', 'stroke-width': 1
  }));

  return el('div', { class: `analytics-line${compact ? ' is-compact' : ''}` }, svg('svg', {
    viewBox: `0 0 ${width} ${height}`, preserveAspectRatio: 'none'
  }, [
    ...grid,
    svg('polygon', { points: areaPoints, fill }),
    svg('polyline', {
      points, fill: 'none', stroke: color, 'stroke-width': compact ? 2.5 : 3,
      'stroke-linecap': 'round', 'stroke-linejoin': 'round'
    }),
    ...coords.map(([x, y], index) => svg('circle', {
      cx: x, cy: y, r: compact ? 3 : 4, fill: '#fff', stroke: color, 'stroke-width': 2
    }, svg('title', {}, `${labels[index]}：${values[index]}`))),
    ...labels.map((label, index) => svg('text', {
      x: coords[index][0], y: height - 5, 'text-anchor': 'middle',
      fill: '#7A8796', 'font-size': 11
    }, label))
  ]));
}

function monthlyTrend(rows) {
  const counts = countBy(rows, row => String(row.createdAt || '').slice(0, 7));
  const keys = Object.keys(counts).sort().slice(-6);
  return {
    values: keys.map(key => counts[key]),
    labels: keys.map(key => `${Number(key.slice(5))}月`)
  };
}

// Real OOXML (.xlsx) workbook, no external library, formulas or third-party upload.
const encoder=new TextEncoder();
const xmlHeader='<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
const sheetNS='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
const relNS='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
const pkgRelNS='http://schemas.openxmlformats.org/package/2006/relationships';
function xmlText(value){
  let s=String(value??'');
  if(s.length>32767)throw Error('单元格文本超过 Excel 长度限制，未生成不完整文件。');
  // OOXML escapes literal escape tokens; control characters and unpaired surrogates are not valid XML.
  s=s.replace(/_x[0-9a-f]{4}_/gi,m=>'_x005F_'+m.slice(1));
  s=Array.from(s,ch=>{const cp=ch.codePointAt(0);return cp===9||cp===10||cp===13||(cp>=32&&cp<=0xd7ff)||(cp>=0xe000&&cp<=0xfffd)||cp>=0x10000?ch:`_x${cp.toString(16).padStart(4,'0').toUpperCase()}_`;}).join('');
  return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&apos;');
}
function colName(index){let s='';for(let n=index+1;n>0;n=Math.floor((n-1)/26))s=String.fromCharCode(65+(n-1)%26)+s;return s;}
function cellXml(value,ref){
  if(typeof value==='number'&&Number.isFinite(value)&&Number.isSafeInteger(value)&&Math.abs(value)<=999999999999999)return `<c r="${ref}" t="n"><v>${value}</v></c>`;
  return `<c r="${ref}" t="inlineStr"><is><t xml:space="preserve">${xmlText(value)}</t></is></c>`;
}
function worksheetXml(rows){
  if(rows.length>1048576||rows.some(r=>r.length>16384))throw Error('超出 Excel 工作表容量。');
  return `${xmlHeader}<worksheet xmlns="${sheetNS}"><sheetData>${rows.map((r,i)=>`<row r="${i+1}">${r.map((v,j)=>cellXml(v,`${colName(j)}${i+1}`)).join('')}</row>`).join('')}</sheetData></worksheet>`;
}
const crcTable=Uint32Array.from({length:256},(_,n)=>{for(let k=0;k<8;k++)n=(n&1)?0xedb88320^(n>>>1):n>>>1;return n>>>0;});
function crc32(bytes){let c=0xffffffff;for(const b of bytes)c=crcTable[(c^b)&255]^(c>>>8);return (c^0xffffffff)>>>0;}
function binary(size,fn){const b=new Uint8Array(size);fn(new DataView(b.buffer));return b;}
function concatBytes(parts){const size=parts.reduce((n,b)=>n+b.length,0);if(size>60*1024*1024)throw Error('导出超过60 MB，请缩小年度范围。');const out=new Uint8Array(size);let offset=0;for(const b of parts){out.set(b,offset);offset+=b.length;}return out;}
function zipStore(files){
  const parts=[],central=[];let offset=0,centralLength=0;
  for(const [path,text] of files){
    const name=encoder.encode(path),bytes=encoder.encode(text),crc=crc32(bytes),len=bytes.length;
    const local=binary(30,v=>{v.setUint32(0,0x04034b50,true);v.setUint16(4,20,true);v.setUint16(6,0x0800,true);v.setUint16(12,33,true);v.setUint32(14,crc,true);v.setUint32(18,len,true);v.setUint32(22,len,true);v.setUint16(26,name.length,true);});
    const dir=binary(46,v=>{v.setUint32(0,0x02014b50,true);v.setUint16(4,20,true);v.setUint16(6,20,true);v.setUint16(8,0x0800,true);v.setUint16(14,33,true);v.setUint32(16,crc,true);v.setUint32(20,len,true);v.setUint32(24,len,true);v.setUint16(28,name.length,true);v.setUint32(42,offset,true);});
    parts.push(local,name,bytes);central.push(dir,name);offset+=local.length+name.length+len;centralLength+=dir.length+name.length;
    if(offset>60*1024*1024)throw Error('导出超过60 MB，请缩小年度范围。');
  }
  const end=binary(22,v=>{v.setUint32(0,0x06054b50,true);v.setUint16(8,files.length,true);v.setUint16(10,files.length,true);v.setUint32(12,centralLength,true);v.setUint32(16,offset,true);});
  return concatBytes([...parts,...central,end]);
}
export function createXlsx(sheets){
  if(!sheets.length||sheets.length>20)throw Error('工作表数量无效。');
  const ct=`${xmlHeader}<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>${sheets.map((_,i)=>`<Override PartName="/xl/worksheets/sheet${i+1}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>`).join('')}</Types>`;
  const rootRels=`${xmlHeader}<Relationships xmlns="${pkgRelNS}"><Relationship Id="rId1" Type="${relNS}/officeDocument" Target="xl/workbook.xml"/></Relationships>`;
  const workbook=`${xmlHeader}<workbook xmlns="${sheetNS}" xmlns:r="${relNS}"><sheets>${sheets.map((s,i)=>`<sheet name="${xmlText(s.name)}" sheetId="${i+1}" r:id="rId${i+1}"/>`).join('')}</sheets></workbook>`;
  const wbRels=`${xmlHeader}<Relationships xmlns="${pkgRelNS}">${sheets.map((_,i)=>`<Relationship Id="rId${i+1}" Type="${relNS}/worksheet" Target="worksheets/sheet${i+1}.xml"/>`).join('')}</Relationships>`;
  return zipStore([['[Content_Types].xml',ct],['_rels/.rels',rootRels],['xl/workbook.xml',workbook],['xl/_rels/workbook.xml.rels',wbRels],...sheets.map((s,i)=>[`xl/worksheets/sheet${i+1}.xml`,worksheetXml(s.rows)])]);
}
function centsBig(value){
  if(typeof value==='number'&&!Number.isSafeInteger(value))throw Error('金额超出安全整数范围，无法精确导出。');
  if(!/^\d+$/.test(String(value)))throw Error('金额数据无效，未生成报表。');
  return BigInt(value);
}
function centsCell(value){const n=centsBig(value);return n<=999999999999999n?Number(n):String(n);}
function idCell(value){return value==null?'':String(value);}
function yearOf(value){const s=String(value||'');return /^\d{4}-\d{2}-\d{2}(?:$|[ T])/.test(s)?s.slice(0,4):'';}
export function exportSheets(dataset,year=''){
  const match=(r,field)=>!year||yearOf(r[field])===year;
  const projects=dataset.projects.filter(r=>match(r,'startDate'));
  const achievements=dataset.achievements.filter(r=>match(r,'publicationDate'));
  const expenses=dataset.expenses.filter(r=>match(r,'createdAt'));
  const approvals=dataset.approvals.filter(r=>match(r,'createdAt'));
  const projectIds=new Set(projects.map(r=>String(r.id)));
  const budgets=dataset.budgets.filter(r=>!year||projectIds.has(String(r.projectId)));
  const allocations=dataset.allocations.filter(r=>match(r,'receivedDate'));
  const total=r=>centsCell(r.reduce((a,x)=>a+centsBig(x.amountCents),0n));
  const approvedExpenses=expenses.filter(r=>r.status==='approved'),pendingExpenses=expenses.filter(r=>r.status==='submitted');
  const summary=[['统计项','数量/金额（分）','统计口径'],['年度',year||'全部','仅筛选本次导出，不改变页面看板。'],['导出时间',new Date().toISOString(),'UTC；各列表为当前账号授权范围内的独立读取结果，非同一数据库事务快照。'],['项目数量',projects.length,'按计划开始日期所属年度'],['成果登记数量',achievements.length,'按发表/登记日期所属年度'],['已批准成果',achievements.filter(r=>r.status==='approved').length,'成果状态 approved'],['预算金额',total(budgets),'预算按所属项目计划开始年度；不是年度到账'],['到账金额',total(allocations),'按到账日期所属年度'],['支出申请金额',total(expenses),'按申请创建年度；含全部状态，不是实际支出'],['已批准支出申请金额',total(approvedExpenses),'按申请创建年度且当前状态为 approved，不是审批完成年度'],['待审批支出申请金额',total(pendingExpenses),'按申请创建年度且当前状态为 submitted'],['审批记录数',approvals.length,'按审批记录创建年度，不是审批完成年度'],['待审批记录数',approvals.filter(r=>r.decision==='pending').length,'当前状态 pending'],['数据范围','当前账号可见数据','各接口范围可能不同；不得将预算、到账、支出列表相减推算可用余额。缺失日期仅纳入全部年度。'],['金额精度','单位：人民币分','超过 Excel 15 位整数精度的金额按文本保存，避免舍入。']];
  for(const [label,rows,key] of [['项目状态',projects,'status'],['成果类别',achievements,'type'],['审批状态',approvals,'decision']])for(const [name,count] of Object.entries(countBy(rows,r=>r[key])))summary.push([`${label}：${name}`,count,'当前导出范围']);
  return [
    {name:'统计汇总',rows:summary},
    {name:'科研项目',rows:[['项目ID','项目编号','项目名称','负责人','院系','状态','开始日期','结束日期','创建时间'],...projects.map(r=>[idCell(r.id),r.code,r.name,r.ownerName,r.departmentName,r.status,r.startDate,r.endDate,r.createdAt])]},
    {name:'科研成果',rows:[['成果ID','成果名称','类别','负责人','院系','状态','发表或登记日期'],...achievements.map(r=>[idCell(r.id),r.title,r.type,r.ownerName,r.departmentName,r.status,r.publicationDate])]},
    {name:'预算',rows:[['预算ID','项目ID','项目名称','科目','预算金额（分）'],...budgets.map(r=>[idCell(r.id),idCell(r.projectId),r.projectName,r.category,centsCell(r.amountCents)])]},
    {name:'到账记录',rows:[['到账ID','预算ID','到账金额（分）','到账日期','备注'],...allocations.map(r=>[idCell(r.id),idCell(r.budgetId),centsCell(r.amountCents),r.receivedDate,r.note])]},
    {name:'支出申请',rows:[['申请ID','项目名称','申请人','科目','金额（分）','状态','说明','申请创建时间'],...expenses.map(r=>[idCell(r.id),r.projectName,r.applicantName,r.category,centsCell(r.amountCents),r.status,r.description,r.createdAt])]},
    {name:'审批记录',rows:[['审批ID','事项类型','事项ID','事项','申请人','阶段','审批人','状态','意见','记录创建时间'],...approvals.map(r=>[idCell(r.id),r.targetType,idCell(r.targetId),r.targetTitle,r.subjectName,r.stage,r.reviewerName,r.decision,r.comment,r.createdAt])]}
  ];
}
function exportPanel(dataset){
  const years=new Set();
  for(const [list,key] of [[dataset.projects,'startDate'],[dataset.achievements,'publicationDate'],[dataset.expenses,'createdAt'],[dataset.approvals,'createdAt'],[dataset.allocations,'receivedDate']])for(const r of list){const y=yearOf(r[key]);if(y)years.add(y);}
  const select=el('select',{'aria-label':'Excel 导出年度'},[el('option',{value:'',text:'全部年度'}),...[...years].sort().reverse().map(y=>el('option',{value:y,text:`${y} 年`}))]);
  const message=el('p',{class:'muted',role:'status',text:'导出当前授权范围内的七张工作表：汇总、项目、成果、预算、到账、支出、审批。年度口径见汇总表。'});
  const button=el('button',{class:'btn btn-primary',type:'button',onclick:()=>{
    if(button.disabled)return;button.disabled=true;
    try{
      const data=createXlsx(exportSheets(dataset,select.value));
      const url=URL.createObjectURL(new Blob([data],{type:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'}));
      const a=el('a',{href:url,download:`科研统计_${select.value||'全部年度'}_${new Date().toISOString().slice(0,10)}.xlsx`});
      document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),30000);
      message.textContent='已发起 Excel 下载，请妥善保管导出数据。';
    }catch(e){message.textContent=e.message||'导出失败';}finally{button.disabled=false;}
  }},'导出 Excel');
  return el('section',{class:'card card-body mt-4'},[el('h3',{text:'科研统计报表导出'}),el('div',{class:'flex gap-2'},[select,button]),message]);
}

export async function render() {
  const wrap = el('div', {});
  const slot = el('div', {}, stateBlock({ loading: true, title: '正在汇总多维数据…' }));
  wrap.append(pageHead('数据看板', '项目、成果、经费与审批的多维分析', [
    el('button', { class: 'btn', type: 'button', onclick: () => location.reload() }, '刷新数据')
  ]), slot);

  try {
    const [projects, achievements, expenses, approvals, budgets, allocations] = await Promise.all([
      listAll('/projects'),
      listAll('/achievements'),
      listAll('/funds/expenses'),
      listAll('/approvals'),
      listAll('/funds/budgets'),
      listAll('/funds/allocations')
    ]);

    const projectRows = projects.data || [];
    const achievementRows = achievements.data || [];
    const expenseRows = expenses.data || [];
    const approvalRows = approvals.data || [];

    const statusCodeByLabel = Object.fromEntries(Object.entries(statusLabels).map(([code, label]) => [label, code]));
    const departmentIdByName = projectRows.reduce((map, row) => {
      if (row.departmentName) map[row.departmentName] = row.departmentId;
      return map;
    }, Object.create(null));
    const decisionCodeByLabel = { '待处理': 'pending', '已通过': 'approved', '已退回': 'returned', '已驳回':'rejected' };

    const statusRows = toPairs(countBy(projectRows, row => statusLabels[row.status] || row.status || '未分类'));
    const deptRows = toPairs(countBy(projectRows, row => row.departmentName)).slice(0, 6);
    const typeRows = toPairs(countBy(achievementRows, row => row.type)).slice(0, 8);
    const trend = monthlyTrend(approvalRows);
    const approvalRowsData = toPairs(countBy(approvalRows, row =>
      ({pending:'待处理',approved:'已通过',returned:'已退回',rejected:'已驳回'}[row.decision]||row.decision)
    ));
    const expenseTotal = expenseRows.reduce((sum, row) => sum + Number(row.amountCents || 0), 0);
    const pendingApprovals = approvalRows.filter(row => row.decision === 'pending').length;
    const activeProjects = projectRows.filter(row => row.status === 'active').length;
    const closedProjects = projectRows.filter(row => ['closed','archived'].includes(row.status)).length;
    const departmentCount = new Set(projectRows.map(row => row.departmentId || row.departmentName).filter(Boolean)).size;

    const themes = {
      overall: {
        label: '总体看板', short: '项目情况',
        title: '项目与成果总览',
        lead: `在研项目 ${activeProjects} 个 · 成果登记 ${achievementRows.length} 项 · 累计申请金额 ${money(expenseTotal)}`,
        tiles: statusRows.slice(0, 8).map(row => ({
          label: row.label, value: row.value,
          icon: statusIcons[statusCodeByLabel[row.label]] || '▦',
          path: `/projects?status=${statusCodeByLabel[row.label] || ''}`,
          tone: 'blue'
        }))
      },
      projects: {
        label: '项目主题', short: '项目情况',
        title: '项目主题看板',
        lead: `项目总数 ${projectRows.length} 个 · 覆盖 ${departmentCount} 个院系 · 已结题或归档 ${closedProjects} 个`,
        tiles: [
          { label: '在研项目', value: activeProjects, icon: '▶', path: '/projects?status=active', tone: 'blue' },
          { label: '已结题或归档', value: closedProjects, icon: '✓', path: '/projects', tone: 'teal' },
          ...deptRows.map(row => ({
            label: row.label, value: row.value, icon: '▤',
            path: `/projects?departmentId=${departmentIdByName[row.label] || ''}`, tone: 'gold'
          }))
        ].slice(0, 8)
      },
      achievements: {
        label: '成果主题', short: '成果情况',
        title: '成果主题看板',
        lead: `成果登记 ${achievementRows.length} 项 · 覆盖 ${typeRows.length} 种类型`,
        tiles: typeRows.map(row => ({
          label: row.label, value: row.value, icon: '◆',
          path: `/achievements?type=${encodeURIComponent(row.label)}`, tone: 'teal'
        }))
      },
      funds: {
        label: '经费主题', short: '经费情况',
        title: '经费主题看板',
        lead: `经费申请 ${expenseRows.length} 笔 · 累计金额 ${money(expenseTotal)}`,
        tiles: expenseRows.slice(0, 8).map(row => ({
          label: row.description || '支出申请', value: money(row.amountCents), icon: '¥',
          path: `/funds?keyword=${encodeURIComponent(row.description || '')}`, tone: 'gold'
        }))
      }
    };

    let currentTheme = 'overall';
    const themeTitle = el('div', { class: 'feature-title', text: themes.overall.title });
    const themeLead = el('div', { class: 'feature-lead-text', text: themes.overall.lead });
    const featureShort = el('span', { text: themes.overall.short });
    const tilesHost = el('div', { class: 'analytics-tile-grid' });
    const tabs = el('div', { class: 'analytics-tabs', role: 'tablist' }, Object.entries(themes).map(([key, theme]) => el('button', {
      class: `analytics-tab${key === currentTheme ? ' active' : ''}`,
      type: 'button', role: 'tab', 'aria-selected': key === currentTheme ? 'true' : 'false',
      onclick: () => applyTheme(key)
    }, theme.label)));

    function applyTheme(key) {
      currentTheme = key;
      const theme = themes[key];
      tabs.querySelectorAll('.analytics-tab').forEach(button => {
        const active = button.textContent === theme.label;
        button.classList.toggle('active', active);
        button.setAttribute('aria-selected', active ? 'true' : 'false');
      });
      themeTitle.textContent = theme.title;
      themeLead.textContent = theme.lead;
      featureShort.textContent = theme.short;
      tilesHost.replaceChildren(...(theme.tiles.length
        ? theme.tiles.map(tile => miniTile(tile))
        : [el('div', { class: 'analytics-tile-empty', text: '暂无可展示的数据' })]));
    }

    const summaryCard = el('section', { class: 'analytics-hero-card analytics-summary' }, [
      el('div', { class: 'hero-card-head' }, [
        el('span', { class: 'hero-card-title', text: '需求情况' }),
        el('span', { class: 'hero-card-tag', text: '实时汇总' })
      ]),
      el('button', {
        class: 'analytics-summary-lead is-clickable', type: 'button', title: '查看项目列表',
        onclick: () => navigate('/projects')
      }, [
        el('span', { class: 'summary-lead-label', text: '在研项目数 / 项目总数' }),
        el('strong', { class: 'summary-lead-value', text: `${activeProjects}/${projectRows.length}` }),
        el('span', { class: 'summary-lead-hint', text: `成果 ${achievementRows.length} 项 · 覆盖 ${departmentCount} 个院系` })
      ]),
      el('div', { class: 'analytics-summary-grid' }, [
        summaryStat('待审批', pendingApprovals, '需要及时处理', '/approvals?decision=pending', 'orange'),
        summaryStat('成果登记', achievementRows.length, '累计成果', '/achievements', 'teal'),
        summaryStat('经费申请', expenseRows.length, money(expenseTotal), '/funds', 'gold'),
        summaryStat('已结题或归档', closedProjects, '项目收尾', '/projects', 'blue')
      ])
    ]);

    const featureCard = el('section', { class: 'analytics-hero-card analytics-feature' }, [
      el('div', { class: 'feature-banner' }, [
        el('span', { class: 'feature-banner-dot' }),
        featureShort,
        el('span', { class: 'feature-banner-year', text: '全部年度' })
      ]),
      el('div', { class: 'feature-lead' }, [themeTitle, themeLead]),
      tilesHost
    ]);

    const sideCard = el('aside', { class: 'analytics-side' }, [
      el('div', { class: 'analytics-side-chart' }, [
        el('div', { class: 'side-chart-head' }, [
          el('div', {}, [el('strong', { text: '审批月度趋势' }), el('span', { text: '最近 6 个有记录月份' })]),
          viewButton('/approvals')
        ]),
        lineChart(trend.values, trend.labels, { compact: true, color: '#4A5F7C', fill: 'rgba(74,95,124,.16)' })
      ]),
      el('div', { class: 'analytics-side-chart' }, [
        el('div', { class: 'side-chart-head' }, [
          el('div', {}, [el('strong', { text: '审批处理概览' }), el('span', { text: '点击图例筛选审批记录' })]),
          viewButton('/approvals')
        ]),
        donutBlock(approvalRowsData, '审批状态', item => `/approvals?decision=${decisionCodeByLabel[item.label] || ''}`)
      ])
    ]);

    const board = el('div', { class: 'analytics-board', dataset: { theme: currentTheme } }, [
      el('div', { class: 'analytics-hero-bar' }, [
        el('div', { class: 'analytics-board-mark', text: '总体看板' }),
        tabs,
        el('span', { class: 'analytics-year', text: '全部年度' })
      ]),
      el('div', { class: 'analytics-hero-grid' }, [summaryCard, featureCard, sideCard]),
      el('div', { class: 'analytics-lower-grid' }, [
        panel('项目状态分布', '点击状态可筛选项目列表',
          barList(statusRows, '#4A5F7C', row => `/projects?status=${statusCodeByLabel[row.label] || ''}`),
          viewButton('/projects')),
        panel('院系项目分布', '点击院系可筛选项目列表',
          barList(deptRows, '#6B7B92', row => `/projects?departmentId=${departmentIdByName[row.label] || ''}`),
          viewButton('/projects')),
        panel('成果类型占比', '点击图例可筛选成果',
          donutBlock(typeRows, '成果类型', item => `/achievements?type=${encodeURIComponent(item.label)}`),
          viewButton('/achievements')),
        panel('经费支出明细', '点击条目可筛选支出申请', el('div', { class: 'analytics-mini-list' },
          expenseRows
            .slice()
            .sort((a, b) => Number(b.amountCents || 0) - Number(a.amountCents || 0))
            .slice(0, 5)
            .map(row => el('div', {
              class: 'analytics-mini-row is-clickable',
              onclick: () => navigate(`/funds?keyword=${encodeURIComponent(row.description || '')}`)
            }, [
              el('span', { text: row.description || '支出申请' }),
              el('strong', { text: money(row.amountCents) })
            ]))
        ), viewButton('/funds'))
      ])
    ]);

    applyTheme('overall');
    slot.replaceChildren(board,exportPanel({projects:projectRows,achievements:achievementRows,expenses:expenseRows,approvals:approvalRows,budgets:budgets.data,allocations:allocations.data}));
  } catch (error) {
    slot.replaceChildren(stateBlock({ title: '数据看板加载失败', message: error?.message || '请稍后重试。' }));
  }

  return wrap;
}
