(() => {
    const layout=document.querySelector('.journey-detail-layout');
    if(!layout)return;
    const custody=layout.querySelector('.journey-sidebar>.card-custom');
    const history=layout.querySelector('.journey-history');
    const specs=document.querySelector('.journey-specifications');
    if(!custody||!history||!specs)return;
    const documents=layout.querySelector('.journey-sidebar>.card-custom:not(:first-child)');
    const workspace=document.createElement('section');workspace.className='journey-tab-workspace';
    const nav=document.createElement('div');nav.className='journey-tabs no-print';nav.setAttribute('role','tablist');nav.setAttribute('aria-label','Asset information');
    layout.before(workspace);workspace.append(nav);
    const buttons=[],panels=[];
    const definitions=[['journey','Journey','fa-route'],['details','Asset Details','fa-laptop'],['documents','Documents','fa-paperclip']];
    for(const [key,title,icon] of definitions){
        const button=document.createElement('button');button.type='button';button.id='journey-tab-'+key;button.setAttribute('role','tab');button.setAttribute('aria-controls','journey-panel-'+key);
        const glyph=document.createElement('i');glyph.className='fas '+icon;glyph.setAttribute('aria-hidden','true');button.append(glyph,document.createTextNode(title));
        const panel=document.createElement('section');panel.id='journey-panel-'+key;panel.className='journey-tab-panel';panel.setAttribute('role','tabpanel');panel.setAttribute('aria-labelledby',button.id);panel.tabIndex=0;
        nav.append(button);workspace.append(panel);buttons.push(button);panels.push(panel);
    }
    panels[0].append(history);panels[1].classList.add('journey-information-grid');panels[1].append(custody,specs);
    if(documents)panels[2].append(documents);
    else{const empty=document.createElement('div');empty.className='journey-documents-empty';const heading=document.createElement('h2');heading.textContent='No procurement documents attached';const text=document.createElement('p');text.textContent='Documents linked to this asset will appear here. Documents attached to individual events are available in Journey.';empty.append(heading,text);panels[2].append(empty);}
    layout.remove();
    function activate(index,focus=false){buttons.forEach((button,i)=>{button.setAttribute('aria-selected',String(i===index));button.tabIndex=i===index?0:-1;panels[i].hidden=i!==index;});if(focus)buttons[index].focus();}
    buttons.forEach((button,i)=>{button.addEventListener('click',()=>activate(i));button.addEventListener('keydown',event=>{let next;if(event.key==='ArrowRight')next=(i+1)%buttons.length;else if(event.key==='ArrowLeft')next=(i+buttons.length-1)%buttons.length;else if(event.key==='Home')next=0;else if(event.key==='End')next=buttons.length-1;else return;event.preventDefault();activate(next,true);});});
    activate(0);
})();
