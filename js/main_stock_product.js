// Main Stock In — Per-Product Dedicated Live Page
// Renders real-time New Stock In + Old Stock In data for a single product category and polls every 5s.
(function () {
  'use strict';
  var cfg = window.mainStockProductConfig;
  if (!cfg) return;

  var data = cfg.snapshot;
  var source = 'all';
  var statusFilter = 'all';
  var $ = function (id) { return document.getElementById(id); };
  var fmt = function (n) { return Number(n || 0).toLocaleString(); };
  var fmtMoney = function (n) {
    var num = Number(n || 0);
    return num > 0 ? ('৳ ' + num.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })) : '';
  };
  var el = function (tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined) e.textContent = text;
    return e;
  };

  function renderTotals() {
    var t = data.totals || {};
    $('mspTotal').textContent = fmt(t.total);
    $('mspNew').textContent = fmt(t.new);
    $('mspOldAvailable').textContent = fmt(t.old_available);
    $('mspOldRepair').textContent = fmt(t.old_repair);
    var note = 'New + Old';
    if (t.active_deployed > 0) {
      note += ' · ' + fmt(t.active_deployed) + ' deployed in offices';
    }
    if (t.total_value > 0) {
      note += ' · ' + fmtMoney(t.total_value);
    }
    $('mspDeployedNote').textContent = note;
  }

  function renderCompanies() {
    var section = $('mspCompaniesSection');
    var grid = $('mspCompanies');
    if (!section || !grid) return;
    section.hidden = !(cfg.super && cfg.multi);
    if (section.hidden) return;
    grid.textContent = '';
    (data.companies || []).forEach(function (c) {
      var card = el('button', 'ms-company');
      card.type = 'button';
      card.title = 'Show only ' + c.name;
      card.appendChild(el('span', 'ms-company-code', c.code));
      card.appendChild(el('strong', '', fmt(c.total)));
      card.appendChild(el('small', '', 'New ' + fmt(c.new) + ' · Old ' + fmt(c.old_available + c.old_repair)));
      card.addEventListener('click', function () {
        location.search = '?device=' + encodeURIComponent(cfg.device) + '&company=' + encodeURIComponent(c.code);
      });
      grid.appendChild(card);
    });
  }

  function openDetailModal(item) {
    var modalEl = $('mspDetailModal');
    var rowsEl = $('mspDetailRows');
    var titleEl = $('mspDetailTitle');
    if (!modalEl || !rowsEl) return;

    titleEl.textContent = (item.name || data.device.title) + (item.tag ? ' — ' + item.tag : '') + ' (' + item.record_id + ')';
    rowsEl.textContent = '';

    var fields = [
      ['Record ID', item.record_id],
      ['Stock Source', item.source_label + (item.cycle > 0 ? ' (Cycle #' + item.cycle + ')' : '')],
      ['Status / Condition', item.status + (item.condition ? ' · ' + item.condition : '')],
      ['Company', item.company + (item.company_name && item.company_name !== item.company ? ' — ' + item.company_name : '')],
      ['Product Name', item.name || '—'],
      ['Brand / Model', item.model || '—'],
      ['Purbani Serial Tag', item.tag || '—'],
      ['Hardware Serial (S/N)', item.serial || '—'],
      ['Specifications', item.specification || '—'],
      ['Quantity in Stock', fmt(item.qty)],
      ['Stock Location', item.location || '—'],
      ['Origin', item.origin || '—'],
      ['Received Date', item.received || '—'],
      ['Vendor / Supplier', item.vendor || ''],
      ['Purchase Date', item.purchase_date || ''],
      ['Challan / Invoice No', item.challan_no || ''],
      ['Requisition ID', item.requisition_id || ''],
      ['Warranty', item.warranty || ''],
      ['Unit Price / Cost', item.unit_price > 0 ? (fmtMoney(item.unit_price) + (item.qty > 1 ? ' (Total: ' + fmtMoney(item.total_cost) + ')' : '')) : ''],
      ['Original Purchased For', item.purchased_for || ''],
      ['Previous Holder (Returned By)', item.previous_holder || ''],
      ['Remarks / Notes', item.comments || ''],
    ];

    fields.forEach(function (pair) {
      if (!pair[1]) return;
      var tr = el('tr');
      var th = el('th', '', pair[0]);
      th.style.width = '32%';
      th.style.background = '#f8fafc';
      th.style.color = '#42607f';
      var td = el('td', '', pair[1]);
      td.style.wordBreak = 'break-word';
      tr.appendChild(th);
      tr.appendChild(td);
      rowsEl.appendChild(tr);
    });

    if (window.bootstrap) {
      bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
  }

  function renderUnits() {
    var q = ($('mspSearch').value || '').trim().toLowerCase();
    var body = $('mspUnits');
    body.textContent = '';

    var rows = (data.items || []).filter(function (i) {
      if (source !== 'all' && i.source !== source) return false;
      if (statusFilter !== 'all' && i.status !== statusFilter) return false;
      if (!q) return true;
      var hay = [
        i.record_id, i.source_label, i.name, i.model, i.tag, i.serial,
        i.specification, i.company, i.location, i.origin, i.vendor,
        i.challan_no, i.requisition_id, i.purchased_for, i.previous_holder, i.comments
      ].join(' ').toLowerCase();
      return hay.indexOf(q) !== -1;
    });

    var units = 0;
    var fragment = document.createDocumentFragment();

    rows.slice(0, 500).forEach(function (i) {
      var tr = el('tr');

      var srcTd = el('td');
      srcTd.appendChild(el('span', 'ms-badge ms-badge-' + i.source, i.source === 'new' ? 'New' : 'Old'));
      tr.appendChild(srcTd);

      var nmTd = el('td');
      nmTd.appendChild(el('strong', '', i.name || '—'));
      if (i.model) nmTd.appendChild(el('small', '', i.model));
      tr.appendChild(nmTd);

      var tgTd = el('td', 'ms-mono');
      tgTd.appendChild(el('span', '', i.tag || '—'));
      if (i.serial) tgTd.appendChild(el('small', '', i.serial));
      tr.appendChild(tgTd);

      var spTd = el('td', 'ms-spec-cell');
      spTd.textContent = i.specification || '—';
      if (i.specification) spTd.title = i.specification;
      tr.appendChild(spTd);

      if (cfg.multi) {
        tr.appendChild(el('td', '', i.company));
      }

      var stTd = el('td');
      stTd.appendChild(el('span', 'ms-state ' + (i.status === 'Under repair' ? 'ms-state-repair' : 'ms-state-ok'), i.status));
      if (i.location) stTd.appendChild(el('small', '', i.location));
      tr.appendChild(stTd);

      var orgTd = el('td', 'ms-muted');
      orgTd.appendChild(el('span', '', i.origin || '—'));
      if (i.vendor) orgTd.appendChild(el('small', '', i.vendor));
      tr.appendChild(orgTd);

      tr.appendChild(el('td', 'ms-muted', i.received || '—'));
      tr.appendChild(el('td', 'num', fmt(i.qty)));

      var actTd = el('td', 'num');
      var viewBtn = el('button', 'btn btn-sm btn-outline-primary ms-view-btn', 'View');
      viewBtn.type = 'button';
      viewBtn.addEventListener('click', function () { openDetailModal(i); });
      actTd.appendChild(viewBtn);
      tr.appendChild(actTd);

      fragment.appendChild(tr);
    });

    rows.forEach(function (i) { units += Number(i.qty || 0); });
    body.appendChild(fragment);
    $('mspEmpty').hidden = rows.length > 0;
    $('mspUnitCount').textContent = fmt(units) + ' units';
    $('mspUnitNote').textContent = data.device.title + ' · ' + fmt(rows.length) + ' matching record(s)' + (rows.length > 500 ? ' (showing first 500, refine with search)' : '');
  }

  function renderAll() {
    renderTotals();
    renderCompanies();
    renderUnits();
  }

  function setLive(ok, text) {
    $('mspLive').classList.toggle('offline', !ok);
    $('mspLiveText').textContent = text;
  }

  var stamp = function (iso) {
    var d = new Date(iso);
    return isNaN(d) ? '' : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
  };

  var busy = false;
  function poll() {
    if (busy || document.hidden) return;
    busy = true;
    var url = 'main_stock_product.php?action=live&device=' + encodeURIComponent(cfg.device)
      + '&company=' + encodeURIComponent(cfg.company)
      + '&since=' + encodeURIComponent(data.version || '');
    fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) {
        if (r.status === 401 || r.status === 403) {
          setLive(false, 'Signed out');
          throw new Error('auth');
        }
        return r.json();
      })
      .then(function (res) {
        if (!res.success) throw new Error('fail');
        if (!res.unchanged) {
          delete res.success;
          data = res;
          renderAll();
        }
        setLive(true, 'Live · updated ' + stamp(res.generated_at));
      })
      .catch(function (e) {
        if (e.message !== 'auth') setLive(false, 'Reconnecting…');
      })
      .then(function () { busy = false; });
  }

  document.querySelectorAll('.ms-tab:not(.ms-status-tab)').forEach(function (b) {
    b.addEventListener('click', function () {
      source = b.dataset.source;
      document.querySelectorAll('.ms-tab:not(.ms-status-tab)').forEach(function (x) {
        x.classList.toggle('active', x === b);
        x.setAttribute('aria-pressed', x === b ? 'true' : 'false');
      });
      renderUnits();
    });
  });

  document.querySelectorAll('.ms-status-tab').forEach(function (b) {
    b.addEventListener('click', function () {
      statusFilter = b.dataset.status;
      document.querySelectorAll('.ms-status-tab').forEach(function (x) {
        x.classList.toggle('active', x === b);
        x.setAttribute('aria-pressed', x === b ? 'true' : 'false');
      });
      renderUnits();
    });
  });

  $('mspSearch').addEventListener('input', renderUnits);

  var devSelect = $('mspDeviceSwitch');
  if (devSelect) {
    devSelect.addEventListener('change', function () {
      location.search = '?device=' + encodeURIComponent(devSelect.value) + '&company=' + encodeURIComponent(cfg.company);
    });
  }

  var compSelect = $('mspCompany');
  if (compSelect) {
    compSelect.addEventListener('change', function () {
      location.search = '?device=' + encodeURIComponent(cfg.device) + '&company=' + encodeURIComponent(compSelect.value);
    });
  }

  document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });

  renderAll();
  setLive(true, 'Live · updated ' + stamp(data.generated_at));
  setInterval(poll, 5000);
})();
