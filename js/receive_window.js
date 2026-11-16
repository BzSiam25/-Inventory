/* Native receiving window: eight resize handles, header dragging and maximize/restore. */
(()=>{
 function init(){
  const dialog=document.getElementById('receiveDialog');if(!dialog)return;
  const header=dialog.querySelector('.due-dialog-header'),maximize=dialog.querySelector('.receive-maximize');
  let gesture=null,restore=null,hasCustomSize=false;
  const bounds=()=>({width:document.documentElement.clientWidth,height:window.innerHeight});
  function fit(rect){const view=bounds(),gap=8,minWidth=Math.min(560,view.width-2*gap),minHeight=Math.min(400,view.height-2*gap);const width=Math.max(minWidth,Math.min(rect.width,view.width-2*gap)),height=Math.max(minHeight,Math.min(rect.height,view.height-2*gap));return{width,height,left:Math.max(gap,Math.min(rect.left,view.width-gap-width)),top:Math.max(gap,Math.min(rect.top,view.height-gap-height))};}
  function apply(rect){const value=fit(rect);Object.assign(dialog.style,{position:'fixed',margin:'0',inset:'auto',left:value.left+'px',top:value.top+'px',width:value.width+'px',height:value.height+'px'});hasCustomSize=true;return value;}
  function resize(rect,edge,dx,dy){const view=bounds(),minWidth=Math.min(560,view.width-16),minHeight=Math.min(400,view.height-16);let left=rect.left,top=rect.top,right=rect.right,bottom=rect.bottom;
   if(edge.includes('e'))right=Math.min(view.width-8,Math.max(left+minWidth,right+dx));
   if(edge.includes('s'))bottom=Math.min(view.height-8,Math.max(top+minHeight,bottom+dy));
   if(edge.includes('w'))left=Math.max(8,Math.min(right-minWidth,left+dx));
   if(edge.includes('n'))top=Math.max(8,Math.min(bottom-minHeight,top+dy));
   return apply({left,top,width:right-left,height:bottom-top});
  }
  function start(event,edge){if(event.button!==0||!dialog.open)return;event.preventDefault();restore=null;maximize?.setAttribute('aria-label','Maximize popup');gesture={id:event.pointerId,edge,x:event.clientX,y:event.clientY,rect:dialog.getBoundingClientRect()};apply(gesture.rect);event.currentTarget.setPointerCapture(event.pointerId);dialog.classList.add('is-window-adjusting');}
  for(const edge of ['n','e','s','w','ne','nw','se','sw']){const handle=document.createElement('div');handle.className='receive-window-grip grip-'+edge;handle.dataset.resizeEdge=edge;handle.tabIndex=0;handle.setAttribute('role','button');handle.setAttribute('aria-label','Resize popup '+({n:'top',e:'right',s:'bottom',w:'left',ne:'top right',nw:'top left',se:'bottom right',sw:'bottom left'}[edge]));handle.title='Drag to resize';handle.addEventListener('pointerdown',event=>start(event,edge));handle.addEventListener('keydown',event=>{if(!['ArrowLeft','ArrowRight','ArrowUp','ArrowDown'].includes(event.key))return;event.preventDefault();const amount=event.shiftKey?40:10;resize(dialog.getBoundingClientRect(),edge,event.key==='ArrowLeft'?-amount:event.key==='ArrowRight'?amount:0,event.key==='ArrowUp'?-amount:event.key==='ArrowDown'?amount:0);});dialog.append(handle);}
  header.addEventListener('pointerdown',event=>{if(event.target.closest('button,a,input'))return;start(event,'move');});
  dialog.addEventListener('pointermove',event=>{if(!gesture||event.pointerId!==gesture.id)return;const dx=event.clientX-gesture.x,dy=event.clientY-gesture.y;if(gesture.edge==='move')apply({left:gesture.rect.left+dx,top:gesture.rect.top+dy,width:gesture.rect.width,height:gesture.rect.height});else resize(gesture.rect,gesture.edge,dx,dy);});
  const stop=()=>{gesture=null;dialog.classList.remove('is-window-adjusting');};dialog.addEventListener('pointerup',stop);dialog.addEventListener('pointercancel',stop);dialog.addEventListener('lostpointercapture',stop);dialog.addEventListener('close',stop);
  maximize?.addEventListener('click',()=>{if(restore){apply(restore);restore=null;maximize.setAttribute('aria-label','Maximize popup');}else{const r=dialog.getBoundingClientRect();restore={left:r.left,top:r.top,width:r.width,height:r.height};const view=bounds();apply({left:8,top:8,width:view.width-16,height:view.height-16});maximize.setAttribute('aria-label','Restore popup size');}});
  header.addEventListener('dblclick',event=>{if(!event.target.closest('button'))maximize?.click();});
  window.addEventListener('resize',()=>{if(dialog.open&&hasCustomSize)apply(dialog.getBoundingClientRect());});
  new MutationObserver(()=>{if(dialog.open&&hasCustomSize)apply(dialog.getBoundingClientRect());}).observe(dialog,{attributes:true,attributeFilter:['open']});
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();
