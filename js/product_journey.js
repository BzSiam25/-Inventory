(() => {
  'use strict';

  const retagNotice = document.getElementById('journeyRetagNotice');
  if (retagNotice) retagNotice.showModal();

  const layout = document.querySelector('.journey-detail-layout');
  if (!layout) return;

  const custody = layout.querySelector('.journey-sidebar>.card-custom');
  const history = layout.querySelector('.journey-history');
  const specs = document.querySelector('.journey-specifications');
  if (!custody || !history || !specs) return;

  const documents = document.getElementById('journeyDocumentsCard') || layout.querySelector('.journey-sidebar>.card-custom:not(:first-child)');
  const workspace = document.createElement('section');
  workspace.className = 'journey-tab-workspace';

  const nav = document.createElement('div');
  nav.className = 'journey-tabs no-print';
  nav.setAttribute('role', 'tablist');
  nav.setAttribute('aria-label', 'Asset information');

  layout.before(workspace);
  workspace.append(nav);

  const buttons = [];
  const panels = [];
  const definitions = [
    ['journey', 'Journey', 'fa-route'],
    ['details', 'Asset Details', 'fa-laptop'],
    ['documents', 'Documents', 'fa-paperclip'],
  ];

  let docTabBadge = null;
  for (const [key, title, icon] of definitions) {
    const button = document.createElement('button');
    button.type = 'button';
    button.id = 'journey-tab-' + key;
    button.setAttribute('role', 'tab');
    button.setAttribute('aria-controls', 'journey-panel-' + key);
    const glyph = document.createElement('i');
    glyph.className = 'fas ' + icon;
    glyph.setAttribute('aria-hidden', 'true');
    button.append(glyph, document.createTextNode(title));
    if (key === 'documents') {
      docTabBadge = document.createElement('span');
      docTabBadge.className = 'pj-tab-count';
      docTabBadge.textContent = documents ? (documents.dataset.docCount || '0') : '0';
      button.append(docTabBadge);
    }

    const panel = document.createElement('section');
    panel.id = 'journey-panel-' + key;
    panel.className = 'journey-tab-panel';
    panel.setAttribute('role', 'tabpanel');
    panel.setAttribute('aria-labelledby', button.id);
    panel.tabIndex = 0;

    nav.append(button);
    workspace.append(panel);
    buttons.push(button);
    panels.push(panel);
  }

  panels[0].append(history);
  panels[1].classList.add('journey-information-grid');
  panels[1].append(custody, specs);
  if (documents) {
    panels[2].append(documents);
  } else {
    const empty = document.createElement('div');
    empty.className = 'journey-documents-empty';
    const heading = document.createElement('h2');
    heading.textContent = 'No procurement documents attached';
    const text = document.createElement('p');
    text.textContent = 'Documents linked to this asset will appear here. Documents attached to individual events are available in Journey.';
    empty.append(heading, text);
    panels[2].append(empty);
  }
  layout.remove();

  function activate(index, focus = false) {
    buttons.forEach((button, i) => {
      button.setAttribute('aria-selected', String(i === index));
      button.tabIndex = i === index ? 0 : -1;
      panels[i].hidden = i !== index;
    });
    if (focus) buttons[index].focus();
  }

  buttons.forEach((button, i) => {
    button.addEventListener('click', () => activate(i));
    button.addEventListener('keydown', (event) => {
      let next;
      if (event.key === 'ArrowRight') next = (i + 1) % buttons.length;
      else if (event.key === 'ArrowLeft') next = (i + buttons.length - 1) % buttons.length;
      else if (event.key === 'Home') next = 0;
      else if (event.key === 'End') next = buttons.length - 1;
      else return;
      event.preventDefault();
      activate(next, true);
    });
  });

  const urlTab = (new URLSearchParams(location.search).get('tab') || location.hash.replace('#', '')).toLowerCase();
  if (urlTab === 'documents') activate(2);
  else if (urlTab === 'details') activate(1);
  else activate(0);

  const custodyAssetId = Number(custody.dataset.assetId);
  const custodyOverview = document.getElementById('journeyCustodyOverview');
  if (custodyAssetId > 0 && custodyOverview) {
    const url = new URL(location.pathname, location.origin);
    url.searchParams.set('live_custody', String(custodyAssetId));
    let pending = false;
    let cardHtml = custody.innerHTML;

    async function refreshCustody() {
      if (document.hidden || pending) return;
      pending = true;
      try {
        const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin', signal: AbortSignal.timeout(8000) });
        if (response.redirected || [401, 403, 404].includes(response.status)) {
          if (retagNotice) {
            retagNotice.querySelector('[data-current-office]').textContent = 'Unavailable';
            retagNotice.querySelector('[data-current-tag]').textContent = 'Unavailable';
          }
          cardHtml = '';
          custody.textContent = 'Current custody is no longer available.';
          custodyOverview.textContent = 'Unavailable';
          return;
        }
        if (!response.ok) return;
        const data = await response.json();
        if (retagNotice && data.current_asset) {
          retagNotice.querySelector('[data-current-office]').textContent = data.current_asset.company || 'Not recorded';
          retagNotice.querySelector('[data-current-tag]').textContent = data.current_asset.tag || 'Not recorded';
        }
        if (typeof data.html !== 'string' || typeof data.holder !== 'string') return;
        if (data.html !== cardHtml) {
          custody.innerHTML = data.html;
          cardHtml = data.html;
        }
        if (custodyOverview.textContent !== data.holder) custodyOverview.textContent = data.holder;
      } catch {
        // Keep the last successful view during a transient network failure.
      } finally {
        pending = false;
      }
    }

    setInterval(refreshCustody, 10000);
    document.addEventListener('visibilitychange', refreshCustody);
    buttons[1].addEventListener('click', refreshCustody);
  }

  // Documents Rendering, Inline Preview, and Real-Time Manual Attach
  if (!documents) return;
  const listEl = document.getElementById('journeyDocList');
  const countBadge = document.getElementById('journeyDocCountBadge');
  const feedbackEl = document.getElementById('journeyDocFeedback');
  const toggleAttachBtn = document.getElementById('journeyToggleAttachBtn');
  const attachForm = document.getElementById('journeyDocAttachForm');
  const cancelBtn = document.getElementById('pjDocCancelBtn');
  const uploadBtn = document.getElementById('pjDocUploadBtn');
  const filesInput = document.getElementById('pjDocFiles');
  const initialJsonEl = document.getElementById('journeyDocsInitialData');

  const previewModalEl = document.getElementById('journeyDocPreviewModal');
  const previewTitleEl = document.getElementById('journeyDocPreviewTitle');
  const previewMetaEl = document.getElementById('journeyDocPreviewMeta');
  const previewBodyEl = document.getElementById('journeyDocPreviewBody');
  const previewOpenEl = document.getElementById('journeyDocPreviewOpen');
  const previewDownloadEl = document.getElementById('journeyDocPreviewDownload');
  const previewModal = previewModalEl && window.bootstrap ? new bootstrap.Modal(previewModalEl) : null;

  const assetId = documents.dataset.assetId || '0';
  const csrf = documents.dataset.csrf || '';

  const esc = (s) => String(s ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

  function showFeedback(type, msg) {
    if (!feedbackEl) return;
    if (!msg) {
      feedbackEl.className = 'd-none';
      feedbackEl.textContent = '';
      return;
    }
    feedbackEl.className = `alert alert-${type} py-2 px-3 mb-2 d-flex align-items-center justify-content-between`;
    feedbackEl.style.fontSize = '12px';
    feedbackEl.innerHTML = `<span>${esc(msg)}</span><button type="button" class="btn-close btn-sm" aria-label="Close"></button>`;
    const cb = feedbackEl.querySelector('.btn-close');
    if (cb) cb.addEventListener('click', () => showFeedback('', ''));
  }

  function openPreview(doc) {
    if (!previewModal) {
      window.open(doc.view_url, '_blank', 'noopener');
      return;
    }
    previewTitleEl.innerHTML = `<i class="fas ${doc.is_image ? 'fa-file-image text-primary' : 'fa-file-pdf text-danger'} me-2"></i>${esc(doc.original_file_name)}`;
    const metaParts = [doc.source_badge];
    if (doc.vendor_name) metaParts.push('Shop: ' + doc.vendor_name);
    if (doc.invoice_no) metaParts.push('Invoice/Challan: ' + doc.invoice_no);
    if (doc.invoice_date) metaParts.push('Date: ' + doc.invoice_date);
    if (doc.requisition_id) metaParts.push('Req: ' + doc.requisition_id);
    previewMetaEl.textContent = metaParts.filter(Boolean).join(' · ');

    if (doc.is_pdf) {
      previewBodyEl.innerHTML = `<iframe src="${esc(doc.view_url)}" title="${esc(doc.original_file_name)}" style="width:100%;height:72vh;border:0;border-radius:8px;background:#f1f5f9;"></iframe>`;
    } else if (doc.is_image) {
      previewBodyEl.innerHTML = `<div class="text-center p-2" style="max-height:72vh;overflow:auto;background:#0f172a0a;border-radius:8px;"><img src="${esc(doc.view_url)}" alt="${esc(doc.original_file_name)}" style="max-width:100%;max-height:68vh;object-fit:contain;border-radius:6px;"></div>`;
    } else {
      previewBodyEl.innerHTML = `<div class="p-4 text-center text-muted">Inline preview is unavailable for this file type. Use Open or Download below.</div>`;
    }
    previewOpenEl.href = doc.view_url;
    previewDownloadEl.href = doc.download_url;
    previewModal.show();
  }

  if (previewModalEl) {
    previewModalEl.addEventListener('hidden.bs.modal', () => {
      if (previewBodyEl) previewBodyEl.innerHTML = '';
    });
  }

  async function deleteDoc(doc) {
    if (!window.confirm(`Remove "${doc.original_file_name}" from this asset?`)) return;
    showFeedback('', '');
    try {
      const fd = new FormData();
      fd.append('doc_action', 'delete');
      fd.append('csrf', csrf);
      fd.append('asset_id', assetId);
      fd.append('manual_index', String(doc.manual_index));
      const res = await fetch('product_journey.php', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.message || 'Delete failed.');
      showFeedback('success', data.message || 'Document removed.');
      renderDocs(data.documents || []);
    } catch (err) {
      showFeedback('danger', err.message || 'Could not remove document.');
    }
  }

  function renderDocs(docs) {
    const count = (docs || []).length;
    if (countBadge) countBadge.textContent = String(count);
    if (docTabBadge) docTabBadge.textContent = String(count);
    if (!listEl) return;

    if (!count) {
      listEl.innerHTML = `
        <div class="journey-documents-empty">
          <h2>No procurement documents attached</h2>
          <p>Payment invoices and challans uploaded during Requisition Receiving (both Same Shop shared invoices and Different Shop per-product invoices) appear here automatically. For older assets, use <strong>Attach Invoice / Challan</strong> above.</p>
        </div>
      `;
      return;
    }

    listEl.innerHTML = docs.map((doc, idx) => {
      const thumbHtml = doc.is_image
        ? `<button type="button" class="pj-doc-thumb pj-doc-preview-btn" data-idx="${idx}" title="Preview image"><img src="${esc(doc.view_url)}" alt="${esc(doc.original_file_name)}" loading="lazy"></button>`
        : `<button type="button" class="pj-doc-thumb pj-doc-thumb-pdf pj-doc-preview-btn" data-idx="${idx}" title="Preview PDF"><i class="fas fa-file-pdf"></i><span>${esc((doc.file_extension || 'PDF').toUpperCase())}</span></button>`;

      const chips = [];
      if (doc.vendor_name) chips.push(`<span class="pj-doc-chip"><i class="fas fa-store text-primary"></i> ${esc(doc.vendor_name)}</span>`);
      if (doc.invoice_no) chips.push(`<span class="pj-doc-chip"><i class="fas fa-receipt text-success"></i> #${esc(doc.invoice_no)}</span>`);
      if (doc.invoice_date) chips.push(`<span class="pj-doc-chip"><i class="far fa-calendar"></i> ${esc(doc.invoice_date)}</span>`);
      if (doc.requisition_id) chips.push(`<span class="pj-doc-chip"><i class="fas fa-clipboard-list"></i> ${esc(doc.requisition_id)}</span>`);

      const isShared = Number(doc.shared_count || 0) > 1;
      const badgeCls = isShared ? 'pj-badge-shared' : (doc.deletable ? 'pj-badge-manual' : 'pj-badge-shop');

      return `
        <div class="pj-doc-item">
          ${thumbHtml}
          <div class="pj-doc-info">
            <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
              <strong class="pj-doc-name" title="${esc(doc.original_file_name)}">${esc(doc.original_file_name)}</strong>
              <span class="pj-doc-badge ${badgeCls}">${esc(doc.source_badge || doc.document_type)}</span>
            </div>
            <div class="pj-doc-chips">${chips.join('')}</div>
            <div class="text-muted" style="font-size:10.5px;">${esc(doc.document_type)}${doc.uploaded_at ? ' · ' + esc(doc.uploaded_at) : ''}</div>
          </div>
          <div class="pj-doc-actions no-print">
            <button type="button" class="btn btn-sm btn-outline-primary pj-doc-preview-btn" data-idx="${idx}">
              <i class="far fa-eye me-1"></i>Preview
            </button>
            <a href="${esc(doc.download_url)}" class="btn btn-sm btn-outline-secondary" title="Download">
              <i class="fas fa-download"></i>
            </a>
            ${doc.deletable ? `<button type="button" class="btn btn-sm btn-outline-danger pj-doc-delete-btn" data-idx="${idx}" title="Remove"><i class="far fa-trash-can"></i></button>` : ''}
          </div>
        </div>
      `;
    }).join('');

    listEl.querySelectorAll('.pj-doc-preview-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        const d = docs[Number(btn.dataset.idx)];
        if (d) openPreview(d);
      });
    });
    listEl.querySelectorAll('.pj-doc-delete-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        const d = docs[Number(btn.dataset.idx)];
        if (d) deleteDoc(d);
      });
    });
  }

  let initialDocs = [];
  try {
    initialDocs = JSON.parse((initialJsonEl && initialJsonEl.textContent) || '[]');
  } catch (e) {}
  renderDocs(initialDocs);

  if (toggleAttachBtn && attachForm) {
    toggleAttachBtn.addEventListener('click', () => {
      attachForm.hidden = !attachForm.hidden;
    });
  }
  if (cancelBtn && attachForm) {
    cancelBtn.addEventListener('click', () => {
      attachForm.hidden = true;
      if (filesInput) filesInput.value = '';
    });
  }
  if (attachForm) {
    attachForm.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      if (!filesInput || !filesInput.files || !filesInput.files.length) {
        showFeedback('danger', 'Please select a PDF or image file.');
        return;
      }
      showFeedback('', '');
      if (uploadBtn) { uploadBtn.disabled = true; uploadBtn.textContent = 'Uploading...'; }
      try {
        const fd = new FormData(attachForm);
        fd.append('doc_action', 'upload');
        fd.append('csrf', csrf);
        fd.append('asset_id', assetId);
        const res = await fetch('product_journey.php', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.message || 'Upload failed.');
        filesInput.value = '';
        attachForm.hidden = true;
        showFeedback('success', data.message || 'Invoice / Challan attached.');
        renderDocs(data.documents || []);
      } catch (err) {
        showFeedback('danger', err.message || 'Upload failed.');
      } finally {
        if (uploadBtn) { uploadBtn.disabled = false; uploadBtn.innerHTML = '<i class="fas fa-upload me-1"></i> Upload Document'; }
      }
    });
  }
})();
