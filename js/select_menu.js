// Keep the native control as the source of truth, including dynamically loaded options.
(() => {
    let current;
    const eligible = el => el instanceof HTMLSelectElement && !el.multiple && el.size <= 1 &&
        !el.matches(':disabled,[data-combo-init],#stock_in_item_selector') && el.getClientRects().length;

    function open(select) {
        current?.close();
        const menu = document.createElement('div');
        menu.className = 'inv-menu';
        menu.innerHTML = '<header><input type="search" role="combobox" aria-label="Search options" aria-expanded="true" aria-controls="inv-options" placeholder="Search..." autocomplete="off"></header><div role="listbox" id="inv-options"></div>';
        const search = menu.querySelector('input');
        const list = menu.lastElementChild;
        const rect = select.getBoundingClientRect();
        const width = Math.min(Math.max(210, rect.width), innerWidth - 16);
        const above = innerHeight - rect.bottom < 230 && rect.top > innerHeight - rect.bottom;
        menu.style.width = width + 'px';
        menu.style.left = Math.max(8, Math.min(rect.left, innerWidth - width - 8)) + 'px';
        menu.style[above ? 'bottom' : 'top'] = (above ? innerHeight - rect.top : rect.bottom) + 4 + 'px';
        menu.style.maxHeight = Math.max(80, (above ? rect.top : innerHeight - rect.bottom) - 12) + 'px';
        if (menu.showPopover) menu.popover = 'manual';
        (select.closest('dialog,.modal,.offcanvas') || document.body).append(menu);
        menu.showPopover?.();
        select.setAttribute('aria-expanded', 'true');
        let items, cursor;
        function close(restore = false) {
            if (current?.menu !== menu) return;
            current = null;
            menu.remove();
            select.removeAttribute('aria-expanded');
            if (restore) select.focus({preventScroll:true});
        }
        current = {menu, select, close};
        function choose(option) {
            if (!eligible(select) || option.closest('select') !== select || option.matches(':disabled')) return close();
            const changed = option.index !== select.selectedIndex;
            select.selectedIndex = option.index;
            close(true);
            if (changed) {
                select.dispatchEvent(new Event('input', {bubbles:true}));
                select.dispatchEvent(new Event('change', {bubbles:true}));
            }
        }
        function highlight(i) {
            items[cursor]?.classList.remove('highlight');
            cursor = i;
            const item = items[i];
            if (!item) return search.removeAttribute('aria-activedescendant');
            item.classList.add('highlight');
            search.setAttribute('aria-activedescendant', item.id);
            item.scrollIntoView({block:'nearest'});
        }
        function render() {
            list.replaceChildren();
            items = [];
            cursor = -1;
            let group;
            const query = search.value.trim().toLowerCase();
            for (const opt of select.options) {
                if (opt.closest('[hidden]') || opt.style.display === 'none' || !opt.label.toLowerCase().includes(query)) continue;
                if (opt.parentElement !== group) {
                    group = opt.parentElement;
                    if (group.label) list.appendChild(document.createElement('strong')).textContent = group.label;
                }
                const row = document.createElement('div');
                row.id = 'inv-option-' + opt.index;
                row.setAttribute('role','option');
                row.setAttribute('aria-selected', String(opt.selected));
                row.textContent = opt.label;
                if (opt.matches(':disabled')) row.setAttribute('aria-disabled','true');
                else {
                    items.push(row);
                    row.onclick = () => choose(opt);
                }
                list.append(row);
            }
            if (!list.childElementCount) list.textContent = 'No match found';
            highlight(query ? 0 : items.findIndex(row => row.getAttribute('aria-selected') === 'true'));
        }
        menu.onmousedown = e => { if (list.contains(e.target)) e.preventDefault(); };
        search.oninput = render;
        search.onkeydown = e => {
            if (e.isComposing) return;
            if (e.key === 'Tab') return close(true);
            if (!['Enter','Escape','ArrowUp','ArrowDown'].includes(e.key)) return;
            e.preventDefault();
            e.stopPropagation();
            if (e.key === 'Escape') close(true);
            else if (e.key === 'Enter') items[cursor]?.click();
            else if (items.length) highlight(e.key === 'ArrowDown' ? (cursor+1)%items.length : cursor<=0 ? items.length-1 : cursor-1);
        };
        search.focus({preventScroll:true});
        render();
    }
    document.addEventListener('mousedown', e => {
        if (e.button !== 0 || !eligible(e.target)) return;
        e.preventDefault();
        if (current?.select === e.target) current.close(true);
        else open(e.target);
    }, true);
    document.addEventListener('keydown', e => {
        if (eligible(e.target) && ['Enter',' ','ArrowDown','ArrowUp','F4'].includes(e.key)) {
            e.preventDefault();
            open(e.target);
        }
    }, true);
    function dismiss(e) {
        if (current && e.target !== current.select && !current.menu.contains(e.target)) current.close();
    }
    document.addEventListener('pointerdown', dismiss, true);
    document.addEventListener('focusin', dismiss);
    document.addEventListener('scroll', dismiss, true);
    window.addEventListener('resize', () => current?.close());
})();
