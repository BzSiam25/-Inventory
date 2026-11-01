(()=>{'use strict';let data=window.emailProgressConfig,busy=false;const $=id=>document.getElementById(id);
const address=value=>value&&!value.includes('@')?value+'@purbanigroup.com':value;
function cell(row,value,detail){
 const td=document.createElement('td'),strong=document.createElement('strong');strong.textContent=value||'Not recorded';td.append(strong);
 for(const line of (Array.isArray(detail)?detail:[detail]))if(line){const small=document.createElement('small');small.textContent=line;td.append(small);}
 row.append(td);return td;
}
function render(){
 const summary=data.summary;$('epOverall').textContent=summary.status;$('epTotal').textContent=summary.total;$('epCreated').textContent=summary.counts.created+summary.counts.handed_over;$('epCompleted').textContent=summary.completed+' / '+summary.active;
 const rows=document.createDocumentFragment();
 data.items.forEach(item=>{
  const d=item.progress||{},person=d.beneficiary||item.display_beneficiary||(data.beneficiaries.length===1?data.beneficiaries[0]:null),tr=document.createElement('tr');
  cell(tr,address(item.suggested_email),[item.justification?'Reason: '+item.justification:'',item.group_access?'Groups: '+item.group_access:'']);
  const people=item.display_beneficiaries?.length?item.display_beneficiaries:(person?[person]:[]),beneficiaryCell=document.createElement('td');
  for(const p of people){const block=document.createElement('div');block.className='ep-beneficiary';const name=document.createElement('strong');name.textContent=p.name;block.append(name);for(const line of [p.emp_id?'ID: '+p.emp_id:'',p.designation?'Designation: '+p.designation:'',p.department?'Department: '+p.department:'',p.section?'Section: '+p.section:''])if(line){const detail=document.createElement('small');detail.textContent=line;block.append(detail);}beneficiaryCell.append(block);}
  if(!people.length)beneficiaryCell.textContent='No beneficiary recorded in requisition';tr.append(beneficiaryCell);
  const status=cell(tr,'');status.replaceChildren();const badge=document.createElement('span');badge.className='ep-state '+(d.status||'pending');badge.textContent=data.states[d.status||'pending'];status.append(badge);
  if(d.owner?.name){const owner=document.createElement('small');owner.textContent='Responsible: '+d.owner.name+(d.owner.emp_id?' ('+d.owner.emp_id+')':'');status.append(owner);}
  cell(tr,d.actual_email||'Not created yet',[d.account_created_on?'Created: '+d.account_created_on:(d.sync_source==='email_info'?'Verified in Email Info: '+d.verified_on:''),d.handed_over_on?'Handed over: '+d.handed_over_on:'',d.updated_at?'Updated: '+d.updated_at:'']);
  rows.append(tr);
 });
 if(!data.items.length){const tr=document.createElement('tr');cell(tr,'No email requests recorded.').colSpan=4;rows.append(tr);}
 $('epRows').replaceChildren(rows);
 const history=document.createDocumentFragment();data.history.forEach(event=>{const tr=document.createElement('tr');cell(tr,event.at,event.actor);cell(tr,address(event.email));cell(tr,(data.states[event.from]||event.from)+' → '+(data.states[event.to]||event.to));cell(tr,event.note||'No note');history.append(tr);});
 if(!data.history.length){const tr=document.createElement('tr');cell(tr,'No progress updates recorded yet.').colSpan=4;history.append(tr);}$('epHistory').replaceChildren(history);
}
async function refresh(){if(busy||document.hidden)return;busy=true;const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),8000);try{const url=new URL(location.href);url.searchParams.set('action','live');const response=await fetch(url,{cache:'no-store',credentials:'same-origin',signal:controller.signal});if(!response.ok)throw Error();const next=await response.json();if(!next.success||next.requisition.requisition_id!==data.requisition.requisition_id)throw Error();data=next;render();$('epLive').textContent='Live · '+new Date().toLocaleTimeString();}catch{$('epLive').textContent='Update failed — last data shown';}finally{clearTimeout(timeout);busy=false;}}
$('epRefresh').addEventListener('click',refresh);render();const timer=setInterval(refresh,10000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});window.addEventListener('pagehide',()=>clearInterval(timer));})();
