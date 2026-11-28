(() => {
  'use strict';

  document.addEventListener('DOMContentLoaded', () => {
    const cfg = window.itClearanceDocsConfig || {};
    const csrf = cfg.csrf || '';
    const $ = (id) => document.getElementById(id);

    const empIdInput = $('clearanceDocEmpId');
    const empLookupBtn = $('clearanceDocLookupBtn');
    const empStatusEl = $('clearanceDocEmpStatus');
    const empPreviewEl = $('clearanceDocEmpPreview');
    const titleInput = $('clearanceDocTitle');
    const remarksInput = $('clearanceDocRemarks');
    const dropZone = $('clearanceDropZone');
    const fileInput = $('clearanceFileInput');
    const queueList = $('clearanceFileQueue');
    const uploadForm = $('clearanceDocUploadForm');
    const uploadBtn = $('clearanceUploadBtn');
    const progressWrap = $('clearanceUploadProgressWrap');
    const progressBar = $('clearanceUploadProgressBar');
    const progressLabel = $('clearanceUploadProgressLabel');
    const feedbackEl = $('clearanceDocFeedback');

    const tabEmployeeBtn = $('clearanceTabEmployee');
    const tabAllBtn = $('clearanceTabAll');
    const empTabCountEl = $('clearanceEmpTabCount');
    const allTabCountEl = $('clearanceAllTabCount');
    const searchInput = $('clearanceDocSearch');
    const refreshBtn = $('clearanceDocRefreshBtn');
    const liveStatusEl = $('clearanceLiveStatus');
    const listBody = $('clearanceDocsList');
    const statDocsEl = $('statClearanceDocs');

    const previewModalEl = $('clearancePreviewModal');
    const previewTitleEl = $('clearancePreviewTitle');
    const previewMetaEl = $('clearancePreviewMeta');
    const previewBodyEl = $('clearancePreviewBody');
    const previewOpenBtn = $('clearancePreviewOpenBtn');
    const previewDownloadBtn = $('clearancePreviewDownloadBtn');

    if (!uploadForm || !listBody) return;

    const previewModal = previewModalEl && window.bootstrap ? new bootstrap.Modal(previewModalEl) : null;
    const ALLOWED_EXTS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
    const MAX_BYTES = 20 * 1024 * 1024;
    const MAX_FILES = 10;

    let selectedFiles = [];
    let verifiedEmployee = cfg.initialEmployee || null;
    let activeScope = verifiedEmployee ? 'employee' : 'all';
    let lookupSeq = 0;
    let lookupTimer = null;
    let searchTimer = null;
    let isUploading = false;
    let isModalOpen = false;
    let lastPayloadSignature = '';

    const esc = (str) => String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');

    const formatBytes = (bytes) => {
      if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
      if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';
      return bytes + ' B';
    };

    const showFeedback = (type, msg) => {
      if (!feedbackEl) return;
      if (!msg) {
        feedbackEl.className = 'd-none';
        feedbackEl.innerHTML = '';
        return;
      }
      const icon = type === 'success' ? 'fa-circle-check' : (type === 'danger' ? 'fa-circle-exclamation' : 'fa-circle-info');
      feedbackEl.className = `alert alert-${type} py-2 px-3 mb-2 d-flex align-items-center justify-content-between gap-2`;
      feedbackEl.style.fontSize = '0.8rem';
      feedbackEl.innerHTML = `<span><i class="fa-solid ${icon} me-1"></i> ${esc(msg)}</span><button type="button" class="btn-close btn-sm" aria-label="Close"></button>`;
      const closeBtn = feedbackEl.querySelector('.btn-close');
      if (closeBtn) closeBtn.addEventListener('click', () => showFeedback('', ''));
    };

    const updateUploadButtonState = () => {
      if (!uploadBtn) return;
      const ready = Boolean(verifiedEmployee && verifiedEmployee.emp_id && selectedFiles.length > 0 && !isUploading);
      uploadBtn.disabled = !ready;
    };

    const renderVerifiedEmployee = () => {
      if (verifiedEmployee && verifiedEmployee.emp_id) {
        empPreviewEl.hidden = false;
        empPreviewEl.innerHTML = `
          <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="fa-solid fa-check-circle me-1"></i>Verified</span>
            <strong class="text-dark">${esc(verifiedEmployee.name)}</strong>
            <span class="profile-chip"><i class="fa-regular fa-id-badge text-primary"></i> ${esc(verifiedEmployee.emp_id)}</span>
            <span class="profile-chip"><i class="fa-solid fa-building text-info"></i> ${esc(verifiedEmployee.office || '')}${verifiedEmployee.department ? ' · ' + esc(verifiedEmployee.department) : ''}</span>
            ${verifiedEmployee.designation ? `<span class="profile-chip"><i class="fa-solid fa-briefcase text-secondary"></i> ${esc(verifiedEmployee.designation)}</span>` : ''}
          </div>
        `;
        empStatusEl.textContent = 'Ready to attach signed HR resignation / clearance form for this employee.';
        empStatusEl.className = 'form-text text-success';
        if (tabEmployeeBtn) {
          tabEmployeeBtn.hidden = false;
          tabEmployeeBtn.querySelector('.tab-emp-label').textContent = `Employee #${verifiedEmployee.emp_id}`;
        }
      } else {
        empPreviewEl.hidden = true;
        empPreviewEl.innerHTML = '';
        if (tabEmployeeBtn) tabEmployeeBtn.hidden = true;
        if (activeScope === 'employee') activeScope = 'all';
      }
      syncTabButtons();
      updateUploadButtonState();
    };

    const syncTabButtons = () => {
      if (tabEmployeeBtn) {
        tabEmployeeBtn.classList.toggle('active', activeScope === 'employee');
        tabEmployeeBtn.setAttribute('aria-pressed', activeScope === 'employee' ? 'true' : 'false');
      }
      if (tabAllBtn) {
        tabAllBtn.classList.toggle('active', activeScope === 'all');
        tabAllBtn.setAttribute('aria-pressed', activeScope === 'all' ? 'true' : 'false');
      }
    };

    const lookupEmployee = async (rawId, switchToEmpTab = true) => {
      const empId = String(rawId || '').trim();
      lookupSeq++;
      const seq = lookupSeq;
      if (!empId) {
        verifiedEmployee = null;
        empStatusEl.textContent = 'Enter Employee ID to attach signed clearance form(s).';
        empStatusEl.className = 'form-text text-muted';
        renderVerifiedEmployee();
        loadDocuments(true);
        return;
      }
      if (!/^[0-9]{1,10}$/.test(empId)) {
        verifiedEmployee = null;
        empStatusEl.textContent = 'Employee ID must be numeric (1–10 digits).';
        empStatusEl.className = 'form-text text-danger';
        renderVerifiedEmployee();
        return;
      }
      empStatusEl.textContent = 'Verifying employee from Manage Employees…';
      empStatusEl.className = 'form-text text-primary';
      try {
        const url = new URL('resign.php', location.href);
        url.search = new URLSearchParams({ doc_action: 'emp_lookup', emp_id: empId });
        const res = await fetch(url, { cache: 'no-store', headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (seq !== lookupSeq) return;
        if (!res.ok || !data.success) {
          throw new Error(data.message || 'Employee not found.');
        }
        verifiedEmployee = data.employee;
        if (switchToEmpTab) activeScope = 'employee';
        renderVerifiedEmployee();
        loadDocuments(true);
      } catch (err) {
        if (seq !== lookupSeq) return;
        verifiedEmployee = null;
        empStatusEl.textContent = err.message || 'Could not verify employee.';
        empStatusEl.className = 'form-text text-danger';
        renderVerifiedEmployee();
      }
    };

    const renderQueue = () => {
      if (!queueList) return;
      if (!selectedFiles.length) {
        queueList.innerHTML = '';
        queueList.hidden = true;
        updateUploadButtonState();
        return;
      }
      queueList.hidden = false;
      queueList.innerHTML = selectedFiles.map((file, index) => {
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        const isPdf = ext === 'pdf';
        const iconHtml = isPdf
          ? '<span class="doc-queue-thumb doc-thumb-pdf"><i class="fa-solid fa-file-pdf"></i></span>'
          : `<span class="doc-queue-thumb doc-thumb-img" data-queue-img="${index}"><i class="fa-regular fa-image"></i></span>`;
        return `
          <div class="doc-queue-item">
            ${iconHtml}
            <div class="doc-queue-meta">
              <div class="doc-queue-name" title="${esc(file.name)}">${esc(file.name)}</div>
              <small class="text-muted">${esc(ext.toUpperCase())} · ${esc(formatBytes(file.size))}</small>
            </div>
            <button type="button" class="btn btn-sm btn-link text-danger p-1 doc-queue-remove" data-remove-idx="${index}" title="Remove file">
              <i class="fa-solid fa-xmark"></i>
            </button>
          </div>
        `;
      }).join('');

      selectedFiles.forEach((file, index) => {
        if (file.type && file.type.startsWith('image/')) {
          const slot = queueList.querySelector(`[data-queue-img="${index}"]`);
          if (slot) {
            const reader = new FileReader();
            reader.onload = (ev) => {
              slot.innerHTML = `<img src="${ev.target.result}" alt="Preview">`;
            };
            reader.readAsDataURL(file);
          }
        }
      });

      queueList.querySelectorAll('.doc-queue-remove').forEach((btn) => {
        btn.addEventListener('click', () => {
          const idx = parseInt(btn.dataset.removeIdx, 10);
          if (!Number.isNaN(idx)) {
            selectedFiles.splice(idx, 1);
            renderQueue();
          }
        });
      });

      updateUploadButtonState();
    };

    const addFilesToQueue = (fileList) => {
      showFeedback('', '');
      const errors = [];
      for (const file of Array.from(fileList || [])) {
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (!ALLOWED_EXTS.includes(ext)) {
          errors.push(`"${file.name}" skipped (only PDF, JPG, PNG, WEBP allowed).`);
          continue;
        }
        if (file.size <= 0 || file.size > MAX_BYTES) {
          errors.push(`"${file.name}" skipped (must be under 20 MB).`);
          continue;
        }
        if (selectedFiles.length >= MAX_FILES) {
          errors.push(`Maximum ${MAX_FILES} files can be uploaded per batch.`);
          break;
        }
        const dup = selectedFiles.some((f) => f.name === file.name && f.size === file.size && f.lastModified === file.lastModified);
        if (!dup) selectedFiles.push(file);
      }
      if (errors.length) {
        showFeedback('warning', errors.join(' '));
      }
      if (fileInput) fileInput.value = '';
      renderQueue();
    };

    const updateStatsUI = (stats) => {
      if (!stats) return;
      if (statDocsEl) statDocsEl.textContent = String(stats.total_docs ?? 0);
      if (allTabCountEl) allTabCountEl.textContent = String(stats.total_docs ?? 0);
      if (empTabCountEl) empTabCountEl.textContent = String(stats.employee_doc_count ?? 0);
    };

    const openPreview = (doc) => {
      if (!previewModal) {
        window.open(doc.view_url, '_blank', 'noopener');
        return;
      }
      previewTitleEl.innerHTML = `<i class="fa-solid ${doc.is_pdf ? 'fa-file-pdf text-danger' : 'fa-file-image text-primary'} me-2"></i>${esc(doc.document_title)}`;
      previewMetaEl.innerHTML = `
        <span><strong>${esc(doc.emp_name || 'Employee')}</strong> (ID: ${esc(doc.emp_id)})</span>
        <span>· ${esc(doc.company_code)}${doc.department ? ' / ' + esc(doc.department) : ''}</span>
        <span>· ${esc(doc.original_file_name)} (${esc(doc.file_size_label)})</span>
        <span>· Uploaded by ${esc(doc.uploaded_by_name || doc.uploaded_by)} on ${esc(doc.uploaded_at_label)}</span>
      `;
      if (doc.is_pdf) {
        previewBodyEl.innerHTML = `<iframe src="${esc(doc.view_url)}" title="${esc(doc.original_file_name)}" style="width:100%;height:72vh;border:0;border-radius:8px;background:#f1f5f9;"></iframe>`;
      } else {
        previewBodyEl.innerHTML = `<div class="text-center p-2" style="max-height:72vh;overflow:auto;background:#0f172a0a;border-radius:8px;"><img src="${esc(doc.view_url)}" alt="${esc(doc.original_file_name)}" style="max-width:100%;max-height:68vh;object-fit:contain;border-radius:6px;box-shadow:0 4px 18px rgba(15,23,42,.12);"></div>`;
      }
      previewOpenBtn.href = doc.view_url;
      previewDownloadBtn.href = doc.download_url;
      previewModal.show();
    };

    const deleteDocument = async (doc) => {
      if (!window.confirm(`Delete "${doc.original_file_name}" for Employee #${doc.emp_id}? This cannot be undone.`)) {
        return;
      }
      showFeedback('', '');
      try {
        const fd = new FormData();
        fd.append('doc_action', 'delete');
        fd.append('csrf', csrf);
        fd.append('doc_id', String(doc.id));
        if (activeScope === 'employee' && verifiedEmployee) {
          fd.append('filter_emp_id', verifiedEmployee.emp_id);
        }
        fd.append('q', (searchInput && searchInput.value) || '');
        const res = await fetch('resign.php', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.success) {
          throw new Error(data.message || 'Could not delete document.');
        }
        showFeedback('success', data.message || 'Document deleted.');
        applyListResponse(data, true);
      } catch (err) {
        showFeedback('danger', err.message || 'Delete failed.');
      }
    };

    const renderDocuments = (docs) => {
      if (!docs || !docs.length) {
        const emptyText = activeScope === 'employee' && verifiedEmployee
          ? `No signed HR clearance form uploaded yet for ${verifiedEmployee.name} (ID: ${verifiedEmployee.emp_id}).`
          : 'No signed HR clearance forms uploaded yet. Upload a PDF or photo above to store it in real time.';
        listBody.innerHTML = `
          <div class="doc-empty-state">
            <i class="fa-regular fa-folder-open"></i>
            <div><strong>No clearance forms found</strong></div>
            <small class="text-muted">${esc(emptyText)}</small>
          </div>
        `;
        return;
      }

      listBody.innerHTML = docs.map((doc) => {
        const thumb = doc.is_image
          ? `<button type="button" class="doc-card-thumb doc-preview-trigger" data-doc-id="${doc.id}" title="Preview image"><img src="${esc(doc.view_url)}" alt="${esc(doc.original_file_name)}" loading="lazy"></button>`
          : `<button type="button" class="doc-card-thumb doc-card-thumb-pdf doc-preview-trigger" data-doc-id="${doc.id}" title="Preview PDF"><i class="fa-solid fa-file-pdf"></i><span>PDF</span></button>`;

        return `
          <div class="doc-record-card" data-record-id="${doc.id}">
            ${thumb}
            <div class="doc-record-info">
              <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                <strong class="text-dark doc-record-title">${esc(doc.document_title)}</strong>
                <span class="badge bg-light text-dark border font-monospace">${esc(doc.company_code)}</span>
                <span class="badge ${doc.is_pdf ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-primary-subtle text-primary border border-primary-subtle'}">${esc(doc.file_extension.toUpperCase())}</span>
              </div>
              <div class="doc-record-emp">
                <i class="fa-regular fa-user text-primary me-1"></i><strong>${esc(doc.emp_name || 'Employee')}</strong>
                <span class="text-muted">· ID: ${esc(doc.emp_id)}${doc.department ? ' · ' + esc(doc.department) : ''}</span>
              </div>
              <div class="doc-record-meta text-muted">
                <span title="${esc(doc.original_file_name)}"><i class="fa-solid fa-paperclip me-1"></i>${esc(doc.original_file_name)} (${esc(doc.file_size_label)})</span>
                <span>· <i class="fa-regular fa-clock me-1"></i>${esc(doc.uploaded_at_label)} by ${esc(doc.uploaded_by_name || doc.uploaded_by)}</span>
              </div>
              ${doc.remarks ? `<div class="doc-record-remarks"><i class="fa-regular fa-comment-dots me-1 text-secondary"></i>${esc(doc.remarks)}</div>` : ''}
            </div>
            <div class="doc-record-actions">
              <button type="button" class="btn btn-sm btn-outline-primary doc-preview-trigger" data-doc-id="${doc.id}" title="Preview">
                <i class="fa-regular fa-eye"></i> Preview
              </button>
              <a href="${esc(doc.download_url)}" class="btn btn-sm btn-outline-secondary" title="Download">
                <i class="fa-solid fa-download"></i>
              </a>
              <button type="button" class="btn btn-sm btn-outline-danger doc-delete-trigger" data-doc-id="${doc.id}" title="Delete">
                <i class="fa-regular fa-trash-can"></i>
              </button>
            </div>
          </div>
        `;
      }).join('');

      const byId = new Map(docs.map((d) => [String(d.id), d]));
      listBody.querySelectorAll('.doc-preview-trigger').forEach((btn) => {
        btn.addEventListener('click', () => {
          const doc = byId.get(String(btn.dataset.docId));
          if (doc) openPreview(doc);
        });
      });
      listBody.querySelectorAll('.doc-delete-trigger').forEach((btn) => {
        btn.addEventListener('click', () => {
          const doc = byId.get(String(btn.dataset.docId));
          if (doc) deleteDocument(doc);
        });
      });
    };

    const applyListResponse = (data, force = false) => {
      updateStatsUI(data.stats);
      const sig = JSON.stringify({ docs: data.documents || [], stats: data.stats || {}, scope: activeScope });
      if (force || sig !== lastPayloadSignature) {
        lastPayloadSignature = sig;
        renderDocuments(data.documents || []);
      }
      if (liveStatusEl && data.server_time) {
        liveStatusEl.textContent = `Live · Synced ${data.server_time}`;
      }
    };

    const loadDocuments = async (force = false) => {
      if (isUploading) return;
      try {
        const params = new URLSearchParams({ doc_action: 'list' });
        if (activeScope === 'employee' && verifiedEmployee && verifiedEmployee.emp_id) {
          params.set('emp_id', verifiedEmployee.emp_id);
        } else if (verifiedEmployee && verifiedEmployee.emp_id) {
          params.set('stats_emp_id', verifiedEmployee.emp_id);
        }
        const q = (searchInput && searchInput.value || '').trim();
        if (q) params.set('q', q);

        const url = new URL('resign.php', location.href);
        url.search = params;
        const res = await fetch(url, { cache: 'no-store', headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.message || 'Sync error');
        applyListResponse(data, force);
      } catch (err) {
        if (liveStatusEl) liveStatusEl.textContent = 'Sync retrying…';
      }
    };

    // Real-time XHR upload with live progress bar
    uploadForm.addEventListener('submit', (e) => {
      e.preventDefault();
      if (!verifiedEmployee || !verifiedEmployee.emp_id) {
        showFeedback('danger', 'Please enter and verify a valid Employee ID first.');
        return;
      }
      if (!selectedFiles.length) {
        showFeedback('danger', 'Please select at least one PDF or image file.');
        return;
      }
      showFeedback('', '');
      isUploading = true;
      updateUploadButtonState();
      if (progressWrap) progressWrap.hidden = false;
      if (progressBar) {
        progressBar.style.width = '5%';
        progressBar.setAttribute('aria-valuenow', '5');
      }
      if (progressLabel) progressLabel.textContent = 'Uploading… 5%';

      const fd = new FormData();
      fd.append('doc_action', 'upload');
      fd.append('csrf', csrf);
      fd.append('emp_id', verifiedEmployee.emp_id);
      fd.append('document_title', (titleInput && titleInput.value || '').trim());
      fd.append('remarks', (remarksInput && remarksInput.value || '').trim());
      if (activeScope === 'employee') fd.append('filter_emp_id', verifiedEmployee.emp_id);
      fd.append('q', (searchInput && searchInput.value || '').trim());
      selectedFiles.forEach((f) => fd.append('clearance_files[]', f, f.name));

      const xhr = new XMLHttpRequest();
      xhr.open('POST', 'resign.php', true);
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.upload.addEventListener('progress', (ev) => {
        if (ev.lengthComputable && progressBar && progressLabel) {
          const pct = Math.min(99, Math.round((ev.loaded / ev.total) * 100));
          progressBar.style.width = pct + '%';
          progressBar.setAttribute('aria-valuenow', String(pct));
          progressLabel.textContent = `Uploading… ${pct}%`;
        }
      });
      xhr.addEventListener('load', () => {
        isUploading = false;
        if (progressBar && progressLabel) {
          progressBar.style.width = '100%';
          progressBar.setAttribute('aria-valuenow', '100');
          progressLabel.textContent = 'Completed';
        }
        setTimeout(() => { if (progressWrap) progressWrap.hidden = true; }, 600);
        try {
          const data = JSON.parse(xhr.responseText || '{}');
          if (xhr.status >= 200 && xhr.status < 300 && data.success) {
            selectedFiles = [];
            renderQueue();
            if (remarksInput) remarksInput.value = '';
            showFeedback('success', data.message || 'Clearance form uploaded successfully.');
            applyListResponse(data, true);
          } else {
            showFeedback('danger', data.message || 'Upload failed.');
          }
        } catch (parseErr) {
          showFeedback('danger', 'Unexpected server response during upload.');
        }
        updateUploadButtonState();
      });
      xhr.addEventListener('error', () => {
        isUploading = false;
        if (progressWrap) progressWrap.hidden = true;
        showFeedback('danger', 'Network error while uploading file.');
        updateUploadButtonState();
      });
      xhr.send(fd);
    });

    // Drag & Drop + File Picker events
    if (dropZone && fileInput) {
      dropZone.addEventListener('click', (ev) => {
        if (ev.target.closest('button')) return;
        fileInput.click();
      });
      dropZone.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter' || ev.key === ' ') {
          ev.preventDefault();
          fileInput.click();
        }
      });
      ['dragenter', 'dragover'].forEach((evt) => {
        dropZone.addEventListener(evt, (ev) => {
          ev.preventDefault();
          ev.stopPropagation();
          dropZone.classList.add('is-dragover');
        });
      });
      ['dragleave', 'drop'].forEach((evt) => {
        dropZone.addEventListener(evt, (ev) => {
          ev.preventDefault();
          ev.stopPropagation();
          dropZone.classList.remove('is-dragover');
        });
      });
      dropZone.addEventListener('drop', (ev) => {
        addFilesToQueue(ev.dataTransfer && ev.dataTransfer.files);
      });
      fileInput.addEventListener('change', () => {
        addFilesToQueue(fileInput.files);
      });
    }

    // Employee live lookup events
    if (empIdInput) {
      empIdInput.addEventListener('input', () => {
        clearTimeout(lookupTimer);
        lookupTimer = setTimeout(() => lookupEmployee(empIdInput.value, true), 350);
      });
      empIdInput.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter') {
          ev.preventDefault();
          clearTimeout(lookupTimer);
          lookupEmployee(empIdInput.value, true);
        }
      });
    }
    if (empLookupBtn) {
      empLookupBtn.addEventListener('click', () => {
        clearTimeout(lookupTimer);
        lookupEmployee(empIdInput ? empIdInput.value : '', true);
      });
    }

    // Tabs, Search, Refresh
    if (tabEmployeeBtn) {
      tabEmployeeBtn.addEventListener('click', () => {
        if (!verifiedEmployee) return;
        activeScope = 'employee';
        syncTabButtons();
        loadDocuments(true);
      });
    }
    if (tabAllBtn) {
      tabAllBtn.addEventListener('click', () => {
        activeScope = 'all';
        syncTabButtons();
        loadDocuments(true);
      });
    }
    if (searchInput) {
      searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => loadDocuments(true), 250);
      });
    }
    if (refreshBtn) {
      refreshBtn.addEventListener('click', () => loadDocuments(true));
    }

    if (previewModalEl) {
      previewModalEl.addEventListener('shown.bs.modal', () => { isModalOpen = true; });
      previewModalEl.addEventListener('hidden.bs.modal', () => {
        isModalOpen = false;
        if (previewBodyEl) previewBodyEl.innerHTML = '';
      });
    }

    // Initial render & real-time 10s sync
    renderVerifiedEmployee();
    if (cfg.initialDocs) {
      applyListResponse({
        documents: cfg.initialDocs,
        stats: cfg.initialStats,
        server_time: cfg.serverTime || '',
      }, true);
    } else {
      loadDocuments(true);
    }

    setInterval(() => {
      if (!document.hidden && !isUploading && !isModalOpen) {
        loadDocuments(false);
      }
    }, 10000);
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden && !isUploading && !isModalOpen) {
        loadDocuments(false);
      }
    });
  });
})();
