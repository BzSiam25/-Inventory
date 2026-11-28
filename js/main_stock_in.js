// Main Stock In: renders the live snapshot and polls for changes every 5 seconds.
(function () {
  'use strict';
  var cfg = window.mainStockConfig, data = cfg.snapshot, device = '', source = 'all';
  var $ = function (id) { return document.getElementById(id); };
  var fmt = function (n) { return Number(n || 0).toLocaleString(); };
  var el = function (tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; };
  var deviceTitle = function (key) { var d = data.devices.find(function (x) { return x.key === key; }); return d ? d.title : key; };

  function renderTotals() {
    var t = data.totals;
    $('msTotal').textContent = fmt(t.total); $('msNew').textContent = fmt(t.new);
    $('msOldAvailable').textContent = fmt(t.old_available); $('msOldRepair').textContent = fmt(t.old_repair);
    $('msFootNew').textContent = fmt(t.new); $('msFootOldA').textContent = fmt(t.old_available);
    $('msFootOldR').textContent = fmt(t.old_repair); $('msFootTotal').textContent = fmt(t.total);
  }

  function renderCompanies() {
    var section = $('msCompaniesSection'), grid = $('msCompanies');
    section.hidden = !(cfg.super && cfg.multi);
    if (section.hidden) return;
    grid.textContent = '';
    data.companies.forEach(function (c) {
      var card = el('button', 'ms-company'); card.type = 'button';
      card.title = 'Show only ' + c.name;
      card.appendChild(el('span', 'ms-company-code', c.code));
      card.appendChild(el('strong', '', fmt(c.total)));
      card.appendChild(el('small', '', 'New ' + fmt(c.new) + ' · Old ' + fmt(c.old_available + c.old_repair)));
      card.addEventListener('click', function () { location.search = '?company=' + encodeURIComponent(c.code); });
      grid.appendChild(card);
    });
  }

  function renderDevices() {
    var body = $('msDevices'), max = Math.max.apply(null, data.devices.map(function (d) { return d.total; }).concat([1]));
    body.textContent = '';
    data.devices.forEach(function (d) {
      var tr = el('tr', d.key === device ? 'selected' : ''); tr.tabIndex = 0;
      tr.setAttribute('aria-label', d.title + ': ' + d.total + ' in stock');
      var name = el('td', 'ms-device-name'), icon = el('i', 'fas ' + d.icon); icon.setAttribute('aria-hidden', 'true');
      var link = el('a', 'ms-device-link', d.title);
      var productUrl = 'main_stock_product.php?device=' + encodeURIComponent(d.key) + (cfg.company ? '&company=' + encodeURIComponent(cfg.company) : '');
      link.href = productUrl;
      name.appendChild(icon); name.appendChild(link);
      var arrow = el('i', 'fas fa-arrow-up-right-from-square ms-device-open-icon'); arrow.setAttribute('aria-hidden', 'true');
      name.appendChild(arrow);
      if (cfg.multi) {
        var parts = Object.keys(d.companies).filter(function (k) { return d.companies[k] > 0; }).map(function (k) { return k + ' ' + d.companies[k]; });
        if (parts.length) name.appendChild(el('small', 'ms-device-companies', parts.join(' · ')));
      }
      tr.appendChild(name);
      [['new', ''], ['old_available', ''], ['old_repair', 'ms-repair']].forEach(function (p) { tr.appendChild(el('td', 'num ' + p[1] + (d[p[0]] ? '' : ' ms-zero'), fmt(d[p[0]]))); });
      tr.appendChild(el('td', 'num ms-total' + (d.total ? '' : ' ms-zero'), fmt(d.total)));
      var share = el('td', 'ms-share-col'), bar = el('div', 'ms-bar'), fillNew = el('span', 'ms-bar-new'), fillOld = el('span', 'ms-bar-old');
      fillNew.style.width = (d.new / max * 100) + '%'; fillOld.style.width = ((d.old_available + d.old_repair) / max * 100) + '%';
      bar.appendChild(fillNew); bar.appendChild(fillOld); share.appendChild(bar); tr.appendChild(share);
      var openProductPage = function () { window.location.href = productUrl; };
      tr.addEventListener('click', function (e) { if (e.target.closest('a')) return; openProductPage(); });
      tr.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openProductPage(); } });
      body.appendChild(tr);
    });
  }

  function renderUnits() {
    var q = $('msSearch').value.trim().toLowerCase(), body = $('msUnits'), shown = 0, units = 0;
    body.textContent = '';
    var rows = data.items.filter(function (i) {
      if (device && i.device !== device) return false;
      if (source !== 'all' && i.source !== source) return false;
      return !q || [i.name, i.model, i.tag, i.serial, i.company, i.origin].join(' ').toLowerCase().indexOf(q) !== -1;
    });
    var fragment = document.createDocumentFragment();
    rows.slice(0, 500).forEach(function (i) {
      var tr = el('tr');
      var src = el('td'); src.appendChild(el('span', 'ms-badge ms-badge-' + i.source, i.source === 'new' ? 'New' : 'Old')); tr.appendChild(src);
      tr.appendChild(el('td', '', deviceTitle(i.device)));
      var nm = el('td'); nm.appendChild(el('strong', '', i.name || '—')); if (i.model) nm.appendChild(el('small', '', i.model)); tr.appendChild(nm);
      var tg = el('td', 'ms-mono'); tg.appendChild(el('span', '', i.tag || '—')); if (i.serial) tg.appendChild(el('small', '', i.serial)); tr.appendChild(tg);
      if (cfg.multi) tr.appendChild(el('td', '', i.company));
      var st = el('td'); st.appendChild(el('span', 'ms-state ' + (i.status === 'Under repair' ? 'ms-state-repair' : 'ms-state-ok'), i.status)); tr.appendChild(st);
      tr.appendChild(el('td', 'ms-muted', i.origin));
      tr.appendChild(el('td', 'ms-muted', i.received || '—'));
      tr.appendChild(el('td', 'num', fmt(i.qty)));
      fragment.appendChild(tr); shown++;
    });
    rows.forEach(function (i) { units += i.qty; });
    body.appendChild(fragment);
    $('msEmpty').hidden = rows.length > 0;
    $('msUnitCount').textContent = fmt(units) + ' units';
    $('msUnitFilterNote').textContent = (device ? deviceTitle(device) : 'All devices') + (rows.length > 500 ? ' · showing first 500 rows, refine with search' : '');
    $('msClearDevice').hidden = !device;
  }

  function renderAll() { renderTotals(); renderCompanies(); renderDevices(); renderUnits(); }

  function setLive(ok, text) {
    $('msLive').classList.toggle('offline', !ok);
    $('msLiveText').textContent = text;
  }
  var stamp = function (iso) { var d = new Date(iso); return isNaN(d) ? '' : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }); };

  var busy = false;
  function poll() {
    if (busy || document.hidden) return;
    busy = true;
    fetch('main_stock_in.php?action=live&company=' + encodeURIComponent(cfg.company) + '&since=' + encodeURIComponent(data.version), { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' })
      .then(function (r) { if (r.status === 401 || r.status === 403) { setLive(false, 'Signed out'); throw new Error('auth'); } return r.json(); })
      .then(function (res) {
        if (!res.success) throw new Error('fail');
        if (!res.unchanged) { delete res.success; data = res; renderAll(); }
        setLive(true, 'Live · updated ' + stamp(res.generated_at));
      })
      .catch(function (e) { if (e.message !== 'auth') setLive(false, 'Reconnecting…'); })
      .then(function () { busy = false; });
  }

  document.querySelectorAll('.ms-tab').forEach(function (b) {
    b.addEventListener('click', function () {
      source = b.dataset.source;
      document.querySelectorAll('.ms-tab').forEach(function (x) { x.classList.toggle('active', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      renderUnits();
    });
  });
  $('msSearch').addEventListener('input', renderUnits);
  $('msClearDevice').addEventListener('click', function () { device = ''; renderDevices(); renderUnits(); });
  var select = $('msCompany');
  if (select) select.addEventListener('change', function () { location.search = '?company=' + encodeURIComponent(select.value); });
  document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });

  renderAll();
  setLive(true, 'Live · updated ' + stamp(data.generated_at));
  setInterval(poll, 5000);
})();
