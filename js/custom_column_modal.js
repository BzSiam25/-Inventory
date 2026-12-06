(() => {
 function initialize(){
  const modal=document.getElementById('ccAddModal'),form=modal?.querySelector('form'),panel=form?.parentElement;
  if(!modal||!form||!panel||modal.classList.contains('cc-column-modal'))return;
  modal.classList.add('cc-column-modal');modal.setAttribute('role','dialog');modal.setAttribute('aria-modal','true');modal.setAttribute('aria-labelledby','customColumnDialogTitle');modal.setAttribute('aria-hidden','true');panel.classList.add('cc-column-panel');form.classList.add('cc-column-form');
  const header=document.createElement('header');header.className='cc-column-header';
  header.innerHTML='<span class="cc-column-icon" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M11 4v16M3 9h18M16 13v4m-2-2h4"/></svg></span><div class="cc-column-heading"><h2 id="customColumnDialogTitle">Add column</h2><p>Choose which products and offices will use this field.</p></div><button type="button" class="cc-column-close" aria-label="Close Add Column">&times;</button>';
  panel.querySelector('h5')?.remove();panel.insertBefore(header,form);
  const footer=form.querySelector('.d-flex.justify-content-end');if(!footer)return;footer.classList.add('cc-column-footer');
  const body=document.createElement('div');body.className='cc-column-body';
  const category=form.querySelector('[name="category"]')?.value,company=form.querySelector('[name="company"]')?.value;
  if(category){const context=document.createElement('p');context.className='cc-column-context';context.textContent=[category.replace(/[-_]+/g,' ').replace(/\b\w/g,c=>c.toUpperCase()),company].filter(Boolean).join(' · ');body.append(context);}
  for(const child of [...form.children])if(child!==footer&&!(child.tagName==='INPUT'&&child.type==='hidden'))body.append(child);
  form.insertBefore(body,footer);
  const label=form.querySelector('[name="cc_label"]'),type=form.querySelector('[name="cc_type"]'),section=form.querySelector('[name="cc_section"]'),position=form.querySelector('[name="cc_after"]');
  for(const [control,id,title] of [[label,'customColumnName','Column name'],[type,'customColumnType','Data type'],[form.elements.cc_required,'customColumnRequired','Field requirement'],[form.elements.cc_category_scope,'addColumnProduct','Product category'],[form.elements.cc_office_scope,'addColumnOffice','Office'],[section,'customColumnSection','Section'],[position,'customColumnPosition','Position']]){
   if(!control)continue;control.id=id;const wrapper=control.parentElement;wrapper.classList.add('cc-column-field');const caption=wrapper.querySelector('label');if(caption){caption.htmlFor=id;caption.textContent=title;}
  }
  if(type){const hint=document.createElement('small');hint.id='customColumnTypeHint';hint.className='cc-column-help';type.parentElement.append(hint);type.setAttribute('aria-describedby',hint.id);const update=()=>hint.textContent=({text:'Names, IDs or other text.',number:'Numeric values, such as capacity or quantity.',date:'A calendar date, such as warranty expiry.'})[type.value]||'';type.addEventListener('change',update);update();}
  footer.querySelector('button[type="button"]')?.classList.add('cc-column-cancel');const submit=footer.querySelector('button[type="submit"]');if(submit){submit.classList.add('cc-column-submit');submit.innerHTML='<span aria-hidden="true">+</span> Add column';}
  let opened=false,opener=null,previousOverflow='';
  const visible=()=>getComputedStyle(modal).display!=='none';
  const close=()=>{modal.style.display='none';synchronize();};
  function synchronize(){const now=visible();modal.setAttribute('aria-hidden',String(!now));if(now&&!opened){opener=document.activeElement;previousOverflow=document.body.style.overflow;document.body.style.overflow='hidden';requestAnimationFrame(()=>{if(opened&&visible()&&(document.activeElement===opener||document.activeElement===document.body))label?.focus();});}else if(!now&&opened){document.body.style.overflow=previousOverflow;if(opener?.isConnected)opener.focus();}opened=now;}
  header.querySelector('button').addEventListener('click',close);modal.addEventListener('click',event=>{if(event.target===modal)close();});
  modal.addEventListener('keydown',event=>{if(event.key==='Escape'){event.preventDefault();event.stopPropagation();close();return;}if(event.key!=='Tab')return;const controls=[...modal.querySelectorAll('button,input:not([type="hidden"]),select,textarea,a[href]')].filter(control=>!control.disabled&&control.getClientRects().length);const first=controls[0],last=controls.at(-1);if(event.shiftKey&&document.activeElement===first){event.preventDefault();last?.focus();}else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first?.focus();}});
  new MutationObserver(synchronize).observe(modal,{attributes:true,attributeFilter:['style','class']});synchronize();
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initialize);else initialize();
})();
