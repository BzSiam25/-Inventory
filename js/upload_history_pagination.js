(function () {
  'use strict';
  function init() {
    const body = document.getElementById('uploadHistoryTableBody');
    if (!body) return;
    const scroll = body.closest('.upload-history-scroll');
    const footer = document.createElement('div');
    footer.className = 'upload-history-pagination';
    const info = document.createElement('span');
    info.setAttribute('role', 'status');
    const nav = document.createElement('nav');
    nav.setAttribute('aria-label', 'Upload history pages');
    footer.append(info, nav);
    scroll.after(footer);
    let page = 1;
    const size = 10;
    function render(resetScroll) {
      const rows = Array.from(body.rows).filter(row => !row.querySelector('[colspan]'));
      const pages = Math.max(1, Math.ceil(rows.length / size));
      page = Math.min(page, pages);
      rows.forEach((row, index) => { row.hidden = index < (page - 1) * size || index >= page * size; });
      info.textContent = rows.length ? `${(page - 1) * size + 1}–${Math.min(page * size, rows.length)} of ${rows.length} uploads` : '0 uploads';
      nav.replaceChildren();
      function button(label, target, disabled, current) {
        const node = document.createElement('button');
        node.type = 'button'; node.textContent = label; node.disabled = disabled;
        node.setAttribute('aria-label', /^\d+$/.test(label) ? 'Page ' + label : label + ' page');
        if (current) node.setAttribute('aria-current', 'page');
        node.addEventListener('click', () => {
          page = target; render(true);
          nav.querySelector('[aria-current="page"]')?.focus();
        });
        nav.append(node);
      }
      button('Previous', page - 1, page === 1);
      const visible = new Set([1, pages]);
      for (let i = Math.max(1, page - 2); i <= Math.min(pages, page + 2); i++) visible.add(i);
      let previous = 0;
      Array.from(visible).sort((a, b) => a - b).forEach(number => {
        if (previous && number > previous + 1) {
          const dots = document.createElement('span'); dots.textContent = '…'; nav.append(dots);
        }
        button(String(number), number, false, number === page); previous = number;
      });
      button('Next', page + 1, page === pages);
      if (resetScroll) scroll.scrollTop = 0;
    }
    // Refreshes after existing upload/delete handlers replace the history rows.
    new MutationObserver(() => render(false)).observe(body, { childList: true });
    render(false);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
