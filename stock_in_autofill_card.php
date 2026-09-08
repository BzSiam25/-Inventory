<?php
// stock_in_autofill_card.php
// Reusable Component for Category Entry Forms
$current_page_cat = basename($_SERVER['PHP_SELF'], '.php');
$card_category = $category ?? '';
if (empty($card_category) || $card_category === 'category_template') {
    $card_category = $table_name ?? '';
}
if (empty($card_category) || $card_category === 'category_template') {
    $card_category = ($current_page_cat !== 'category_template' && $current_page_cat !== 'item') ? $current_page_cat : ($_GET['category'] ?? '');
}
$card_company = $company_code ?? ($short_code ?? ($_GET['company'] ?? ''));
?>
<!-- Stock In Available Items Dynamic Selector Card -->
<div class="col-12 mb-3">
  <div class="card border-primary shadow-sm" style="background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%); border-radius: 8px; border: 1.5px solid #0284c7 !important;">
    <div class="card-body p-2 d-flex align-items-center justify-content-between flex-wrap gap-2">
      <div class="d-flex align-items-center gap-2 flex-grow-1">
        <span class="fw-bold text-primary" style="font-size: 0.88rem; white-space: nowrap;">
          <i class="fas fa-boxes me-1"></i> Stock In Available Items:
        </span>
        <select id="stock_in_item_selector" class="form-select form-select-sm border-primary fw-bold" style="max-width: 550px; background-color: #ffffff;">
          <option value="">-- Choose Stocked-In Item (Auto-fill Specs & Purchase Info) --</option>
        </select>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span id="stock_in_count_badge" class="badge bg-secondary px-2 py-1">0 Available</span>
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
    var rawCategory = "<?= htmlspecialchars($card_category ?? '') ?>";
    var rawCompany = "<?= htmlspecialchars($card_company ?? '') ?>";

    var urlParams = new URLSearchParams(window.location.search);
    var category = rawCategory || urlParams.get('category') || window.location.pathname.split('/').pop().replace('.php', '') || '';
    var company = rawCompany || urlParams.get('company') || (document.getElementById('company_code') ? document.getElementById('company_code').value : '') || '';

    var selector = document.getElementById('stock_in_item_selector');
    var badge = document.getElementById('stock_in_count_badge');
    var resetBtn = document.getElementById('btn_clear_stock_autofill');

    // Setup Brand/Model select container
    var brandInput = document.getElementById('brand_model');
    var brandSelect = null;

    if (brandInput && brandInput.tagName === 'INPUT') {
        var brandParent = brandInput.parentElement;
        brandSelect = document.createElement('select');
        brandSelect.id = 'brand_model';
        brandSelect.name = 'brand_model';
        brandSelect.className = brandInput.className === 'form-select' ? 'form-select' : 'form-control form-select';
        
        var ph = document.createElement('option');
        ph.value = '';
        ph.textContent = '-- Select Brand/Model from Stock In --';
        brandSelect.appendChild(ph);

        if (brandInput.value) {
            var cur = document.createElement('option');
            cur.value = brandInput.value;
            cur.textContent = brandInput.value;
            cur.selected = true;
            brandSelect.appendChild(cur);
        }

        var optManual = document.createElement('option');
        optManual.value = '__manual__';
        optManual.textContent = '+ Enter Custom Brand/Model (Manual)...';
        brandSelect.appendChild(optManual);

        brandParent.replaceChild(brandSelect, brandInput);
    } else if (brandInput && brandInput.tagName === 'SELECT') {
        brandSelect = brandInput;
    }

    function setVal(idOrName, val) {
        if (val === null || val === undefined || val === '') return;
        var els = document.querySelectorAll('#' + idOrName + ', [name="' + idOrName + '"]');
        els.forEach(function(el) {
            if (el.tagName === 'SELECT') {
                var found = false;
                for (var i = 0; i < el.options.length; i++) {
                    if (el.options[i].value == val || el.options[i].textContent.trim().toLowerCase() == String(val).trim().toLowerCase()) {
                        el.selectedIndex = i;
                        found = true;
                        break;
                    }
                }
                if (!found && val) {
                    var opt = document.createElement('option');
                    opt.value = val;
                    opt.textContent = val;
                    opt.selected = true;
                    el.appendChild(opt);
                }
                try { el.dispatchEvent(new Event('change')); } catch(e) {}
            } else if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
                el.value = val;
                try { el.dispatchEvent(new Event('input')); } catch(e) {}
            }
        });
    }

    function applyAutoFill(item) {
        if (!item) return;
        if (resetBtn) resetBtn.style.display = 'inline-block';

        // 1. Direct and normalized property assignment
        Object.keys(item).forEach(function(key) {
            if (item[key] !== null && item[key] !== undefined && item[key] !== '') {
                setVal(key, item[key]);
                var normKey = key.toLowerCase().replace(/[^a-z0-9]/g, '_');
                setVal(normKey, item[key]);
            }
        });

        // 2. Core Identifiers & Brand/Model
        var brand = item.brand_model || item.product_name || '';
        if (brand) {
            if (brandSelect && brandSelect.tagName === 'SELECT') {
                var matched = false;
                for (var i = 0; i < brandSelect.options.length; i++) {
                    if (brandSelect.options[i].value === brand) {
                        brandSelect.selectedIndex = i;
                        matched = true;
                        break;
                    }
                }
                if (!matched) {
                    var optB = document.createElement('option');
                    optB.value = brand;
                    optB.textContent = brand;
                    optB.selected = true;
                    brandSelect.appendChild(optB);
                }
            } else {
                setVal('brand_model', brand);
            }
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

        // 3. Dynamic Specification string parser
        if (item.specification) {
            setVal('specification', item.specification);

            var rawParts = item.specification.split(/[|\n]/);
            rawParts.forEach(function(part) {
                var kv = part.split(/[:=]/);
                if (kv.length >= 2) {
                    var keyRaw = kv[0].trim();
                    var val = kv.slice(1).join(':').trim();
                    if (!val) return;
                    var key = keyRaw.toLowerCase().replace(/[^a-z0-9]/g, '_');

                    setVal(keyRaw, val);
                    setVal(key, val);

                    if (/processor|cpu/i.test(key)) setVal('processor', val);
                    else if (/ram|memory/i.test(key)) setVal('ram', val);
                    else if (/display|screen|monitor/i.test(key)) setVal('display_size', val);
                    else if (/nvme|nv\b/i.test(key)) { setVal('nv', val); setVal('nvme', val); }
                    else if (/ssd/i.test(key)) setVal('ssd', val);
                    else if (/hdd|hard_disk/i.test(key)) setVal('hdd', val);
                    else if (/motherboard|mb/i.test(key)) setVal('motherboard', val);
                    else if (/casing|chassis/i.test(key)) setVal('casing', val);
                    else if (/psu|power/i.test(key)) setVal('psu', val);
                    else if (/graphics|gpu|vga/i.test(key)) setVal('graphics_card', val);
                    else if (/keyboard|mouse/i.test(key)) setVal('keyboard_mouse', val);
                    else if (/color|b_w|bw/i.test(key)) setVal('color_bw', val);
                    else if (/toner|cart/i.test(key)) { setVal('toner_cartiage', val); setVal('toner_cartridge', val); }
                    else if (/mode|auth/i.test(key)) setVal('mode', val);
                    else if (/channel/i.test(key)) setVal('channel', val);
                    else if (/port/i.test(key)) setVal('port_count', val);
                    else if (/camera/i.test(key)) setVal('camera_type', val);
                    else if (/speed/i.test(key)) setVal('speed', val);
                    else if (/resolution/i.test(key)) setVal('resolution', val);
                    else if (/capacity/i.test(key)) setVal('capacity', val);
                } else {
                    var s = part.trim();
                    if (/i[3579]-|\b(?:core\s*i[3579]|ryzen|xeon|celeron|pentium|intel|amd)\b/i.test(s) && !/nvme|ssd|hdd/i.test(s)) {
                        setVal('processor', s);
                    } else if (/\b(\d+\s*GB)\s*(?:RAM|DDR)/i.test(s) || /^\d+\s*GB$/i.test(s)) {
                        var mRam = s.match(/\b(\d+)\s*GB/i);
                        setVal('ram', mRam ? mRam[1] : s);
                    } else if (/nvme|m\.2/i.test(s)) {
                        setVal('nv', s);
                        setVal('nvme', s);
                    } else if (/ssd/i.test(s) && !/nvme/i.test(s)) {
                        setVal('ssd', s);
                    } else if (/hdd|\btb\b|\bhard\s*disk\b/i.test(s) && !/ssd|nvme/i.test(s)) {
                        setVal('hdd', s);
                    } else if (/(\d+(?:\.\d+)?)\s*(?:inch|"|'')/i.test(s)) {
                        var mDisp = s.match(/(\d+(?:\.\d+)?)\s*(?:inch|"|'')/i);
                        if (mDisp) setVal('display_size', mDisp[1]);
                    }
                }
            });

            if (item.specification.indexOf(' - ') !== -1) {
                var dashParts = item.specification.split(/(?=[A-Z][a-zA-Z\s]+ - )/);
                dashParts.forEach(function(dp) {
                    var kv = dp.split(' - ');
                    if (kv.length >= 2) {
                        var k = kv[0].trim().toLowerCase().replace(/[^a-z0-9]/g, '_');
                        var v = kv.slice(1).join(' - ').trim();
                        setVal(k, v);
                        if (/function|auth|mode/i.test(k)) setVal('mode', v);
                        if (/fingerprint_capacity|capacity/i.test(k)) setVal('user_capacity', v);
                        if (/logs_capacity/i.test(k)) setVal('log_capacity', v);
                        if (/camera/i.test(k)) setVal('camera_type', v);
                    }
                });
            }
        }

        // 4. Purchase & Warranty info
        var vendor = item.purchase_from_vendor || item.purchase_from || '';
        if (vendor) {
            setVal('purchase_from_vendor', vendor);
            setVal('purchase_from', vendor);
        }
        var pDate = item.purchase_date || item.sr_date || '';
        if (pDate) {
            setVal('purchase_date', pDate.split(' ')[0]);
        }
        var wRep = item.replacement_warranty || '';
        var wSvc = item.service_warranty || '';
        var wPer = item.warranty_period || wRep || wSvc || '';
        if (wRep) setVal('replacement_warranty', wRep);
        if (wSvc) setVal('service_warranty', wSvc);
        if (wPer) setVal('warranty_period', wPer);

        // 5. User Details
        var user = item.purchased_for_user || item.purchase_for_user || item.purchase_for || '';
        if (user) {
            setVal('purchased_for_user', user);
            setVal('purchase_for', user);
            setVal('existing_user', user);
        }
        if (item.purchased_for_user_id) setVal('purchased_for_user_id', item.purchased_for_user_id);
        var desig = item.purchased_user_designation || item.purchased_for_user_designation || '';
        if (desig) {
            setVal('purchased_user_designation', desig);
            setVal('purchased_for_user_designation', desig);
            setVal('user_designation', desig);
        }
        var dept = item.purchased_user_dept || item.purchased_for_dept || '';
        if (dept) {
            setVal('purchased_user_dept', dept);
            setVal('purchased_for_dept', dept);
            setVal('existing_dept', dept);
        }
        var sec = item.purchased_user_section || item.purchased_for_user_section || '';
        if (sec) {
            setVal('purchased_user_section', sec);
            setVal('purchased_for_user_section', sec);
        }
        var userComp = item.existing_user_company || item.purchased_for_user_company || '';
        if (userComp) {
            setVal('existing_user_company', userComp);
            setVal('purchased_for_user_company', userComp);
        }

        // 6. Present Condition & Comments
        setVal('present_condition', item.present_condition || 'In Stock');
        if (item.comments) setVal('comments', item.comments);

        // 7. Hidden linking inputs
        if (item.stock_in_id) setVal('stock_in_id', item.stock_in_id);
        if (item.product_id) setVal('stock_in_product_id', item.product_id);
        if (item.purbani_serial_number) setVal('stock_in_ref_serial', item.purbani_serial_number);
    }

    function loadStockInItems(selectedCompany) {
        var comp = selectedCompany || company;
        var cat = category;
        if (!cat) {
            var urlParams = new URLSearchParams(window.location.search);
            cat = urlParams.get('category') || window.location.pathname.split('/').pop().replace('.php', '') || '';
        }

        fetch('get_stock_in_assets.php?category=' + encodeURIComponent(cat) + '&company=' + encodeURIComponent(comp))
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (data.status === 'success' && data.items) {
                    if (selector) {
                        selector.innerHTML = '<option value="">-- Choose Stocked-In Item (Auto-fill Specs & Purchase Info) --</option>';
                    }
                    if (brandSelect && brandSelect.tagName === 'SELECT') {
                        brandSelect.innerHTML = '<option value="">-- Select Brand/Model from Stock In --</option>';
                    }

                    if (data.items.length > 0) {
                        if (badge) {
                            badge.textContent = data.items.length + ' Available in Stock';
                            badge.className = 'badge bg-success px-2 py-1';
                        }

                        data.items.forEach(function(item, idx) {
                            var tag = item.purbani_serial_number || item.prd_serial_number || ('Item #' + (idx + 1));
                            var brand = item.brand_model || item.product_name || 'Unspecified Model';
                            var mfgSn = item.prd_serial_number ? (' [S/N: ' + item.prd_serial_number + ']') : '';
                            var itemJson = JSON.stringify(item);

                            if (selector) {
                                var opt = document.createElement('option');
                                opt.value = itemJson;
                                opt.textContent = tag + ' - ' + brand + mfgSn;
                                selector.appendChild(opt);
                            }

                            if (brandSelect && brandSelect.tagName === 'SELECT') {
                                var optBm = document.createElement('option');
                                optBm.value = brand;
                                optBm.dataset.item = itemJson;
                                optBm.textContent = brand + ' (' + tag + ')';
                                brandSelect.appendChild(optBm);
                            }
                        });

                        if (brandSelect && brandSelect.tagName === 'SELECT') {
                            var optManual = document.createElement('option');
                            optManual.value = '__manual__';
                            optManual.textContent = '+ Enter Custom Brand/Model (Manual)...';
                            brandSelect.appendChild(optManual);
                        }
                    } else {
                        if (badge) {
                            badge.textContent = '0 Available in Stock';
                            badge.className = 'badge bg-secondary px-2 py-1';
                        }
                        if (brandSelect && brandSelect.tagName === 'SELECT') {
                            var optManual = document.createElement('option');
                            optManual.value = '__manual__';
                            optManual.textContent = '+ Enter Custom Brand/Model (Manual)...';
                            brandSelect.appendChild(optManual);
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

    if (brandSelect && brandSelect.tagName === 'SELECT') {
        brandSelect.addEventListener('change', function() {
            if (this.value === '__manual__') {
                var parent = this.parentElement;
                var input = document.createElement('input');
                input.type = 'text';
                input.id = 'brand_model';
                input.name = 'brand_model';
                input.className = 'form-control';
                input.placeholder = 'Enter Custom Brand/Model';
                parent.replaceChild(input, this);
                input.focus();
                return;
            }
            var selectedOpt = this.options[this.selectedIndex];
            if (selectedOpt && selectedOpt.dataset && selectedOpt.dataset.item) {
                try {
                    var item = JSON.parse(selectedOpt.dataset.item);
                    applyAutoFill(item);

                    if (selector) {
                        for (var i = 0; i < selector.options.length; i++) {
                            if (selector.options[i].value && selector.options[i].value === selectedOpt.dataset.item) {
                                selector.selectedIndex = i;
                                break;
                            }
                        }
                    }
                } catch(e) { console.error('Error parsing brand model item:', e); }
            }
        });
    }

    if (resetBtn) {
        resetBtn.addEventListener('click', function() {
            if (selector) selector.value = '';
            if (brandSelect && brandSelect.tagName === 'SELECT') brandSelect.value = '';
            if (resetBtn) resetBtn.style.display = 'none';
        });
    }
});
</script>
