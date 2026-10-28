(function () {
  'use strict';
  function el(tag, cls, value) {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (value !== undefined) node.textContent = value;
    return node;
  }
  function norm(value) { return String(value || '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim(); }
  function valueOf(cell) { return cell ? cell.textContent.trim() : ''; }
  function start() {
    const table = document.getElementById('data-table');
    if (!table || !table.tHead || table.dataset.profilesReady) return;
    if (typeof window.applyCustomColumnPositions === 'function') window.applyCustomColumnPositions(document);
    const headers = Array.from(table.tHead.rows[0].cells);
    const labels = headers.map(h => h.textContent.trim());
    const keys = labels.map(norm);
    function find(fields, aliases) {
      for (const name of aliases) {
        const index = keys.indexOf(name);
        if (index >= 0 && fields[index] && fields[index] !== 'null') return fields[index];
      }
      return '';
    }
    const params = new URLSearchParams(location.search);
    const category = (params.get('category') || location.pathname.split('/').pop().replace('.php', '')).replace(/[_-]/g, ' ');
    const company = params.get('company') || '';
    const section = el('section', 'asset-profiles');
    section.setAttribute('aria-label', category + ' asset profiles');
    const top = el('div', 'ap-heading');
    const heading = el('div');
    heading.append(el('span', 'ap-eyebrow', company + ' / ASSET COLLECTION'), el('h1', '', category), el('p', '', 'Browse assets. Open a record to see its complete information.'));
    top.append(heading);
    section.append(top);
    const tools = el('div', 'ap-tools');
    const count = el('span', 'ap-count');
    const filter = el('label', 'ap-filter');
    filter.append(el('span', '', 'Filter this page'));
    const input = el('input'); input.type = 'search'; input.placeholder = 'Name, serial, user or any detail…';
    filter.append(input);
    const expand = el('button', 'ap-expand', 'Collapse all'); expand.type = 'button';
    tools.append(count, filter, expand); section.append(tools);
    const list = el('div', 'ap-list');
    const profiles = [];
    const dialog = el('dialog', 'ap-profile-dialog');
    dialog.setAttribute('aria-labelledby', 'assetProfileDialogTitle');
    const dialogHeader = el('div', 'ap-dialog-header');
    const dialogHeading = el('div');
    const dialogTitle = el('h2', 'ap-dialog-title');dialogTitle.id = 'assetProfileDialogTitle';
    const dialogMeta = el('p', 'ap-dialog-meta');
    dialogHeading.append(el('span', 'ap-dialog-kicker', 'ASSET PROFILE'), dialogTitle, dialogMeta);
    const closeIcon = el('button', 'ap-dialog-close', '×');closeIcon.type = 'button';closeIcon.setAttribute('aria-label', 'Close asset details');
    dialogHeader.append(dialogHeading, closeIcon);
    const dialogContent = el('div', 'ap-dialog-content');
    const dialogFooter = el('div', 'ap-dialog-footer');
    const closeButton = el('button', 'ap-dialog-done', 'Close');closeButton.type = 'button';
    dialogFooter.append(el('span', '', 'Complete record · All available fields'), closeButton);
    dialog.append(dialogHeader, dialogContent, dialogFooter);
    let currentProfile = null, currentBody = null, profileOpener = null;
    function restoreProfileBody() {
      if (currentProfile && currentBody) currentProfile.append(currentBody);
      currentProfile = currentBody = null;
    }
    function closeProfile() {
      restoreProfileBody();
      if (dialog.open) dialog.close();
      if (profileOpener && profileOpener.isConnected) profileOpener.focus();
    }
    function openProfile(profile, body, title, metadata, opener) {
      restoreProfileBody();
      currentProfile = profile;currentBody = body;profileOpener = opener;
      dialogTitle.textContent = title;dialogMeta.textContent = metadata;
      dialogContent.append(body);dialogContent.scrollTop = 0;
      if (!dialog.open) dialog.showModal();
    }
    closeIcon.addEventListener('click', closeProfile);
    closeButton.addEventListener('click', closeProfile);
    dialog.addEventListener('cancel', event => { event.preventDefault();closeProfile(); });
    dialog.addEventListener('close', restoreProfileBody);
    dialog.addEventListener('click', event => {
      if (event.target !== dialog) return;
      const rect = dialog.getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) closeProfile();
    });
    Array.from(table.tBodies).flatMap(body => Array.from(body.rows)).forEach((row, rowIndex) => {
      if (row.cells.length !== headers.length || row.querySelector('[colspan]')) return;
      const cells = Array.from(row.cells);
      const fields = cells.map(valueOf);
      const serial = find(fields, ['purbani serial no', 'purbani serial number', 'serial no', 'serial number']);
      const brand = find(fields, ['brand model', 'model', 'item name']);
      const user = find(fields, ['existing user', 'existing user name', 'purchased for user', 'purchase for', 'installed location']);
      const status = find(fields, ['present condition', 'present status', 'status']);
      const detail = el('details', 'ap-record');
      detail.open = true;
      detail.style.setProperty('--ap-enter-delay', Math.min(rowIndex, 7) * 35 + 'ms');
      detail.dataset.search = fields.join(' ').toLowerCase();
      const summary = el('summary', 'ap-record-summary');
      summary.setAttribute('aria-haspopup', 'dialog');
      summary.title = 'Open complete asset details';
      const monogram = el('span', 'ap-monogram', category.slice(0, 2).toUpperCase());
      const identity = el('div', 'ap-identity');
      identity.append(el('span', 'ap-serial', serial || 'Record ' + (rowIndex + 1)), el('strong', '', brand || category));
      const owner = el('span', 'ap-owner', user || 'No user / location recorded');
      const badge = el('span', 'ap-condition', status || 'Not specified');
      if (/running|working|active|good|in stock|available/i.test(status) && !/inactive|not working/i.test(status)) badge.classList.add('ap-condition-good');
      if (/repair|fault|out of order|damaged/i.test(status)) badge.classList.add('ap-condition-warning');
      summary.append(monogram, identity, owner, badge, el('span', 'ap-chevron', '↗'));
      detail.append(summary);
      const body = el('div', 'ap-record-body');
      const groups = new Map();
      function fieldGroup(key) {
        let group = 'Identity & asset details';
        if (/user|dept|department|section|designation|purchase for|purchased for|existing company|installed location/.test(key)) group = 'Assignment & location';
        else if (/purchase|vendor|warranty|servic|replace|history/.test(key)) group = 'Purchase & maintenance';
        else if (/processor|ram|nvme|ssd|hdd|motherboard|display|specification|capacity|port|mode|toner|color/.test(key) && !/brand/.test(key)) group = 'Specifications';
        return group;
      }
      headers.forEach((header, index) => {
        let group = fieldGroup(keys[index]);
        if (header.hasAttribute('data-cc-col')) {
          const anchor = header.getAttribute('data-cc-after');
          group = anchor && anchor !== '__first__' ? fieldGroup(norm(anchor)) : 'Additional fields';
        }
        if (!groups.has(group)) groups.set(group, []);
        groups.get(group).push({ label: labels[index], cell: cells[index] });
      });
      groups.forEach((items, title) => {
        const group = el('section', 'ap-detail-group'); group.append(el('h2', '', title));
        const dl = el('dl', 'ap-detail-grid');
        items.forEach(item => {
          const pair = el('div', 'ap-detail'); pair.append(el('dt', '', item.label));
          const dd = el('dd');
          if (item.cell.querySelector('button,a,input,select,textarea')) {
            // Keep original controls as the event source for existing handlers and modals.
            const clone = item.cell.cloneNode(true);
            clone.querySelectorAll('[id]').forEach(node => node.removeAttribute('id'));
            clone.querySelectorAll('*').forEach(node => {
              Array.from(node.attributes).forEach(attribute => {
                if (/^on/i.test(attribute.name)) node.removeAttribute(attribute.name);
              });
            });
            const sources = item.cell.querySelectorAll('button,a,input,select,textarea');
            clone.querySelectorAll('button,a,input,select,textarea').forEach((control, i) => {
              control.addEventListener('click', function(event) {
                event.preventDefault(); event.stopImmediatePropagation();
                // Existing Bootstrap history dialogs must open above the page,
                // rather than behind a native dialog's top layer.
                if (dialog.open) closeProfile();
                sources[i].click();
              });
            });
            while (clone.firstChild) dd.append(clone.firstChild);
          } else dd.textContent = valueOf(item.cell) || '—';
          pair.append(dd); dl.append(pair);
        });
        group.append(dl); body.append(group);
      });
      summary.addEventListener('click', event => {
        event.preventDefault();
        openProfile(detail, body, brand || category, [serial, company, status].filter(Boolean).join(' · '), summary);
      });
      detail.append(body); list.append(detail); profiles.push(detail);
    });
    section.append(list);
    const empty = el('p', 'ap-empty', profiles.length ? 'No matching assets on this page.' : 'No asset records found.');
    empty.hidden = profiles.length > 0; section.append(empty);
    let expanded = true;
    function filterPage() {
      let visible = 0;
      const query = input.value.trim().toLowerCase();
      profiles.forEach(profile => { profile.hidden = !profile.dataset.search.includes(query); if (!profile.hidden) visible++; });
      count.textContent = visible + ' of ' + profiles.length + ' records on this page';
      empty.hidden = visible > 0;
    }
    input.addEventListener('input', filterPage);
    expand.addEventListener('click', () => {
      expanded = !expanded;
      profiles.forEach(profile => { if (!profile.hidden) profile.open = expanded; });
      expand.textContent = expanded ? 'Collapse all' : 'Expand all';
    });
    filterPage();
    table.parentElement.insertBefore(section, table);
    table.classList.add('ap-source-table');
    table.hidden = true;
    table.dataset.profilesReady = '1';
    document.body.classList.add('asset-profile-page');
    document.body.append(dialog);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
