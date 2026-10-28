(function () {
  'use strict';
  function el(tag, cls, text) { const node=document.createElement(tag);if(cls)node.className=cls;if(text!==undefined)node.textContent=text;return node; }
  function copy(source,target) { Array.from(source.childNodes).forEach(node=>target.append(node.cloneNode(true))); }
  function init() {
    const table=document.getElementById('categoryOverviewTable');
    if(!table||!window.jQuery||!jQuery.fn.dataTable.isDataTable(table))return;
    const api=jQuery(table).DataTable();
    const shell=table.closest('.table-responsive');
    const panel=table.closest('.card');if(panel)panel.classList.add('category-collection-panel');
    const workspace=el('section','category-workspace');workspace.setAttribute('aria-label','Category workspace');
    const toolbar=el('div','cw-toolbar');
    const position=el('span','cw-position');
    const sortLabel=el('label','cw-sort','Sort by');const sort=el('select');sort.setAttribute('aria-label','Sort categories');
    [['name','Category name'],['assigned','Most assigned'],['stock','Most in stock'],['recent','Latest activity']].forEach(([value,text])=>{const option=el('option','',text);option.value=value;sort.append(option);});sortLabel.append(sort);
    const nav=el('div','cw-stepper');const previous=el('button','','←');previous.type='button';previous.setAttribute('aria-label','Previous category');const next=el('button','','→');next.type='button';next.setAttribute('aria-label','Next category');nav.append(previous,next);toolbar.append(position,sortLabel,nav);
    const liveStatus=el('span','cw-live-state');liveStatus.setAttribute('role','status');
    const refresh=el('button','cw-refresh','↻');refresh.type='button';refresh.setAttribute('aria-label','Refresh inventory now');refresh.title='Refresh inventory now';
    toolbar.insertBefore(liveStatus,sortLabel);toolbar.insertBefore(refresh,sortLabel);
    const tabs=el('div','cw-tabs');tabs.setAttribute('role','tablist');tabs.setAttribute('aria-label','Asset categories');
    const constellation=el('div','cw-constellation');
    const ns='http://www.w3.org/2000/svg';
    const orbitLines=document.createElementNS(ns,'svg');orbitLines.setAttribute('viewBox','0 0 1000 300');orbitLines.setAttribute('preserveAspectRatio','none');orbitLines.setAttribute('aria-hidden','true');orbitLines.classList.add('cw-orbit-lines');
    const center=el('div','cw-orbit-center');const centerName=el('strong');const centerHint=el('span','cw-orbit-hint');center.append(el('span','cw-orbit-eyebrow','CATEGORY COMPASS'),centerName,centerHint);
    const orbitPager=el('div','cw-orbit-pager');orbitPager.setAttribute('role','group');orbitPager.setAttribute('aria-label','Category groups');
    const orbitPrevious=el('button','','‹');orbitPrevious.type='button';orbitPrevious.setAttribute('aria-label','Previous category group');
    const orbitPosition=el('span');
    const orbitNext=el('button','','›');orbitNext.type='button';orbitNext.setAttribute('aria-label','Next category group');orbitPager.append(orbitPrevious,orbitPosition,orbitNext);
    constellation.append(orbitLines,tabs,center,orbitPager);
    const stage=el('div','cw-stage');stage.id='categoryWorkspaceStage';stage.setAttribute('role','tabpanel');stage.setAttribute('tabindex','0');
    workspace.append(toolbar,constellation,stage);table.parentElement.insertBefore(workspace,table);
    let activeKey='',records=[],activeIndex=0;
    function orbitCapacity() { const width=constellation.clientWidth;return width>900?10:width>600?8:6; }
    function layoutOrbit() {
      const capacity=orbitCapacity(),page=Math.floor(activeIndex/capacity),start=page*capacity;
      const visible=Math.min(capacity,records.length-start);
      const radius=constellation.clientWidth>600?39:34;
      orbitLines.replaceChildren();
      const ring=document.createElementNS(ns,'ellipse');ring.setAttribute('cx','500');ring.setAttribute('cy','150');ring.setAttribute('rx',String(radius*10));ring.setAttribute('ry','114');ring.setAttribute('class','cw-orbit-ring');orbitLines.append(ring);
      Array.from(tabs.children).forEach((tab,i)=>{
        tab.hidden=i<start||i>=start+capacity;
        if(tab.hidden)return;
        const angle=(-90+(i-start)*360/Math.max(visible,1))*Math.PI/180;
        const x=50+radius*Math.cos(angle),y=50+38*Math.sin(angle);
        tab.style.setProperty('--orbit-x',x+'%');tab.style.setProperty('--orbit-y',y+'%');
        const line=document.createElementNS(ns,'line');line.setAttribute('x1','500');line.setAttribute('y1','150');line.setAttribute('x2',String(x*10));line.setAttribute('y2',String(y*3));line.setAttribute('class',i===activeIndex?'cw-orbit-link is-selected':'cw-orbit-link');orbitLines.append(line);
      });
      centerName.textContent=records[activeIndex]?.name||'No categories';
      centerHint.textContent=records.length+' categories · Select a node';
      orbitPosition.textContent=(page+1)+' / '+Math.max(1,Math.ceil(records.length/capacity));
      orbitPager.hidden=records.length<=capacity;
    }
    function choose(index,focus) {
      if(!records.length)return;
      activeIndex=(index+records.length)%records.length;
      const record=records[activeIndex];activeKey=record.key;
      Array.from(tabs.children).forEach((tab,i)=>{tab.setAttribute('aria-selected',String(i===activeIndex));tab.tabIndex=i===activeIndex?0:-1;});
      layoutOrbit();
      const fragment=document.createDocumentFragment();
      const hero=el('div','cw-hero');
      const identity=el('div','cw-identity');const icon=el('div','cw-category-icon');const sourceIcon=record.cells[1].querySelector('.cat-icon-box');if(sourceIcon)copy(sourceIcon,icon);
      const heading=el('div');heading.append(el('span','cw-eyebrow','SELECTED CATEGORY'),el('h2','',record.name),el('p','cw-caption','View inventory or add a new asset.'));identity.append(icon,heading);
      const metrics=el('div','cw-metrics');
      [[record.assigned,'Assigned to users'],[record.stock,'In stock · Available']].forEach(([value,label],i)=>{const metric=el('div',i===0?'cw-metric':'cw-metric cw-stock');metric.append(el('span','',label),el('strong','',value.toLocaleString()));metrics.append(metric);});
      hero.append(identity,metrics);fragment.append(hero);
      const note=el('div','cw-note');note.append(el('span','','Last activity'));
      const activity=el(record.activityIso?'time':'span','cw-activity-value',record.activityLabel||'No activity recorded');
      if(record.activityIso){activity.dateTime=record.activityIso;activity.title='Bangladesh time';}
      note.append(activity);fragment.append(note);
      const footer=el('div','cw-footer');footer.append(el('p','','Choose an action for '+record.name));const actions=el('div','cw-actions');copy(record.cells[5],actions);footer.append(actions);fragment.append(footer);
      stage.replaceChildren(fragment);stage.setAttribute('aria-labelledby','category-tab-'+activeIndex);
      position.textContent='Category '+(activeIndex+1)+' of '+records.length;
      previous.disabled=next.disabled=records.length<2;
      if(window.lucide)window.lucide.createIcons();
      if(focus){tabs.children[activeIndex].focus();tabs.children[activeIndex].scrollIntoView({block:'nearest',inline:'nearest'});}
    }
    function render() {
      records=api.rows({search:'applied',order:'applied'}).nodes().toArray().map(row=>{
        const cells=Array.from(row.cells);if(cells.length<6)return null;
        const link=cells[1].querySelector('.cat-title-link');
        const count=i=>Number(cells[i].getAttribute('data-order')||cells[i].textContent.replace(/,/g,'').match(/\d+/)?.[0]||0);
        return {cells,key:link?link.getAttribute('href'):cells[1].textContent.trim(),name:link?link.textContent.trim():cells[1].textContent.trim(),assigned:count(2),stock:count(3),activityLabel:cells[4].dataset.activityLabel||'',activityIso:cells[4].dataset.activityIso||''};
      }).filter(Boolean);
      tabs.replaceChildren();
      records.forEach((record,i)=>{const tab=el('button','cw-tab');const mark=el('span','cw-node-mark',String(i+1).padStart(2,'0'));tab.append(mark,el('span','cw-node-label',record.name));tab.type='button';tab.id='category-tab-'+i;tab.title=record.name;tab.setAttribute('aria-label',record.name);tab.setAttribute('role','tab');tab.setAttribute('aria-controls',stage.id);tab.addEventListener('click',()=>choose(i,false));tabs.append(tab);});
      constellation.hidden=!records.length;
      if(!records.length){stage.replaceChildren(el('p','cw-empty',table.dataset.overviewError==='1'?'Live inventory is unavailable. Retrying automatically.':'No matching categories. Try another search.'));position.textContent='No categories';previous.disabled=next.disabled=true;return;}
      choose(Math.max(0,records.findIndex(record=>record.key===activeKey)),false);
    }
    tabs.addEventListener('keydown',event=>{
      let index=activeIndex;
      if(event.key==='ArrowRight')index++;else if(event.key==='ArrowLeft')index--;else if(event.key==='Home')index=0;else if(event.key==='End')index=records.length-1;else return;
      event.preventDefault();choose(index,true);
    });
    previous.addEventListener('click',()=>choose(activeIndex-1,true));next.addEventListener('click',()=>choose(activeIndex+1,true));
    orbitPrevious.addEventListener('click',()=>{const capacity=orbitCapacity(),pages=Math.ceil(records.length/capacity);choose(((Math.floor(activeIndex/capacity)-1+pages)%pages)*capacity,false);});
    orbitNext.addEventListener('click',()=>{const capacity=orbitCapacity(),pages=Math.ceil(records.length/capacity);choose(((Math.floor(activeIndex/capacity)+1)%pages)*capacity,false);});
    sort.addEventListener('change',()=>{const sorts={name:[1,'asc'],assigned:[2,'desc'],stock:[3,'desc'],recent:[4,'desc']};api.order([sorts[sort.value]]).draw();});
    api.on('draw',render);render();
    shell.classList.add('collection-host');table.classList.add('collection-source-table');table.hidden=true;
    document.body.classList.add('vd-directory-page');
    if(window.ResizeObserver)new ResizeObserver(layoutOrbit).observe(constellation);else window.addEventListener('resize',layoutOrbit);
    // Read-only database snapshot. Pause while hidden or a modal/action menu is in use.
    let refreshTimer,requestController,busy=false,stopped=false,lastSignature='';
    const company=table.dataset.company;
    function showSynced(timestamp) {
      const date=new Date(timestamp);
      const time=Number.isNaN(date.getTime())?'':date.toLocaleTimeString('en-GB',{timeZone:'Asia/Dhaka',hour:'2-digit',minute:'2-digit',second:'2-digit'});
      liveStatus.textContent='Live'+(time?' · '+time:'');
      liveStatus.title='Database checked every 15 seconds while this page is visible. Bangladesh time.';
      liveStatus.classList.remove('is-stale');workspace.classList.remove('cw-live-stale');
    }
    function schedule() { clearTimeout(refreshTimer);if(!stopped)refreshTimer=setTimeout(()=>refreshData(false),15000); }
    async function refreshData(manual) {
      if(stopped||busy||!company)return;
      if(!manual&&(document.hidden||document.querySelector('.modal.show,.dropdown-menu.show'))){schedule();return;}
      busy=true;refresh.disabled=true;requestController=new AbortController();
      const timeout=setTimeout(()=>requestController.abort(),10000);
      try {
        const url=new URL(location.href);url.searchParams.set('live_overview','1');url.searchParams.delete('ajax_category_info');
        const response=await fetch(url,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},signal:requestController.signal});
        if(!response.ok)throw new Error('Live data is unavailable');
        const data=await response.json();
        if(data.success!==true||data.company!==company||typeof data.rows_html!=='string')throw new Error('Invalid inventory snapshot');
        if(stopped)return;
        if(data.signature!==lastSignature){
          const body=document.createElement('tbody');body.innerHTML=data.rows_html;
          const rows=Array.from(body.rows);
          if(rows.length!==data.category_count||rows.some(row=>row.cells.length!==6))throw new Error('Incomplete inventory snapshot');
          const hadTabFocus=tabs.contains(document.activeElement);
          table.dataset.overviewError='0';
          api.clear();api.rows.add(rows);api.draw(false);
          if(hadTabFocus&&tabs.children[activeIndex])tabs.children[activeIndex].focus();
          const categoryCount=document.getElementById('overviewCategoryCount');if(categoryCount)categoryCount.textContent=data.category_count.toLocaleString();
          const assignedCount=document.getElementById('overviewAssignedCount');if(assignedCount)assignedCount.textContent=data.assigned_total.toLocaleString();
          const warning=document.getElementById('overviewDataWarning');if(warning)warning.remove();
          lastSignature=data.signature;
        }
        table.dataset.refreshedAt=data.refreshed_at;showSynced(data.refreshed_at);
      } catch(error) {
        if(!stopped){liveStatus.textContent='Update failed · retrying';liveStatus.title='Live connection unavailable. Displayed values are from the last successful database check.';liveStatus.classList.add('is-stale');workspace.classList.add('cw-live-stale');}
      } finally {clearTimeout(timeout);busy=false;refresh.disabled=false;schedule();}
    }
    refresh.addEventListener('click',()=>refreshData(true));
    document.addEventListener('visibilitychange',()=>{if(!document.hidden)refreshData(false);});
    window.addEventListener('focus',()=>refreshData(false));
    window.addEventListener('pagehide',()=>{stopped=true;clearTimeout(refreshTimer);if(requestController)requestController.abort();});
    window.addEventListener('pageshow',event=>{if(event.persisted){stopped=false;refreshData(false);}});
    if(company){
      if(table.dataset.overviewError==='1'){liveStatus.textContent='Connecting…';liveStatus.classList.add('is-stale');}
      else showSynced(table.dataset.refreshedAt);
      refreshData(false);
    }else{liveStatus.hidden=true;refresh.hidden=true;}
  }
  if(window.jQuery)jQuery(init);
})();
