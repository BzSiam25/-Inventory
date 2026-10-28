(function () {
  'use strict';
  if (!window.jQuery) return;
  jQuery(function () {
    const table = document.getElementById('categoryOverviewTable');
    if (!table || !jQuery.fn.dataTable.isDataTable(table) || !table.dataset.company) return;
    const api = jQuery(table).DataTable();
    let timer, controller, busy = false, stopped = false, signature = '';
    function schedule() {
      clearTimeout(timer);
      if (!stopped) timer = setTimeout(refresh, 15000);
    }
    async function refresh() {
      if (busy || stopped) return;
      if (document.hidden || document.querySelector('.modal.show,.dropdown-menu.show')) { schedule(); return; }
      busy = true;
      controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), 10000);
      try {
        const url = new URL(location.href);
        url.searchParams.set('live_overview', '1');
        url.searchParams.delete('ajax_category_info');
        const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: controller.signal });
        if (!response.ok) throw new Error('Inventory update unavailable');
        const data = await response.json();
        if (data.success !== true || data.company !== table.dataset.company || typeof data.rows_html !== 'string') throw new Error('Invalid snapshot');
        if (stopped) return;
        if (data.signature !== signature) {
          const body = document.createElement('tbody');
          body.innerHTML = data.rows_html;
          const rows = Array.from(body.rows);
          if (rows.length !== data.category_count || rows.some(row => row.cells.length !== 6)) throw new Error('Incomplete snapshot');
          api.clear(); api.rows.add(rows); api.draw(false);
          document.getElementById('overviewCategoryCount').textContent = data.category_count.toLocaleString();
          document.getElementById('overviewAssignedCount').textContent = data.assigned_total.toLocaleString();
          signature = data.signature;
        }
        table.dataset.refreshedAt = data.refreshed_at;
        table.dataset.overviewError = '0';
        document.getElementById('overviewDataWarning')?.remove();
      } catch (error) {
        if (!stopped && !document.getElementById('overviewDataWarning')) {
          const warning = document.createElement('div');
          warning.id = 'overviewDataWarning';
          warning.className = 'alert alert-warning';
          warning.setAttribute('role', 'status');
          warning.textContent = 'Inventory update unavailable. Showing the last successful data; retrying automatically.';
          table.closest('.card').before(warning);
        }
      } finally { clearTimeout(timeout); busy = false; schedule(); }
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    window.addEventListener('focus', refresh);
    window.addEventListener('pagehide', () => { stopped = true; clearTimeout(timer); controller?.abort(); });
    window.addEventListener('pageshow', event => { if (event.persisted) { stopped = false; refresh(); } });
    refresh();
  });
})();
