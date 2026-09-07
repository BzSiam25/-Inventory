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
<input type="hidden" name="stock_in_id" id="stock_in_id" value="">
<input type="hidden" name="stock_in_product_id" id="stock_in_product_id" value="">
<input type="hidden" name="stock_in_ref_serial" id="stock_in_ref_serial" value="">

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Convert static brand_model <input> into a <select> so the stock-in
    // dropdown population + auto-fill works on every category entry form.
    var brandInput = document.getElementById('brand_model');
    if (brandInput && brandInput.tagName === 'INPUT') {
        var brandParent = brandInput.parentElement;
        var brandSel = document.createElement('select');
        brandSel.id = 'brand_model';
        brandSel.name = 'brand_model';
        brandSel.className = brandInput.className === 'form-select' ? 'form-select' : 'form-control form-select';
        var ph = document.createElement('option');
        ph.value = '';
        ph.textContent = '-- Select Brand/Model from Stock In --';
        brandSel.appendChild(ph);
        if (brandInput.value) {
            var cur = document.createElement('option');
            cur.value = brandInput.value;
            cur.textContent = brandInput.value;
            cur.selected = true;
            brandSel.appendChild(cur);
        }
        brandParent.replaceChild(brandSel, brandInput);
    }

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
            if (val === null || val === undefined || val === '') return;
            var el = document.getElementById(idOrName) || document.querySelector('[name="' + idOrName + '"]');
            if (el) el.value = val;
        }

        // 1. Dynamic loop over all properties in item object
        Object.keys(item).forEach(function(key) {
            if (item[key] !== null && item[key] !== undefined && item[key] !== '') {
                setVal(key, item[key]);
                var normKey = key.toLowerCase().replace(/[^a-z0-9]/g, '_');
                setVal(normKey, item[key]);
            }
        });

        // Brand / Model fallbacks
        if (item.brand_model) setVal('brand_model', item.brand_model);
        if (item.product_name && (!document.getElementById('brand_model') || !document.getElementById('brand_model').value)) {
            setVal('brand_model', item.product_name);
        }
        if (item.prd_serial_number) setVal('prd_serial_number', item.prd_serial_number);
        if (item.unique_code || item.unique_id) {
            var uCode = item.unique_code || item.unique_id;
            setVal('unique_code', uCode);
            var uInput = document.getElementById('unique_code_input');
            if (uInput && !uInput.classList.contains('d-none')) {
                uInput.value = uCode;
            }
        }

        // 2. Dynamic specification string parser for formatted key-value pairs
        if (item.specification) {
            setVal('specification', item.specification);

            var specParts = item.specification.split('|');
            specParts.forEach(function(part) {
                var kv = part.split(':');
                if (kv.length >= 2) {
                    var keyRaw = kv[0].trim();
                    var val = kv.slice(1).join(':').trim();
                    var key = keyRaw.toLowerCase();

                    // Direct & normalized setting
                    setVal(keyRaw, val);
                    var normKey = keyRaw.toLowerCase().replace(/[^a-z0-9]/g, '_');
                    setVal(normKey, val);

                    // Fuzzy / Keyword pattern matching for all category fields
                    if (/processor/i.test(key)) setVal('processor', val);
                    else if (/ram/i.test(key)) setVal('ram', val);
                    else if (/display/i.test(key)) setVal('display_size', val);
                    else if (/nvme|nv\b/i.test(key)) { setVal('nv', val); setVal('nvme', val); }
                    else if (/ssd/i.test(key)) setVal('ssd', val);
                    else if (/hdd/i.test(key)) setVal('hdd', val);
                    else if (/brand|model/i.test(key)) setVal('brand_model', val);
                    else if (/motherboard/i.test(key)) setVal('motherboard', val);
                    else if (/casing/i.test(key)) setVal('casing', val);
                    else if (/psu|power/i.test(key)) setVal('psu', val);
                    else if (/graphics|gpu/i.test(key)) setVal('graphics_card', val);
                    else if (/keyboard|mouse/i.test(key)) setVal('keyboard_mouse', val);
                    else if (/color|b_w|bw/i.test(key)) setVal('color_bw', val);
                    else if (/toner|cart/i.test(key)) { setVal('toner_cartiage', val); setVal('toner_cartridge', val); }
                    else if (/mode/i.test(key)) setVal('mode', val);
                    else if (/channel/i.test(key)) setVal('channel', val);
                    else if (/port/i.test(key)) setVal('port_count', val);
                    else if (/camera/i.test(key)) setVal('camera_type', val);
                }
            });
        }

        // 3. Purchase & Warranty info
        if (item.purchase_from_vendor || item.purchase_from) setVal('purchase_from_vendor', item.purchase_from_vendor || item.purchase_from);
        if (item.purchase_from_vendor || item.purchase_from) setVal('purchase_from', item.purchase_from_vendor || item.purchase_from);
        if (item.purchase_date || item.sr_date) setVal('purchase_date', (item.purchase_date || item.sr_date).split(' ')[0]);
        if (item.replacement_warranty) setVal('replacement_warranty', item.replacement_warranty);
        if (item.service_warranty) setVal('service_warranty', item.service_warranty);
        if (item.warranty_period || item.replacement_warranty) setVal('warranty_period', item.warranty_period || item.replacement_warranty);

        // 4. User Details
        if (item.purchased_for_user || item.purchase_for_user) setVal('purchased_for_user', item.purchased_for_user || item.purchase_for_user);
        if (item.purchased_for_user_id) setVal('purchased_for_user_id', item.purchased_for_user_id);
        if (item.purchased_user_designation || item.purchased_for_user_designation) setVal('purchased_for_user_designation', item.purchased_user_designation || item.purchased_for_user_designation);
        if (item.purchased_user_dept || item.purchased_for_dept) setVal('purchased_for_dept', item.purchased_user_dept || item.purchased_for_dept);
        if (item.purchased_user_section || item.purchased_for_user_section) setVal('purchased_for_user_section', item.purchased_user_section || item.purchased_for_user_section);
        if (item.existing_user_company || item.purchased_for_user_company) setVal('purchased_for_user_company', item.existing_user_company || item.purchased_for_user_company);

        if (item.stock_in_id) setVal('stock_in_id', item.stock_in_id);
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
                            var tag = item.purbani_serial_number || item.prd_serial_number || ('Item #' + (idx + 1));
                            var brand = item.brand_model || 'Unspecified Model';
                            var mfgSn = item.prd_serial_number ? (' [S/N: ' + item.prd_serial_number + ']') : '';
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
