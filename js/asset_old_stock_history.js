window.applyAssetOldStockHistory = () => {
 const table=document.getElementById('data-table'),payload=document.getElementById('assetViewOldStockSources');
 if(!table?.tHead?.rows[0]||!payload)return;
 const sources=JSON.parse(payload.textContent),rows=[...table.tBodies].flatMap(body=>[...body.rows]).filter(row=>!row.querySelector('[colspan]'));
 if(rows.length!==sources.length||!sources.some(Boolean))return;
 const heading=document.createElement('th');heading.textContent='Assignment source';table.tHead.rows[0].append(heading);
 const dialog=document.createElement('dialog');dialog.className='asset-stock-history';dialog.setAttribute('aria-label','Device user and Old Stock history');
 const header=document.createElement('header'),title=document.createElement('h2'),close=document.createElement('button'),body=document.createElement('div');title.textContent='Old Stock assignment history';close.textContent='×';close.type='button';close.setAttribute('aria-label','Close history');close.onclick=()=>dialog.close();header.append(title,close);body.className='asset-stock-history-body';dialog.append(header,body);document.body.append(dialog);let request=0;
 const text=(tag,value,parent)=>{const node=document.createElement(tag);node.textContent=value;parent.append(node);return node;};
 const person=value=>[value?.name,value?.emp_id?'ID: '+value.emp_id:'',value?.designation,value?.department,value?.section,value?.company].filter(Boolean).join(' · ')||'Not recorded';
 async function open(source){const token=++request;body.replaceChildren();text('p','Loading complete device history…',body);dialog.showModal();try{
  const response=await fetch('asset_history.php?asset_id='+encodeURIComponent(source.asset_id),{cache:'no-store',credentials:'same-origin'}),result=await response.json();if(token!==request||!dialog.open)return;if(!response.ok||!result.success)throw Error(result.message||'History could not be loaded.');
  body.replaceChildren();text('h3',[result.asset.item_name,result.asset.purbani_serial_number].filter(Boolean).join(' · '),body);text('span','Assigned from Old Stock In',body).className='asset-old-stock-tag';
  text('p','Assigned on: '+(source.assigned_on||'Not recorded'),body);text('h4','Purchased for · original beneficiary',body);text('p',person(result.purchase_origin),body);
  if(result.clearance){text('h4','IT Clearance',body);text('p',[result.clearance.received_on,result.clearance.employee?.name,result.clearance.employee_id].filter(Boolean).join(' · '),body);}
  text('h4','Users and stock movements',body);
  const timeline=document.createElement('ol');timeline.className='asset-stock-history-timeline';
  for(const period of result.timeline||[]){const item=document.createElement('li');text('strong',person(period.employee),item);if(period.employee?.date_of_joining)text('small','Employee joining date: '+period.employee.date_of_joining,item);if(period.employee?.email)text('small',period.employee.email,item);text('small',(period.from||'Start not recorded')+' → '+(period.current?'Current':period.until||'Not recorded'),item);if(period.note)text('p',period.note,item);if(period.movement)text('small',period.movement.replaceAll('_',' '),item);timeline.append(item);}body.append(timeline);
 }catch(error){if(token===request&&dialog.open){body.replaceChildren();text('p',error.message,body);}}}
 dialog.addEventListener('close',()=>request++);
 rows.forEach((row,i)=>{const cell=document.createElement('td'),source=sources[i];if(source){const button=text('button','Assigned from Old Stock In',cell);button.type='button';button.className='asset-old-stock-tag';button.title='View all previous users and stock movements';button.onclick=()=>open(source);if(source.assigned_on)text('small',source.assigned_on,cell);}else cell.textContent='—';row.append(cell);});
};
window.applyAssetOldStockHistory();
