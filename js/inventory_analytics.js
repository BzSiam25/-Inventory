(() => {
    const el = id => document.getElementById(id);
    const node = (tag, text = '') => {
        const n = document.createElement(tag);
        n.textContent = text;
        return n;
    };
    const tipEl = node('div');
    tipEl.className = 'ia-hover-tip';
    document.body.append(tipEl);
    function showTip(e, label, valueText, color, subText = '') {
        tipEl.replaceChildren();
        const row = node('div');
        row.className = 'tip-row';
        if (color) {
            const dot = node('span');
            dot.className = 'tip-dot';
            dot.style.background = color;
            row.append(dot);
        }
        row.append(node('span', label + ': ' + valueText));
        tipEl.append(row);
        if (subText) {
            const sub = node('div', subText);
            sub.className = 'tip-sub';
            tipEl.append(sub);
        }
        tipEl.style.display = 'block';
        const pad = 12;
        const left = Math.min(e.clientX + 14, window.innerWidth - tipEl.offsetWidth - pad);
        const top = Math.max(pad, e.clientY - tipEl.offsetHeight - 10);
        tipEl.style.left = Math.max(pad, left) + 'px';
        tipEl.style.top = top + 'px';
    }
    const hideTip = () => { tipEl.style.display = 'none'; };
    function bindTip(target, getInfo) {
        target.addEventListener('mousemove', e => {
            const info = getInfo(e);
            if (!info) { hideTip(); return; }
            showTip(e, info.label, info.value, info.color, info.sub);
        });
        target.addEventListener('mouseleave', hideTip);
    }
    const statuses = ['Assigned', 'New stock', 'Old stock', 'Under repair', 'Scrap', 'Unassigned'];
    const palette = ['#157d69','#275bc3','#7962c7','#c78016','#c94d59','#69809c'];
    const sum = rows => rows.reduce((n,r) => n + r.qty, 0);
    const count = n => n.toLocaleString('en-US');
    let data, filtered, pending = false, detail;
    function table(id, records) {
        const table = el(id);
        table.replaceChildren();
        records.forEach((cells,i) => {
            const tr = table.insertRow();
            cells.forEach(value => tr.append(node(i ? 'td' : 'th',value)));
        });
    }
    function list(label,key,value) {
        detail = [label,key,value];
        const rows = filtered.filter(r => !key || r[key] === value);
        el('listTitle').textContent = label + ' · ' + count(sum(rows));
        table('units', [['Office','Category','Product','Asset tag','Status','Units'],
            ...rows.map(r => [r.office,r.category,r.product || '—',r.tag || '—',r.status,r.qty])]);
        if (!el('products').open) el('products').showModal();
    }
    function group(rows,key) {
        const totals = new Map();
        for (const r of rows) totals.set(r[key], (totals.get(r[key]) || 0) + r.qty);
        return [...totals].sort((a,b) => b[1] - a[1]);
    }
    function bars(id,rows,key,color,interactive = true) {
        const host = el(id);
        host.replaceChildren();
        const groups = group(rows,key);
        const total = sum(rows);
        if (!groups.length) host.append(node('p','No products in this selection.'));
        for (const [value,n] of groups) {
            const label = key === 'office' ? data.offices[value] : value || 'Unspecified';
            const btn = node(interactive ? 'button' : 'div');
            btn.className = 'bar';
            const track = node('span'), fill = node('i');
            fill.style.background = color;
            fill.style.width = 100 * n / groups[0][1] + '%';
            track.append(fill);
            btn.append(node('span',label),track,node('b',count(n)));
            const pct = total ? (n / total * 100).toFixed(1) + '%' : '0%';
            btn.title = label + ' · ' + count(n) + ' (' + pct + ')';
            bindTip(btn, () => ({ label, value: count(n) + ' (' + pct + ')', color, sub: interactive ? 'Click to view items' : '' }));
            if (interactive) btn.onclick = () => list(label,key,value);
            host.append(btn);
        }
    }
    function options(id,values,label) {
        const select = el(id), previous = select.value;
        select.replaceChildren(new Option(label,''), ...values.map(([k,v]) => new Option(v,k)));
        if (values.some(([k]) => k === previous)) select.value = previous;
    }
    function render() {
        const office = el('office').value;
        const rows = data.rows.filter(r => !office || r.office === office);
        const choices = (key, extra) => [...new Set([...rows.map(r=>r[key]), ...extra].filter(Boolean))]
            .sort((a,b)=>a.localeCompare(b)).map(v=>[v,v]);
        const departments = data.activity.people.filter(r => (!office || r.office === office) && r.department !== 'Unspecified')
            .map(r => r.department);
        options('category',choices('category',data.categories || []),'All categories');
        options('department',choices('department',departments),'All departments');
        filtered = rows.filter(r => ['category','department'].every(k => !el(k).value || el(k).value === r[k]));
        const total = sum(filtered);
        const totals = new Map(group(filtered,'status'));
        const visible = statuses.filter(s => s !== 'Unassigned' || totals.has(s));
        const metrics = el('metrics'), legend = node('div'), ring = node('div',count(total));
        metrics.replaceChildren();
        const stops = [];
        const segments = [];
        let start = 0;
        for (const [i,label] of ['Total products',...visible].entries()) {
            const color = i ? palette[i-1] : '#193658';
            const n = i ? totals.get(label) || 0 : total;
            const pct = total ? (n / total * 100).toFixed(1) + '%' : '0%';
            const btn = node('button');
            btn.style.setProperty('--accent',color);
            btn.append(node('span',label),node('strong',count(n)));
            btn.onclick = () => list(label,i ? 'status' : '',label);
            bindTip(btn, () => ({ label, value: count(n) + (i ? ' (' + pct + ')' : ''), color, sub: 'Click to view items' }));
            metrics.append(btn);
            if (!i) continue;
            const end = start + (total ? n / total * 100 : 0);
            stops.push(color + ' ' + start + '% ' + end + '%');
            segments.push({ label, n, pct, color, startDeg: start * 3.6, endDeg: end * 3.6 });
            const link = node('button',label);
            link.style.setProperty('--accent',color);
            link.append(node('b',count(n)));
            link.onclick = btn.onclick;
            bindTip(link, () => ({ label, value: count(n) + ' (' + pct + ')', color, sub: 'Click to view items' }));
            legend.append(link);
            start = end;
        }
        ring.className = 'ring';
        ring.style.cursor = total ? 'pointer' : 'default';
        ring.style.background = total ? 'conic-gradient(' + stops.join(',') + ')' : '#e5edf6';
        function findRingSegment(e) {
            if (!total) return null;
            const rect = ring.getBoundingClientRect();
            const cx = rect.left + rect.width / 2;
            const cy = rect.top + rect.height / 2;
            const dx = e.clientX - cx;
            const dy = e.clientY - cy;
            const dist = Math.hypot(dx, dy);
            const outer = rect.width / 2;
            const inner = outer * 0.56;
            if (dist < inner || dist > outer) return null;
            const deg = (Math.atan2(dx, -dy) * 180 / Math.PI + 360) % 360;
            return segments.find(s => s.n > 0 && deg >= s.startDeg && deg <= s.endDeg) || null;
        }
        bindTip(ring, e => {
            const seg = findRingSegment(e);
            if (!seg) return { label: 'Total products', value: count(total), color: '#193454', sub: 'Hover a colored slice for breakdown' };
            return { label: seg.label, value: count(seg.n) + ' (' + seg.pct + ')', color: seg.color, sub: 'Click to view ' + seg.label + ' items' };
        });
        ring.onclick = e => {
            const seg = findRingSegment(e);
            if (seg) list(seg.label, 'status', seg.label);
        };
        el('distribution').replaceChildren(ring,legend);
        bars('offices',filtered,'office','#3265c7');
        bars('categories',filtered,'category','#147d73');
        const assigned = filtered.filter(r=>r.status === 'Assigned');
        el('assignments').textContent = ['Employee','Department'].map(k => k+' · '+count(sum(assigned.filter(r=>r.assignment===k)))).join('     ');
        bars('departments',assigned,'department','#7962c7');
        const offices = Object.entries(data.offices).filter(([code])=>!office || code === office);
        table('summary',[['Office',...visible,'Total'],...offices.map(([code,name])=>{
            const subset = filtered.filter(r=>r.office===code);
            const counts = new Map(group(subset,'status'));
            return [name,...visible.map(s=>counts.get(s)||0),sum(subset)];
        })]);
        if (el('products').open) list(...detail);
        renderActivity();
    }
    const financial = ['Repairs','Upgrades','Purchases'];
    const money = cents => '৳ ' + (cents/100).toLocaleString('en-US',{maximumFractionDigits:2});
    const amount = rows => rows.reduce((n,r)=>n+r.amount,0);
    let activityExport = [];
    let piRange = '30';
    function renderPurchaseInsights() {
        const panel = el('purchaseInsightsPanel');
        const purchases = data?.activity?.groups?.['Purchases'];
        if (!panel || !Array.isArray(purchases)) {
            if (panel) panel.hidden = true;
            return;
        }
        panel.hidden = false;
        const office = el('office').value;
        let startStr = '';
        let endStr = '';
        const periodLabels = { '1': 'Last 1 Day', '7': 'Last 1 Week', '30': 'Last 1 Month', '365': 'Last 1 Year', 'all': 'All Time' };
        if (piRange !== 'all') {
            const now = new Date();
            const pad = n => String(n).padStart(2, '0');
            const fmt = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
            endStr = fmt(now);
            const from = new Date(now);
            from.setDate(now.getDate() - Math.max(0, Number(piRange) - 1));
            startStr = fmt(from);
        }
        const rows = purchases.filter(r => (!office || r.office === office) && (piRange === 'all' || (r.day && r.day >= startStr && r.day <= endStr)));
        const totalUnits = rows.reduce((n, r) => n + (Number(r.qty) || 0), 0);
        const totalCents = rows.reduce((n, r) => n + (Number(r.amount) || 0), 0);
        const unitPrices = rows
            .filter(r => Number(r.amount) > 0 && Number(r.qty) > 0)
            .map(r => Number(r.amount) / Number(r.qty));
        const minCents = unitPrices.length ? Math.min(...unitPrices) : null;
        const maxCents = unitPrices.length ? Math.max(...unitPrices) : null;
        const avgCents = totalUnits > 0 && totalCents > 0 ? totalCents / totalUnits : null;

        if (el('iaPiQty')) el('iaPiQty').textContent = count(totalUnits);
        if (el('iaPiSpend')) el('iaPiSpend').textContent = money(totalCents);
        if (el('iaPiRange')) el('iaPiRange').textContent = (minCents !== null && maxCents !== null)
            ? (minCents === maxCents ? money(minCents) : `${money(minCents)} – ${money(maxCents)}`)
            : '—';
        if (el('iaPiAvg')) el('iaPiAvg').textContent = avgCents !== null ? money(avgCents) : '—';

        const link = el('iaPiHistoryLink');
        if (link) {
            const p = new URLSearchParams();
            if (office) p.set('filter_company', office);
            if (startStr) p.set('filter_start_date', startStr);
            if (endStr) p.set('filter_end_date', endStr);
            link.href = p.toString() ? `purchase_history.php?${p.toString()}` : 'purchase_history.php';
        }

        // Sync Printable Sheet
        const offLabel = office && data?.offices?.[office] ? `${data.offices[office]} (${office})` : 'All Offices';
        if (el('iaPrintOffice')) el('iaPrintOffice').textContent = offLabel;
        if (el('iaPrintPeriod')) el('iaPrintPeriod').textContent = periodLabels[piRange] + (startStr ? ` (${startStr} to ${endStr})` : '');
        if (el('iaPrintAt')) el('iaPrintAt').textContent = new Date().toLocaleString('en-US');
        if (el('iaPrintQty')) el('iaPrintQty').textContent = count(totalUnits);
        if (el('iaPrintSpend')) el('iaPrintSpend').textContent = money(totalCents);
        if (el('iaPrintMin')) el('iaPrintMin').textContent = minCents !== null ? money(minCents) : '—';
        if (el('iaPrintMax')) el('iaPrintMax').textContent = maxCents !== null ? money(maxCents) : '—';
        if (el('iaPrintAvg')) el('iaPrintAvg').textContent = avgCents !== null ? money(avgCents) : '—';

        const tbody = el('iaPrintBody');
        if (tbody) {
            tbody.replaceChildren();
            if (!rows.length) {
                const tr = tbody.insertRow();
                const td = node('td', 'No purchase records found in this period.');
                td.colSpan = 6;
                td.style.textAlign = 'center';
                tr.append(td);
            } else {
                const sorted = [...rows].sort((a, b) => (b.day || '').localeCompare(a.day || ''));
                sorted.forEach((r, idx) => {
                    const tr = tbody.insertRow();
                    const uAvg = r.qty > 0 && r.amount > 0 ? money(r.amount / r.qty) : '—';
                    [String(idx + 1), r.day || '—', r.office || '—', count(r.qty || 0), money(r.amount || 0), uAvg]
                        .forEach((val, ci) => {
                            const td = node('td', val);
                            if (ci >= 3) td.className = 'num';
                            if (ci === 0 || ci === 1) td.className = 'ur-mono';
                            tr.append(td);
                        });
                });
            }
        }
    }
    document.querySelectorAll('[data-pi-range]').forEach(btn => {
        btn.addEventListener('click', () => {
            piRange = btn.dataset.piRange || '30';
            document.querySelectorAll('[data-pi-range]').forEach(b => b.classList.toggle('active', b === btn));
            renderPurchaseInsights();
        });
    });
    el('iaPiPrintBtn')?.addEventListener('click', () => {
        renderPurchaseInsights();
        window.print();
    });
    function renderActivity() {
        renderPurchaseInsights();
        if (!data?.activity) return;
        const {groups, people, employees, missing} = data.activity;
        const office = el('office').value;
        const inOffice = r => !office || r.office === office;
        const staff = people.filter(inOffice);
        el('headcount').hidden = !employees;
        el('headcount').querySelector('h2').textContent = 'Employees by department · ' + count(sum(staff));
        bars('staffBars',staff,'department','#157d69',false);
        el('activityPanel').hidden = !Object.keys(groups).length && !missing.length;
        const start = el('since').value, end = el('until').value;
        const invalid = start && end && start > end;
        const host = el('activities'), trend = el('trend');
        host.replaceChildren();
        trend.replaceChildren();
        el('activityCsv').disabled = Boolean(invalid);
        el('activityNotice').textContent = invalid ? 'From date must be on or before To date.' :
            (missing.length ? 'Unavailable modules · ' + missing.join(', ') : '');
        if (invalid) return;
        const activityMeta = {
            'Stock Out': { url: 'stock_out.php', accent: '#2459ba', tint: '#f3f7ff', companyParam: 'company' },
            'Repairs': { url: 'repair_management.php', accent: '#c77c12', tint: '#fffaf2', companyParam: 'company' },
            'Upgrades': { url: 'asset_upgrades.php?view=history', accent: '#6d4ec4', tint: '#f8f5ff', companyParam: 'company' },
            'Transfers': { url: 'transfer_history.php', accent: '#0f766e', tint: '#f2fbf9', companyParam: 'company' },
            'Product requisitions': { url: 'requisition_history.php', accent: '#2459ba', tint: '#f3f7ff', companyParam: 'company' },
            'Email requisitions': { url: 'email_requisition.php', accent: '#0284c7', tint: '#f2faff', companyParam: 'company' },
            'Service requisitions': { url: 'service_requisition.php', accent: '#7c3aed', tint: '#f8f5ff', companyParam: 'company' },
            'Purchases': { url: 'purchase_history.php', accent: '#15803d', tint: '#f2fbf5', companyParam: 'company' },
            'Old stock receipts': { url: 'old_stock_in.php', accent: '#b45309', tint: '#fff9f2', companyParam: 'company' },
            'Vendor receipts': { url: 'due_products.php', accent: '#1d4ed8', tint: '#f2f6ff', companyParam: 'company' },
            'Component movements': { url: 'asset_upgrades.php?view=component_history', accent: '#4f46e5', tint: '#f5f6ff', companyParam: 'company' },
            'IT clearance': { url: 'resign.php', accent: '#be123c', tint: '#fff4f6', companyParam: 'company' },
            'Email directory': { url: 'email_info.php?relock=1', accent: '#0369a1', tint: '#f2f9fd' },
            'System information': { url: 'system_info.php?relock=1', accent: '#334155', tint: '#f6f8fb' },
            'Recycled products': { url: 'recyclebin.php', accent: '#b91c1c', tint: '#fff5f5', companyParam: 'company' },
            'Asset edits': { url: 'all_activity.php', accent: '#475569', tint: '#f6f8fb', companyParam: 'company' },
            'User history': { url: 'user_history.php', accent: '#0f766e', tint: '#f2fbf9', companyParam: 'company' },
            'Bulk uploads': { url: 'upload.php', accent: '#2459ba', tint: '#f3f7ff' },
            'Account activity': { url: 'company_admins_logs.php', accent: '#193454', tint: '#f4f7fc' },
            'Operation approvals': { url: 'inventory_operation_approvals.php', accent: '#c2410c', tint: '#fff7f2' },
            'Draft column requests': { url: 'asset_draft_columns.php', accent: '#6d28d9', tint: '#f8f5ff' },
            'Asset approvals': { url: 'asset_assignment_approvals.php', accent: '#15803d', tint: '#f2fbf5' },
            'Column requests': { url: 'asset_serial_columns.php?view=review', accent: '#0369a1', tint: '#f2f9fd' },
        };
        const activityHref = (name) => {
            const meta = activityMeta[name];
            if (!meta) return '';
            const target = new URL(meta.url, location.href);
            if (office && meta.companyParam) target.searchParams.set(meta.companyParam, office);
            return target.pathname.split('/').pop() + target.search;
        };
        activityExport = [['Module','Office','Date','Status','Count','Amount (BDT)']];
        let cardIdx = 0;
        for (const [name,records] of Object.entries(groups)) {
            const rows = records.filter(r => inOffice(r) && ((!start && !end) ||
                (r.day && (!start || r.day >= start) && (!end || r.day <= end))));
            const priced = financial.includes(name);
            for (const r of rows) activityExport.push([name,r.office,r.day,r.status,r.qty,priced ? r.amount/100 : '']);
            const meta = activityMeta[name] || { accent: '#2459ba', tint: '#f4f7fc' };
            const href = activityHref(name);
            const card = node('article');
            card.style.setProperty('--card-accent', meta.accent);
            card.style.setProperty('--card-tint', meta.tint);
            card.style.setProperty('--card-delay', Math.min(cardIdx * 35, 350) + 'ms');
            cardIdx++;
            const container = href ? node('a') : card;
            if (href) {
                container.href = href;
                container.className = 'activity-card-link';
                container.setAttribute('aria-label', 'Open ' + name + ' data');
                card.append(container);
            }
            const head = node('div');
            head.className = 'activity-card-head';
            const title = node('h3',name);
            head.append(title);
            if (href) {
                const arrow = node('span', '→');
                arrow.className = 'activity-card-arrow';
                arrow.setAttribute('aria-hidden', 'true');
                head.append(arrow);
            }
            const counts = group(rows,'status');
            const total = sum(rows);
            const line = node('div');
            line.append(node('strong',count(total)));
            if (priced) line.append(node('b',money(amount(rows))));
            container.append(head,line);
            const track = node('div');
            track.className = 'status-track';
            for (const [index,[label,n]] of counts.entries()) {
                const fill = node('i');
                fill.style.width = (total ? n/total*100 : 0)+'%';
                const color = ({Completed:'#157d69',Approved:'#157d69',Pending:'#bf7309',Rejected:'#bc3948',Blocked:'#bc3948'})[label] || palette[(index+1)%palette.length];
                fill.style.background = color;
                track.append(fill);
                const badge = node('span',label+' '+count(n));
                badge.style.setProperty('--dot',color);
                container.append(badge);
            }
            line.after(track);
            if (!counts.length) container.append(node('small','No records in this period'));
            bindTip(card, () => ({
                label: name,
                value: count(total) + (priced ? ' · ' + money(amount(rows)) : ''),
                color: meta.accent,
                sub: href ? 'Click to open module' : ''
            }));
            host.append(card);
            if (name === 'Purchases') {
                const months = new Map();
                for (const r of rows) {
                    if (!r.day) continue;
                    const month = r.day.slice(0,7);
                    const m = months.get(month) || {qty:0,amount:0};
                    m.qty += r.qty;
                    m.amount += r.amount;
                    months.set(month,m);
                }
                const series = [...months].sort(([a],[b])=>b.localeCompare(a)).slice(0,12);
                if (!series.length) continue;
                const max = Math.max(1,...series.map(([,r])=>r.amount));
                trend.append(node('h2','Purchase spend · Latest 12 months with purchases'));
                for (const [month,r] of series) {
                    const line = node('div'), bar = node('progress');
                    bar.max = max;
                    bar.value = r.amount;
                    line.append(node('span',month),bar,node('span',count(r.qty)+' units'),node('b',money(r.amount)));
                    trend.append(line);
                }
            }
        }
    }
    async function refresh() {
        if (pending || document.hidden) return;
        pending = true;
        el('refresh').disabled = true;
        const status = el('fresh');
        try {
            const response = await fetch('inventory_analytics.php?format=live',{cache:'no-store',signal:AbortSignal.timeout(15000)});
            if (!response.ok) throw Error();
            data = await response.json();
            const offices = Object.entries(data.offices);
            options('office',offices,'All offices');
            if (offices.length === 1) el('office').value = offices[0][0];
            render();
            status.textContent = 'Updated ' + new Date(data.updated).toLocaleTimeString('en-GB',{timeZone:'Asia/Dhaka'}) + ' Dhaka · Every 15s';
            status.className = '';
            el('overview').hidden = el('csv').disabled = false;
            syncUniversalReportLink();
        } catch {
            status.textContent = data ? 'Refresh failed · Showing previous data' : 'Inventory unavailable · Retry';
            status.className = 'text-danger';
        } finally {
            pending = false;
            el('refresh').disabled = false;
        }
    }
    function downloadCsv(rows,filename) {
        const cell = v => '"' + String(v ?? '').replace(/^\s*[=+@-]/,"'$&").replaceAll('"','""') + '"';
        const file = new Blob(['\uFEFF',rows.map(row=>row.map(cell).join(',')).join('\r\n')],{type:'text/csv'});
        const a = node('a');
        a.href = URL.createObjectURL(file);
        a.download = filename;
        document.body.append(a);
        a.click();
        a.remove();
        setTimeout(()=>URL.revokeObjectURL(a.href),1000);
    }
    el('csv').onclick = () => downloadCsv([['Office','Category','Product','Asset tag','Status','Units','Assignment','Department'],
        ...filtered.map(r=>[r.office,r.category,r.product,r.tag,r.status,r.qty,r.assignment,r.department])], 'inventory-overview.csv');
    el('activityCsv').onclick = () => downloadCsv(activityExport,'office-activity.csv');
    function syncUniversalReportLink() {
        const btn = el('universalReportBtn');
        if (!btn) return;
        const p = new URLSearchParams();
        if (el('office')?.value && el('office').value !== 'ALL') p.set('office', el('office').value);
        if (el('category')?.value && el('category').value !== 'ALL') p.set('category', el('category').value);
        if (el('department')?.value && el('department').value !== 'ALL') p.set('department', el('department').value);
        if (el('since')?.value) p.set('since', el('since').value);
        if (el('until')?.value) p.set('until', el('until').value);
        const qs = p.toString();
        btn.href = qs ? `universal_report.php?${qs}` : 'universal_report.php';
    }
    el('since').onchange = el('until').onchange = () => {
        renderActivity();
        syncUniversalReportLink();
    };
    el('allTime').onclick = () => {
        el('since').value = el('until').value = '';
        renderActivity();
        syncUniversalReportLink();
    };
    el('refresh').onclick = refresh;
    el('closeList').onclick = () => el('products').close();
    el('resetFilters').onclick = () => {
        if (!data) return;
        for (const id of ['office','category','department']) el(id).selectedIndex = 0;
        el('since').value = el('until').value = '';
        render();
        syncUniversalReportLink();
    };
    for (const id of ['office','category','department']) el(id).onchange = () => {
        render();
        syncUniversalReportLink();
    };
    document.addEventListener('visibilitychange',refresh);
    refresh();
    setInterval(refresh,15000);
})();
