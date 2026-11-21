(() => {
    const workspace=document.querySelector('.dashboard-workspace');
    const header=workspace?.querySelector('.dashboard-header');
    if(!header)return;
    const update=()=>workspace.style.setProperty('--dashboard-header-height',Math.ceil(header.getBoundingClientRect().height)+'px');
    update();
    if('ResizeObserver' in window)new ResizeObserver(update).observe(header);
    else window.addEventListener('resize',update);
})();
