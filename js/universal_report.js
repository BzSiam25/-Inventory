(() => {
    'use strict';

    const form = document.getElementById('urFilterForm');
    const presetInput = document.getElementById('urPresetInput');
    const orientationSelect = document.getElementById('urOrientation');
    const pageRule = document.getElementById('urPageRule');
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
            if (countMeta && !countMeta.dataset.moduleLocked) {
                const orient = orientationSelect?.value === 'portrait' ? 'Portrait' : 'Landscape';
                const parts = countMeta.textContent.split('·');
                if (parts.length) {
                    countMeta.textContent = `${parts[0].trim()} · A4 ${orient}`;
                }
            }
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
        if (noSecMsg) noSecMsg.hidden = checked.length > 0;

        if (countMeta) {
            const orient = orientationSelect?.value === 'portrait' ? 'Portrait' : 'Landscape';
            countMeta.textContent = `${checked.length} section${checked.length === 1 ? '' : 's'} · A4 ${orient}`;
        }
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

    // Live print orientation update
    if (orientationSelect && pageRule) {
        orientationSelect.addEventListener('change', () => {
            const orient = orientationSelect.value === 'portrait' ? 'portrait' : 'landscape';
            pageRule.textContent = `@page { size: A4 ${orient}; margin: 0 !important; }`;
            syncDynamicSections();
        });
    }

    // Live signature block toggle
    if (sigToggle && sigBlock) {
        sigToggle.addEventListener('change', () => {
            sigBlock.hidden = !sigToggle.checked;
        });
    }

    // Print / Save as PDF
    printBtn?.addEventListener('click', () => {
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
    form.querySelectorAll('[data-move]').forEach(button => button.onclick = () => {
        const field = button.parentElement;
        if (button.dataset.move==='1') field.nextElementSibling?.after(field);
        else field.previousElementSibling?.before(field);
        button.focus();
    });
    form.addEventListener('submit',event=>{
        for (const name of ['sections','columns']) {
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
                    const text = cell.innerText.trim();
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
