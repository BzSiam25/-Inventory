/**
 * Due Product Tracking & Management - Modern Front-End Engine
 * Vanilla JS - No external dependencies - No inline event handlers
 */

document.addEventListener('DOMContentLoaded', () => {
    initLiveSearch();
    initFilterSelects();
    initReceiveDialog();
});

/**
 * Toast Notification System
 */
function showDueToast(message, type = 'success') {
    let container = document.getElementById('dueToastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'dueToastContainer';
        container.className = 'due-toast-container';
        container.setAttribute('aria-live', 'polite');
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `due-toast due-toast-${type}`;
    
    const iconClass = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
    toast.innerHTML = `<i class="fas ${iconClass}"></i><span>${escapeHtml(message)}</span>`;
    
    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(-8px)';
        toast.style.transition = 'opacity 0.25s ease, transform 0.25s ease';
        setTimeout(() => toast.remove(), 260);
    }, 4000);
}

/**
 * Instant Client-Side Search with 300ms Debounce
 */
function initLiveSearch() {
    const searchInput = document.getElementById('dueSearchInput');
    const rows = document.querySelectorAll('.due-row-card');
    const emptyState = document.getElementById('dueClientEmptyState');
    const countDisplay = document.getElementById('dueVisibleCount');
    const totalCount = rows.length;

    if (!searchInput) return;

    let debounceTimer = null;

    searchInput.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            const query = searchInput.value.toLowerCase().trim();
            let visibleCount = 0;

            rows.forEach(row => {
                const text = row.getAttribute('data-search-text') || row.innerText.toLowerCase();
                if (!query || text.includes(query)) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            if (emptyState) {
                if (visibleCount === 0 && totalCount > 0) {
                    emptyState.style.display = 'flex';
                } else {
                    emptyState.style.display = 'none';
                }
            }

            if (countDisplay) {
                countDisplay.textContent = visibleCount;
            }
        }, 300);
    });

    // Submitting the form (e.g. hitting Enter) performs full server search
    const form = searchInput.closest('form');
    if (form) {
        form.addEventListener('submit', () => {
            // Allows normal server-side GET query submission
        });
    }
}

/**
 * Filter Dropdowns Auto-Submit / Navigation
 */
function initFilterSelects() {
    const companySelect = document.getElementById('companyFilterSelect');
    if (companySelect) {
        companySelect.addEventListener('change', () => {
            const form = companySelect.closest('form');
            if (form) {
                form.submit();
            }
        });
    }

    const perPageSelect = document.getElementById('perPageSelect');
    if (perPageSelect) {
        perPageSelect.addEventListener('change', (e) => {
            const url = e.target.value;
            if (url) {
                window.location.href = url;
            }
        });
    }
}

/**
 * Native <dialog> Modal Management & AJAX Receiving
 */
function initReceiveDialog() {
    const dialog = document.getElementById('receiveDialog');
    if (!dialog) return;

    const closeBtn = dialog.querySelector('.due-dialog-close');
    const cancelBtn = document.getElementById('dialogCancelBtn');
    const receiveForm = document.getElementById('receiveDialogForm');
    const confirmBtn = document.getElementById('dialogConfirmBtn');

    // Close triggers
    if (closeBtn) {
        closeBtn.addEventListener('click', () => dialog.close());
    }
    if (cancelBtn) {
        cancelBtn.addEventListener('click', () => dialog.close());
    }

    // Backdrop click to close
    dialog.addEventListener('click', (e) => {
        const rect = dialog.getBoundingClientRect();
        const isInDialog = (
            rect.top <= e.clientY && e.clientY <= rect.top + rect.height &&
            rect.left <= e.clientX && e.clientX <= rect.left + rect.width
        );
        if (!isInDialog) {
            dialog.close();
        }
    });

    // Listen to all receive action buttons
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-action="open-receive"]');
        if (!btn) return;

        e.preventDefault();

        const reqId = btn.getAttribute('data-req-id') || '';
        const itemId = btn.getAttribute('data-item-id') || '';
        const itemName = btn.getAttribute('data-item-name') || 'Item';
        const itemSpec = btn.getAttribute('data-item-spec') || '';
        const dueQty = parseInt(btn.getAttribute('data-due-qty') || '1', 10);
        const reqQty = parseInt(btn.getAttribute('data-req-qty') || '1', 10);
        const recvQty = parseInt(btn.getAttribute('data-recv-qty') || '0', 10);
        const requester = btn.getAttribute('data-beneficiary') || 'Requester';
        const empId = btn.getAttribute('data-emp-id') || '';
        const dept = btn.getAttribute('data-dept') || '';
        const company = btn.getAttribute('data-company') || 'HO';

        // Populate Dialog Info
        document.getElementById('dialog_req_id').value = reqId;
        
        const previewTitle = document.getElementById('dialog_item_title');
        if (previewTitle) previewTitle.textContent = itemName;

        const previewMeta = document.getElementById('dialog_item_meta');
        if (previewMeta) {
            const specText = itemSpec ? ` • ${itemSpec}` : '';
            previewMeta.textContent = `${reqId}${specText} • Requester: ${requester} ${empId ? '(' + empId + ')' : ''}`;
        }

        const previewProgress = document.getElementById('dialog_item_progress');
        if (previewProgress) {
            previewProgress.textContent = `${recvQty} of ${reqQty} received • ${dueQty} remaining due`;
        }

        // Render dynamic quantity & unit price inputs for this item
        const inputContainer = document.getElementById('dialog_items_container');
        if (inputContainer) {
            inputContainer.innerHTML = `
                <div class="due-form-row">
                    <div class="due-form-group">
                        <label class="due-form-label" for="dialog_recv_qty">
                            Quantity to receive now <span style="color:var(--color-danger)">*</span>
                        </label>
                        <input type="number" 
                               name="receiving_now[${itemId}]" 
                               id="dialog_recv_qty"
                               class="due-form-control" 
                               min="1" 
                               max="${dueQty}" 
                               value="${dueQty}" 
                               required
                               data-max="${dueQty}"
                               data-item-name="${escapeHtml(itemName)}">
                        <div class="text-muted" style="font-size:11px; margin-top:3px;">
                            Enter quantity between 1 and ${dueQty}
                        </div>
                    </div>
                    <div class="due-form-group">
                        <label class="due-form-label" for="dialog_unit_price">
                            Unit price (optional)
                        </label>
                        <input type="number" 
                               step="0.01" 
                               min="0" 
                               name="unit_price[${itemId}]" 
                               id="dialog_unit_price"
                               class="due-form-control" 
                               placeholder="0.00">
                    </div>
                </div>
            `;
        }

        // Target branch select/input
        const companySelect = document.getElementById('dialog_company_code');
        if (companySelect && companySelect.tagName === 'SELECT') {
            companySelect.value = company;
        }

        dialog.showModal();

        // Reset invoice upload field and filename display
        const invoiceInput = document.getElementById('payment_invoice');
        const invoiceFileName = document.getElementById('invoiceFileName');
        const invoiceFileNameText = document.getElementById('invoiceFileNameText');
        if (invoiceInput) {
            invoiceInput.value = '';
        }
        if (invoiceFileName) {
            invoiceFileName.classList.remove('is-visible');
        }
        if (invoiceFileNameText) {
            invoiceFileNameText.textContent = '';
        }

        // Show selected filename on change
        if (invoiceInput && invoiceFileName && invoiceFileNameText) {
            invoiceInput.onchange = () => {
                const file = invoiceInput.files[0];
                if (file) {
                    invoiceFileNameText.textContent = file.name;
                    invoiceFileName.classList.add('is-visible');
                } else {
                    invoiceFileName.classList.remove('is-visible');
                    invoiceFileNameText.textContent = '';
                }
            };
        }

        // Focus & select quantity input for quick editing
        setTimeout(() => {
            const qtyInput = document.getElementById('dialog_recv_qty');
            if (qtyInput) {
                qtyInput.focus();
                qtyInput.select();
            }
        }, 100);
    });

    // Handle AJAX Form Submission
    if (receiveForm) {
        receiveForm.addEventListener('submit', async (e) => {
            e.preventDefault();

            const qtyInput = document.getElementById('dialog_recv_qty');
            if (!qtyInput) return;

            const qtyVal = parseInt(qtyInput.value, 10);
            const maxVal = parseInt(qtyInput.getAttribute('data-max') || '1', 10);
            const itemName = qtyInput.getAttribute('data-item-name') || 'Item';

            if (isNaN(qtyVal) || qtyVal < 1) {
                showDueToast('Please enter a valid receiving quantity of at least 1.', 'error');
                qtyInput.focus();
                return;
            }

            if (qtyVal > maxVal) {
                showDueToast(`Quantity ${qtyVal} exceeds remaining due balance (${maxVal}).`, 'error');
                qtyInput.focus();
                return;
            }

            // Disable button during processing
            if (confirmBtn) {
                confirmBtn.disabled = true;
                confirmBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
            }

            const formData = new FormData(receiveForm);

            try {
                const response = await fetch('due_products.php', {
                    method: 'POST',
                    body: formData
                });

                if (response.ok) {
                    const responseText = await response.text();
                    
                    // Check if server session set an error message in HTML
                    if (responseText.includes('alert-danger') && responseText.includes('Failed to process receipt')) {
                        // Extract error text if possible
                        const match = responseText.match(/alert-danger[^>]*>[\s\S]*?<div>(.*?)<\/div>/i);
                        const errorMsg = match ? match[1].replace(/<[^>]*>/g, '').trim() : 'Server reported an error during receiving.';
                        showDueToast(errorMsg, 'error');
                        if (confirmBtn) {
                            confirmBtn.disabled = false;
                            confirmBtn.innerHTML = '<i class="fas fa-check-circle"></i> Confirm &amp; Push to Stock-In';
                        }
                    } else {
                        // Success!
                        dialog.close();
                        showDueToast(`Received ${qtyVal} x ${itemName}`, 'success');
                        
                        // Briefly pause so user sees the toast, then reload page
                        setTimeout(() => {
                            window.location.reload();
                        }, 900);
                    }
                } else {
                    showDueToast(`Server returned error (${response.status}). Please try again.`, 'error');
                    if (confirmBtn) {
                        confirmBtn.disabled = false;
                        confirmBtn.innerHTML = '<i class="fas fa-check-circle"></i> Confirm &amp; Push to Stock-In';
                    }
                }
            } catch (err) {
                showDueToast('Network error while processing receipt.', 'error');
                if (confirmBtn) {
                    confirmBtn.disabled = false;
                    confirmBtn.innerHTML = '<i class="fas fa-check-circle"></i> Confirm &amp; Push to Stock-In';
                }
            }
        });
    }
}

/**
 * HTML Escaping helper
 */
function escapeHtml(str) {
    if (!str) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}
