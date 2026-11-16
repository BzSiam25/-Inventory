/* Refresh derived counts and ledger rows together without touching an open receiving form. */
(()=>{
 function init(){
  const status=document.getElementById('dueLiveStatus');if(!status)return;
  let running=false,stopped=false;const intervalMs=10000;
  function editing(){return document.hidden||!!document.querySelector('dialog[open]')||!!document.activeElement?.closest('.due-filter-panel');}
  async function refresh(){
   if(running||stopped||editing())return;running=true;
   const controller=new AbortController(),timeout=setTimeout(()=>controller.abort(),8000);
   try{
    const url=new URL(location.href);url.searchParams.set('action','live');const search=document.getElementById('dueSearchInput');if(search?.value.trim())url.searchParams.set('q',search.value.trim());else url.searchParams.delete('q');
    const response=await fetch(url,{cache:'no-store',credentials:'same-origin',signal:controller.signal});
    if(!response.ok||response.headers.get('X-Due-Snapshot')!=='1')throw Error('Snapshot unavailable');
    const html=await response.text();if(editing()||stopped)return;
    const parsed=new DOMParser().parseFromString(html,'text/html'),selectors=['.due-summary-panel','.due-filter-panel','.due-list-container'];
    const pairs=selectors.map(selector=>[document.querySelector(selector),parsed.querySelector(selector)]);if(pairs.some(([old,next])=>!old||!next))throw Error('Incomplete snapshot');
    const ledger=document.querySelector('.due-ledger-scroll');const scroll={top:ledger?.scrollTop||0,left:ledger?.scrollLeft||0};
    for(const [old,next] of pairs)old.replaceWith(document.importNode(next,true));
    const currentLedger=document.querySelector('.due-ledger-scroll');if(currentLedger){currentLedger.scrollTop=scroll.top;currentLedger.scrollLeft=scroll.left;}
    if(typeof initLiveSearch==='function')initLiveSearch();if(typeof initFilterSelects==='function')initFilterSelects();
    status.textContent='Updated '+new Date().toLocaleTimeString([],{hour:'2-digit',minute:'2-digit',second:'2-digit'});status.title='Database snapshot refreshes every 10 seconds. Receiving forms are preserved while open.';status.classList.remove('due-live-error');
   }catch(error){if(!stopped){status.textContent='Update delayed · last data shown';status.classList.add('due-live-error');}}
   finally{clearTimeout(timeout);running=false;}
  }
  let timer=setInterval(refresh,intervalMs);document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
  document.addEventListener('close',refresh,true);window.addEventListener('focus',refresh);window.addEventListener('pagehide',()=>{stopped=true;clearInterval(timer);});window.addEventListener('pageshow',event=>{if(event.persisted){stopped=false;timer=setInterval(refresh,intervalMs);refresh();}});window.addEventListener('online',refresh);
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();
