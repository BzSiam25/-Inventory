(() => {
    const el = id => document.getElementById(id);
    const node = (tag, text = '') => {
        const n = document.createElement(tag);
        n.textContent = text;
        return n;
    };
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
    function bars(id,rows,key,color) {
        const host = el(id);
        host.replaceChildren();
        const groups = group(rows,key);
        if (!groups.length) host.append(node('p','No products in this selection.'));
        for (const [value,n] of groups) {
            const label = key === 'office' ? data.offices[value] : value || 'Unspecified';
            const btn = node('button');
            btn.className = 'bar';
            const track = node('span'), fill = node('i');
            fill.style.background = color;
            fill.style.width = 100 * n / groups[0][1] + '%';
            track.append(fill);
            btn.append(node('span',label),track,node('b',count(n)));
            btn.title = label + ' · ' + count(n);
            btn.onclick = () => list(label,key,value);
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
        const choices = key => [...new Set(rows.map(r=>r[key]).filter(Boolean))].sort().map(v=>[v,v]);
        options('category',choices('category'),'All categories');
        options('department',choices('department'),'All departments');
        filtered = rows.filter(r => ['category','department'].every(k => !el(k).value || el(k).value === r[k]));
        const total = sum(filtered);
        const totals = new Map(group(filtered,'status'));
        const visible = statuses.filter(s => s !== 'Unassigned' || totals.has(s));
        const metrics = el('metrics'), legend = node('div'), ring = node('div',count(total));
        metrics.replaceChildren();
        const stops = [];
        let start = 0;
        for (const [i,label] of ['Total products',...visible].entries()) {
            const color = i ? palette[i-1] : '#193658';
            const n = i ? totals.get(label) || 0 : total;
            const btn = node('button');
            btn.style.setProperty('--accent',color);
            btn.append(node('span',label),node('strong',count(n)));
            btn.onclick = () => list(label,i ? 'status' : '',label);
            metrics.append(btn);
            if (!i) continue;
            const end = start + (total ? n / total * 100 : 0);
            stops.push(color + ' ' + start + '% ' + end + '%');
            const link = node('button',label);
            link.style.setProperty('--accent',color);
            link.append(node('b',count(n)));
            link.onclick = btn.onclick;
            legend.append(link);
            start = end;
        }
        ring.className = 'ring';
        ring.style.background = total ? 'conic-gradient(' + stops.join(',') + ')' : '#e5edf6';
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
            el('overview').hidden = el('csv').disabled = el('print').disabled = false;
        } catch {
            status.textContent = data ? 'Refresh failed · Showing previous data' : 'Inventory unavailable · Retry';
            status.className = 'text-danger';
        } finally {
            pending = false;
            el('refresh').disabled = false;
        }
    }
    el('csv').onclick = () => {
        const cell = v => '"' + String(v ?? '').replace(/^\s*[=+@-]/,"'$&").replaceAll('"','""') + '"';
        const rows = [['Office','Category','Product','Asset tag','Status','Units','Assignment','Department'],
            ...filtered.map(r=>[r.office,r.category,r.product,r.tag,r.status,r.qty,r.assignment,r.department])];
        const file = new Blob(['\uFEFF',rows.map(row=>row.map(cell).join(',')).join('\r\n')],{type:'text/csv'});
        const a = node('a');
        a.href = URL.createObjectURL(file);
        a.download = 'inventory-overview.csv';
        document.body.append(a);
        a.click();
        a.remove();
        setTimeout(()=>URL.revokeObjectURL(a.href),1000);
    };
    el('print').onclick = () => window.print();
    el('refresh').onclick = refresh;
    el('closeList').onclick = () => el('products').close();
    el('resetFilters').onclick = () => {
        if (!data) return;
        for (const id of ['office','category','department']) el(id).selectedIndex = 0;
        render();
    };
    for (const id of ['office','category','department']) el(id).onchange = render;
    document.addEventListener('visibilitychange',refresh);
    refresh();
    setInterval(refresh,15000);
})();
