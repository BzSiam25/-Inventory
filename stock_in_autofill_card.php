<?php
// stock_in_autofill_card.php
// Reusable Component for Category Entry Forms
?>
<!-- Stock In Available Items Dynamic Selector Card -->
<div class="col-12 mb-2">
  <div class="card border-primary shadow-sm" style="background: linear-gradient(135deg, #f8fafc 0%, #edf2f7 100%); border-radius: 8px;">
    <div class="card-body p-2 d-flex align-items-center justify-content-between flex-wrap gap-2">
      <div class="d-flex align-items-center gap-2 flex-grow-1">
        <span class="fw-bold text-primary" style="font-size: 0.85rem; white-space: nowrap;">
          <i class="fas fa-boxes me-1"></i> Stock In Available Items:
        </span>
        <select id="stock_in_item_selector" class="form-select form-select-sm border-primary fw-bold" style="max-width: 550px;">
          <option value="">-- Choose Stocked-In Item (Auto-fill Specs & Purchase Info) --</option>
        </select>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span id="stock_in_count_badge" class="badge bg-primary px-2 py-1">0 Available</span>
        <button type="button" id="btn_clear_stock_autofill" class="btn btn-sm btn-outline-secondary py-0" style="font-size: 0.75rem; display: none;">
          <i class="fas fa-undo me-1"></i> Reset
        </button>
      </div>
    </div>
  </div>
</div>
<input type="hidden" name="stock_in_product_id" id="stock_in_product_id" value="">
<input type="hidden" name="stock_in_ref_serial" id="stock_in_ref_serial" value="">

<script>
document.addEventListener('DOMContentLoaded', function() {
    var selector = document.getElementById('stock_in_item_selector');
    var brandModelSelect = document.getElementById('brand_model');
    var badge = document.getElementById('stock_in_count_badge');
    var resetBtn = document.getElementById('btn_clear_stock_autofill');

    var category = "<?= htmlspecialchars($category ?? '') ?>";
    var company = "<?= htmlspecialchars($company_code ?? '') ?>";

    function applyAutoFill(item) {
        if (!item) return;
        if (resetBtn) resetBtn.style.display = 'inline-block';

        function setVal(idOrName, val) {
            if (val === null || val === undefined) return;
            var el = document.getElementById(idOrName) || document.querySelector('[name="' + idOrName + '"]');
            if (el) el.value = val;
        }

        if (item.brand_model) setVal('brand_model', item.brand_model);
        if (item.serial_number) setVal('serial_number', item.serial_number);
        if (item.unique_code) {
            setVal('unique_code', item.unique_code);
            var uInput = document.getElementById('unique_code_input');
            if (uInput && !uInput.classList.contains('d-none')) {
                uInput.value = item.unique_code;
            }
        }
        if (item.processor) setVal('processor', item.processor);
        if (item.ram) setVal('ram', item.ram);
        if (item.nv) setVal('nv', item.nv);
        if (item.ssd) setVal('ssd', item.ssd);
        if (item.hdd) setVal('hdd', item.hdd);
        if (item.display_size) setVal('display_size', item.display_size);
        if (item.specification) setVal('specification', item.specification);
        if (item.purchase_from_vendor || item.purchase_from) setVal('purchase_from_vendor', item.purchase_from_vendor || item.purchase_from);
        if (item.purchase_from_vendor || item.purchase_from) setVal('purchase_from', item.purchase_from_vendor || item.purchase_from);
        if (item.purchase_date || item.sr_date) setVal('purchase_date', item.purchase_date || item.sr_date);
        if (item.replacement_warranty) setVal('replacement_warranty', item.replacement_warranty);
        if (item.service_warranty) setVal('service_warranty', item.service_warranty);
        if (item.warranty_period || item.replacement_warranty) setVal('warranty_period', item.warranty_period || item.replacement_warranty);
        if (item.product_id) setVal('stock_in_product_id', item.product_id);
        if (item.purbani_serial_number) setVal('stock_in_ref_serial', item.purbani_serial_number);
    }

    function loadStockInItems(selectedCompany) {
        var comp = selectedCompany || company;
        fetch('get_stock_in_assets.php?category=' + encodeURIComponent(category) + '&company=' + encodeURIComponent(comp))
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (data.status === 'success' && data.items) {
                    if (selector) {
                        selector.innerHTML = '<option value="">-- Choose Stocked-In Item (Auto-fill Specs & Purchase Info) --</option>';
                    }
                    if (brandModelSelect && brandModelSelect.tagName === 'SELECT') {
                        brandModelSelect.innerHTML = '<option value="">-- Select Brand/Model from Stock In --</option>';
                    }

                    if (data.items.length > 0) {
                        if (badge) {
                            badge.textContent = data.items.length + ' Available in Stock';
                            badge.className = 'badge bg-success px-2 py-1';
                        }

                        data.items.forEach(function(item, idx) {
                            var tag = item.purbani_serial_number || item.serial_number || ('Item #' + (idx + 1));
                            var brand = item.brand_model || 'Unspecified Model';
                            var mfgSn = item.serial_number ? (' [S/N: ' + item.serial_number + ']') : '';
                            var itemJson = JSON.stringify(item);

                            if (selector) {
                                var opt = document.createElement('option');
                                opt.value = itemJson;
                                opt.textContent = tag + ' - ' + brand + mfgSn;
                                selector.appendChild(opt);
                            }

                            if (brandModelSelect && brandModelSelect.tagName === 'SELECT') {
                                var optBm = document.createElement('option');
                                optBm.value = brand;
                                optBm.dataset.item = itemJson;
                                optBm.textContent = brand + ' (' + tag + ')';
                                brandModelSelect.appendChild(optBm);
                            }
                        });
                    } else {
                        if (badge) {
                            badge.textContent = '0 Available in Stock';
                            badge.className = 'badge bg-secondary px-2 py-1';
                        }
                    }
                }
            })
            .catch(function(err) { console.error('Error fetching stock in items:', err); });
    }

    loadStockInItems(company);

    var companySelect = document.getElementById('company_code');
    if (companySelect) {
        companySelect.addEventListener('change', function() {
            loadStockInItems(this.value);
        });
    }

    if (selector) {
        selector.addEventListener('change', function() {
            if (!this.value) {
                if (resetBtn) resetBtn.style.display = 'none';
                return;
            }
            try {
                var item = JSON.parse(this.value);
                applyAutoFill(item);
            } catch(e) { console.error('Error parsing stock in item:', e); }
        });
    }

    if (brandModelSelect && brandModelSelect.tagName === 'SELECT') {
        brandModelSelect.addEventListener('change', function() {
            var selectedOpt = this.options[this.selectedIndex];
            if (selectedOpt && selectedOpt.dataset && selectedOpt.dataset.item) {
                try {
                    var item = JSON.parse(selectedOpt.dataset.item);
                    applyAutoFill(item);
                } catch(e) { console.error('Error parsing brand model item:', e); }
            }
        });
    }

    if (resetBtn) {
        resetBtn.addEventListener('click', function() {
            if (selector) selector.value = '';
            if (resetBtn) resetBtn.style.display = 'none';
        });
    }
});
</script>
