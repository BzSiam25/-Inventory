(() => {
    'use strict';

    const form = document.getElementById('urFilterForm');
    const presetInput = document.getElementById('urPresetInput');
    const orientationSelect = document.getElementById('urOrientation');
    const paperSizeSelect = document.getElementById('urPaperSize');
    const pageRule = document.getElementById('urPageRule');
    const pageSetupDialog = document.getElementById('urPageSetupDialog');
    const pageSetupPreview = document.getElementById('urPageSetupPreview');
    const pageSetupPreviewContent = pageSetupPreview?.querySelector('.ur-page-setup-preview-content');
    const pageSetupSummary = document.getElementById('urPageSetupSummary');
    const marginInputs = Object.fromEntries(['top','right','bottom','left'].map(edge => [edge,document.getElementById('urMargin'+edge[0].toUpperCase()+edge.slice(1))]));
    const sigToggle = document.getElementById('urSignaturesToggle');
    const sigBlock = document.getElementById('urSignaturesBlock');
    const printBtn = document.getElementById('urPrintBtn');
    const excelBtn = document.getElementById('urExcelBtn');
    const titleInput = document.getElementById('urTitleInput');
    const sheetTitleEl = document.querySelector('.ur-sheet-header h2');
    const countMeta = document.getElementById('urSectionCountMeta');
    const noSecMsg = document.getElementById('urNoSectionsMsg');
    const selectAllBtn = document.getElementById('urSelectAllBtn');
    const clearAllBtn = document.getElementById('urClearAllBtn');

    const paperDimensions = {
        A4: [210,297], A3: [297,420], Letter: [215.9,279.4], Legal: [215.9,355.6]
    };
    function setupValues() {
        return {
            size: paperSizeSelect?.value || 'A4',
            orientation: orientationSelect?.value || 'landscape',
            margins: Object.fromEntries(Object.entries(marginInputs).map(([edge,input])=>[edge,Math.max(0,Math.min(5,Number(input?.value)||0))]))
        };
    }
    function updatePageSetup() {
        if (!paperSizeSelect || !orientationSelect) return;
        const setup = setupValues();
        const base = paperDimensions[setup.size] || paperDimensions.A4;
        const [width,height] = setup.orientation === 'portrait' ? base : [base[1],base[0]];
        const sizeName = ({Letter:'letter',Legal:'legal'})[setup.size] || setup.size;
        const margin = edge => `${setup.margins[edge]}cm`;
        if (pageRule) pageRule.textContent = `@page { size: ${sizeName} ${setup.orientation}; margin: 0 !important; }`;
        const reportSheet = document.getElementById('universalReportSheet');
        for (const edge of ['top','right','bottom','left']) reportSheet?.style.setProperty(`--ur-margin-${edge}`,margin(edge));
        if (pageSetupPreview) pageSetupPreview.style.aspectRatio = `${width} / ${height}`;
        if (pageSetupPreviewContent) pageSetupPreviewContent.style.inset = `${setup.margins.top/height*100}% ${setup.margins.right/width*100}% ${setup.margins.bottom/height*100}% ${setup.margins.left/width*100}%`;
        if (pageSetupSummary) pageSetupSummary.textContent = `${setup.size} · ${setup.orientation[0].toUpperCase()+setup.orientation.slice(1)} · Top ${setup.margins.top} cm · Right ${setup.margins.right} cm · Bottom ${setup.margins.bottom} cm · Left ${setup.margins.left} cm`;
    }
    function setPageSetup(setup) {
        if (!setup) return;
        paperSizeSelect.value = setup.size;
        orientationSelect.value = setup.orientation;
        for (const [edge,value] of Object.entries(setup.margins)) marginInputs[edge].value = value;
        updatePageSetup();
    }
    let savedPageSetup = null;
    const openPageSetup = document.getElementById('urOpenPageSetup');
    const closePageSetup = restore => {
        if (restore) setPageSetup(savedPageSetup);
        pageSetupDialog?.close();
    };
    openPageSetup?.addEventListener('click',()=>{
        savedPageSetup = setupValues();
        updatePageSetup();
        pageSetupDialog?.showModal();
    });
    for (const control of [paperSizeSelect,orientationSelect,...Object.values(marginInputs)]) {
        control?.addEventListener('input',updatePageSetup);
        control?.addEventListener('change',updatePageSetup);
    }
    document.getElementById('urApplyPageSetup')?.addEventListener('click',()=>closePageSetup(false));
    document.getElementById('urCancelPageSetup')?.addEventListener('click',()=>closePageSetup(true));
    document.getElementById('urClosePageSetup')?.addEventListener('click',()=>closePageSetup(true));
    pageSetupDialog?.addEventListener('cancel',event=>{
        event.preventDefault();
        closePageSetup(true);
    });
    updatePageSetup();

    function setupAssetColumns() {
        const panel = document.getElementById('assetColumns');
        if (!panel) return () => {};
        const grid = panel.querySelector('.rc-fields-grid');
        const section = document.querySelector('[data-section="asset_list"]');
        const table = section.querySelector('table');
        const {labels,extra} = JSON.parse(document.getElementById('columnData').textContent);
        const inputs = () => [...grid.querySelectorAll('input')];
        const selected = () => inputs().filter(box=>box.checked).map(box=>box.value);
        const original = selected();
        const rows = table ? [...table.tBodies[0].rows].map((tr,i)=>{
            const values = extra[i];
            original.forEach((key,index)=>values[key]=tr.cells[index].textContent);
            return values;
        }) : [];
        function render() {
            panel.hidden = section.hidden;
            const keys = selected();
            const empty = !panel.hidden && !keys.length;
            for (const button of [excelBtn,printBtn,document.getElementById('urCsv')]) button.disabled = empty;
            if (panel.hidden) return;
            document.getElementById('columnCount').textContent = keys.length+' of '+inputs().length+' selected';
            if (empty) document.getElementById('columnCount').textContent = 'Select at least one column to show the register.';
            if (!table) return;
            table.hidden = empty;
            if (empty) return;
            const fill = (tr,values,tag) => tr.replaceChildren(...keys.map(key=>{
                const cell = document.createElement(tag);
                cell.textContent = values[key] === '' ? '—' : values[key];
                return cell;
            }));
            fill(table.tHead.rows[0],labels,'th');
            [...table.tBodies[0].rows].forEach((tr,i)=>fill(tr,rows[i],'td'));
        }
        grid.addEventListener('change',render);
        for (const [id,state] of [['columnsAll',true],['columnsNone',false]]) {
            document.getElementById(id).onclick = ()=>{
                inputs().forEach(box=>box.checked=state);
                render();
            };
        }
        function move(source,target) {
            if (!target || source===target) return;
            if (source.compareDocumentPosition(target) & Node.DOCUMENT_POSITION_FOLLOWING) target.after(source);
            else target.before(source);
            source.querySelector('button').focus({preventScroll:true});
            render();
        }
        // Pointer capture keeps the handle active while crossing labels or grid rows.
        for (const grip of grid.querySelectorAll('.rc-grip')) {
            const source = grip.parentElement;
            let target;
            grip.onkeydown = event=>{
                if (!['ArrowLeft','ArrowRight','ArrowUp','ArrowDown'].includes(event.key)) return;
                event.preventDefault();
                const width = getComputedStyle(grid).gridTemplateColumns.split(' ').length;
                const step = {ArrowLeft:-1,ArrowRight:1,ArrowUp:-width,ArrowDown:width}[event.key];
                move(source,grid.children[[...grid.children].indexOf(source)+step]);
            };
            grip.onpointerdown = event=>{
                if (event.button!==0 || !event.isPrimary) return;
                grip.setPointerCapture(event.pointerId);
                source.classList.add('rc-dragging');
            };
            grip.onpointermove = event=>{
                if (!grip.hasPointerCapture(event.pointerId)) return;
                target?.classList.remove('rc-drop');
                target = document.elementFromPoint(event.clientX,event.clientY)?.closest('[data-column]');
                if (!target || !grid.contains(target)) target = null;
                if (target!==source) target?.classList.add('rc-drop');
            };
            grip.onlostpointercapture = ()=>{
                source.classList.remove('rc-dragging');
                target?.classList.remove('rc-drop');
                target = null;
            };
            grip.onpointerup = event=>{
                if (!grip.hasPointerCapture(event.pointerId)) return;
                const destination = target;
                grip.onlostpointercapture();
                move(source,destination);
            };
        }
        render();
        return render;
    }
    const syncColumns = setupAssetColumns();

    function syncDynamicSections() {
        const checkboxes = form?.querySelectorAll('input[name="sections[]"]') || [];
        if (!checkboxes.length) {
            let visibleIdx = 0;
            document.querySelectorAll('.ur-sheet .ur-section[data-section]').forEach((sec) => {
                if (!sec.hidden) {
                    visibleIdx++;
                    const h3 = sec.querySelector('h3');
                    const span = h3?.querySelector('span');
                    const base = h3?.dataset.baseTitle;
                    if (span && base) {
                        const small = span.querySelector('small');
                        const smallHtml = small ? ' ' + small.outerHTML : '';
                        span.innerHTML = `${visibleIdx}. ${base}${smallHtml}`;
                    }
                }
            });

            return;
        }
        const checked = [];
        checkboxes.forEach((cb) => {
            if (cb.checked) checked.push(cb.value);
            cb.closest('.ur-check-pill')?.classList.toggle('is-checked', cb.checked);
        });
        const set = new Set(checked);
        let visibleIdx = 0;
        document.querySelectorAll('.ur-sheet .ur-section[data-section]').forEach((sec) => {
            const key = sec.dataset.section;
            const show = set.has(key);
            sec.hidden = !show;
            if (show) {
                visibleIdx++;
                const h3 = sec.querySelector('h3');
                const span = h3?.querySelector('span');
                const base = h3?.dataset.baseTitle;
                if (span && base) {
                    const small = span.querySelector('small');
                    const smallHtml = small ? ' ' + small.outerHTML : '';
                    span.innerHTML = `${visibleIdx}. ${base}${smallHtml}`;
                }
            }
        });
        syncColumns();
        if (noSecMsg) noSecMsg.hidden = checked.length > 0;

        if (countMeta) countMeta.textContent = checked.length + ' selected';
    }

    // 1-click Presets
    document.querySelectorAll('[data-preset]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const sections = (btn.dataset.sections || '').split(',').filter(Boolean);
            const set = new Set(sections);
            form.querySelectorAll('input[name="sections[]"]').forEach((cb) => {
                cb.checked = set.has(cb.value);
            });
            if (presetInput) presetInput.value = btn.dataset.preset || '';
            document.querySelectorAll('[data-preset]').forEach((b) => b.classList.toggle('active', b === btn));
            syncDynamicSections();
        });
    });

    // Live toggle when user checks/unchecks a section checkbox
    form?.querySelectorAll('input[name="sections[]"]').forEach((cb) => {
        cb.addEventListener('change', () => {
            if (presetInput) presetInput.value = '';
            document.querySelectorAll('[data-preset]').forEach((b) => b.classList.remove('active'));
            syncDynamicSections();
        });
    });

    // Direct remove (×) button inside each section header
    document.querySelectorAll('[data-remove-section]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const key = btn.dataset.removeSection;
            const cb = form?.querySelector(`input[name="sections[]"][value="${key}"]`);
            if (cb) {
                cb.checked = false;
                cb.dispatchEvent(new Event('change'));
            }
        });
    });

    selectAllBtn?.addEventListener('click', () => {
        form?.querySelectorAll('input[name="sections[]"]').forEach((cb) => { cb.checked = true; });
        if (presetInput) presetInput.value = '';
        document.querySelectorAll('[data-preset]').forEach((b) => b.classList.remove('active'));
        syncDynamicSections();
    });

    clearAllBtn?.addEventListener('click', () => {
        form?.querySelectorAll('input[name="sections[]"]').forEach((cb) => { cb.checked = false; });
        if (presetInput) presetInput.value = '';
        document.querySelectorAll('[data-preset]').forEach((b) => b.classList.remove('active'));
        syncDynamicSections();
    });

    titleInput?.addEventListener('input', () => {
        if (sheetTitleEl) {
            sheetTitleEl.textContent = titleInput.value.trim() || titleInput.dataset.defaultTitle || 'IT Asset Report';
        }
    });

    syncDynamicSections();

    // Live signature block toggle
    if (sigToggle && sigBlock) {
        sigToggle.addEventListener('change', () => {
            sigBlock.hidden = !sigToggle.checked;
        });
    }

    // Print / Save as PDF
    printBtn?.addEventListener('click', () => {
        updatePageSetup();
        window.print();
    });

    document.getElementById('reportType').onchange = event => location.assign(event.target.value);
    document.getElementById('rcDates')?.addEventListener('change', event => {
        const choice = event.target.value;
        if (!choice) return;
        const parts = new Intl.DateTimeFormat('en-CA', {
            timeZone:'Asia/Dhaka', year:'numeric', month:'2-digit', day:'2-digit'
        }).formatToParts(new Date());
        const part = name => Number(parts.find(p=>p.type===name).value);
        const start = new Date(Date.UTC(part('year'),part('month')-1,part('day')));
        const end = new Date(start);
        if (choice==='yesterday') {
            end.setUTCDate(start.getUTCDate()-1);
            start.setTime(end.getTime());
        }
        if (choice==='week') start.setUTCDate(start.getUTCDate()-(start.getUTCDay()+6)%7);
        if (choice==='month') start.setUTCDate(1);
        if (choice==='year') start.setUTCMonth(0,1);
        if (choice==='last') {
            end.setUTCDate(0);
            start.setUTCMonth(start.getUTCMonth()-1,1);
        }
        form.elements.since.value = choice==='all' ? '' : start.toISOString().slice(0,10);
        form.elements.until.value = choice==='all' ? '' : end.toISOString().slice(0,10);
    });
    form.addEventListener('submit',event=>{
        for (const name of ['sections','columns']) {
            if (name==='columns' && document.getElementById('assetColumns')?.hidden) continue;
            const boxes = [...form.querySelectorAll('input[name="'+name+'[]"]')];
            if (boxes.length && !boxes.some(box=>box.checked)) {
                event.preventDefault();
                alert('Select at least one '+(name==='columns'?'asset column':'section')+'.');
                return;
            }
        }
    });

    // Build both exports from the generated preview, including its column order.
    function sheets() {
        const result = [];
        for (const section of document.querySelectorAll('.ur-sheet [data-section]:not([hidden])')) {
            const rows = [...section.querySelectorAll('table tr')].map(tr =>
                [...tr.cells].flatMap(cell => {
                    const text = (cell.matches('th') ? cell.textContent : cell.innerText).trim();
                    const number = text.replace(/[৳,\s]/g,'');
                    const value = cell.matches('td.num') && /^-?\d+(\.\d+)?$/.test(number) ? Number(number) : text;
                    return [value, ...Array(cell.colSpan-1).fill('')];
                }));
            for (const card of section.querySelectorAll('.ur-kpi')) {
                rows.push([...card.children].map(n=>n.innerText.trim()));
            }
            if (rows.length) result.push([section.querySelector('h3').dataset.baseTitle,rows]);
        }
        if (!result.length) alert('No matching records to export.');
        return result;
    }
    excelBtn.onclick = () => {
        if (!window.XLSX) return alert('Excel export unavailable.');
        const book = XLSX.utils.book_new();
        for (const [label,rows] of sheets()) {
            const sheet = XLSX.utils.aoa_to_sheet(rows);
            sheet['!cols'] = rows[0].map(()=>({wch:22}));
            XLSX.utils.book_append_sheet(book,sheet,label.replace(/[\\/:?*[\]]/g,'-').slice(0,31));
        }
        if (book.SheetNames.length) XLSX.writeFile(book,'Purbani_Report.xlsx');
    };
    document.getElementById('urCsv').onclick = () => {
        const groups = sheets();
        if (!groups.length) return;
        const rows = groups.length===1 ? groups[0][1] : groups.flatMap(([name,data])=>[[name],...data,[]]);
        const quote = value => {
            let text = String(value);
            if (typeof value==='string' && /^\s*[=+@-]/.test(text)) text = "'" + text;
            return '"' + text.replaceAll('"','""') + '"';
        };
        const csv = rows.map(row=>row.map(quote).join(',')).join('\r\n');
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob(['\ufeff',csv],{type:'text/csv;charset=utf-8'}));
        link.download = 'Purbani_Report.csv';
        link.click();
        setTimeout(()=>URL.revokeObjectURL(link.href),1000);
    };
})();
