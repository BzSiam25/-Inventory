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
<div class="col-12 mb-3 stock-in-autofill-container">
  <div class="card">
    <div class="card-body p-2 p-sm-3">
      <label for="stock_in_item_selector" class="form-label mb-1">
        <i class="fas fa-boxes me-1 text-primary" aria-hidden="true"></i> Available Stock
      </label>
      <div class="d-flex align-items-center flex-wrap gap-2">
        <select id="stock_in_item_selector" class="form-select" aria-describedby="stock_in_count_badge" style="max-width: 500px;">
          <option value="">Select a product from stock</option>
        </select>
        <span id="stock_in_count_badge" class="small text-secondary">Loading stock…</span>
        <button type="button" id="btn_clear_stock_autofill" class="btn btn-sm btn-outline-secondary" style="display: none;">
          <i class="fas fa-undo me-1"></i> Reset
        </button>
      </div>
    </div>
  </div>
</div>
<input type="hidden" name="stock_in_id" id="stock_in_id" value="">
<input type="hidden" name="asset_approval_csrf" value="<?= htmlspecialchars($_SESSION['asset_approval_csrf'] ??= bin2hex(random_bytes(32)), ENT_QUOTES, 'UTF-8') ?>">
<input type="hidden" name="stock_in_product_id" id="stock_in_product_id" value="">
<input type="hidden" name="stock_in_ref_serial" id="stock_in_ref_serial" value="">

<script>
(function() {
    function initStockInAutofill() {
        var rawCategory = <?= json_encode($card_category ?? '', JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
        var rawCompany = <?= json_encode($card_company ?? '', JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;

        var urlParams = new URLSearchParams(window.location.search);
        var category = rawCategory || urlParams.get('category') || window.location.pathname.split('/').pop().replace('.php', '') || '';
        var company = rawCompany || urlParams.get('company') || (document.getElementById('company_code') ? document.getElementById('company_code').value : '') || '';

        var selector = document.getElementById('stock_in_item_selector');
        var stockPlaceholder = selector?.options[0];
        var badge = document.getElementById('stock_in_count_badge');
        var resetBtn = document.getElementById('btn_clear_stock_autofill');
        var stockForm = selector ? selector.closest('form') : null;

        var currentStockInItems = [];
        var isAutoFilling = false;
        var loadRequest = 0;
        var requestedStock = urlParams.get('stock');

        // Setup Brand/Model select container
        var brandInput = stockForm?.querySelector('#brand_model, [name="brand_model"]');
        var brandSelect = null;

        if (brandInput && brandInput.tagName === 'INPUT') {
            var brandParent = brandInput.parentElement;
            brandSelect = document.createElement('select');
            brandSelect.id = 'brand_model';
            brandSelect.name = 'brand_model';
            brandSelect.className = brandInput.className === 'form-select' ? 'form-select' : 'form-control form-select';
            
            brandSelect.appendChild(new Option('', ''));

            brandParent.replaceChild(brandSelect, brandInput);
        } else if (brandInput && brandInput.tagName === 'SELECT') {
            brandSelect = brandInput;
        }

        if (brandSelect) brandSelect.required = true;
        var filledControls = new Set();
        function fieldKey(value) {
            var key = String(value || '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
            key = key.replace(/^purchase_for_user(?=_|$)/, 'purchased_for_user');
            var aliases = {
                purchased_user_id:'purchased_for_user_id', purchased_user_designation:'purchased_for_user_designation',
                purchased_user_dept:'purchased_for_dept', purchased_user_department:'purchased_for_dept',
                purchased_for_user_department:'purchased_for_dept', purchased_for_user_dept:'purchased_for_dept',
                purchased_user_section:'purchased_for_user_section', purchased_user_company:'purchased_for_user_company',
                existing_user_department:'existing_dept', existing_user_dept:'existing_dept',
                existing_user_section:'existing_section', existing_user_company:'existing_company', nvme:'nv',
                toner_cartridge:'toner_cartiage'
            };
            return aliases[key] || key;
        }
        function notifyField(el) {
            var eventName = el.tagName === 'SELECT' ? 'change' : 'input';
            el.dispatchEvent(new CustomEvent(eventName, {bubbles:true,detail:{source:'stock-in'}}));
        }
        function clearFilledControls() {
            if (stockForm) stockForm.dataset.stockSelectionVersion = String((Number(stockForm.dataset.stockSelectionVersion) || 0) + 1);
            var previous = stockForm ? stockForm.dataset.stockAutofilling : undefined;
            if (stockForm) stockForm.dataset.stockAutofilling = 'true';
            try {
                filledControls.forEach(function(el) {
                    if (!el.isConnected || fieldKey(el.name || el.id) === 'company_code') return;
                    el.value = '';
                    if (!['brand_model','stock_in_item_selector'].includes(el.id)) notifyField(el);
                });
                filledControls.clear();
            } finally {
                if (stockForm) { if (previous === undefined) delete stockForm.dataset.stockAutofilling; else stockForm.dataset.stockAutofilling = previous; }
            }
        }
        function updateStockDisplay(item) {
            if (!stockForm) return;
            var tag = String(item?.stock_asset_tag ?? item?.purbani_serial_number ?? '').trim();
            var suffix = tag.match(/-(\d+)$/);
            var serial = suffix ? suffix[1].replace(/^0+(?=\d)/, '') : String(item?.serial_no || item?.sl_no || '').trim();
            var values = {
                purbani_serial_number: tag,
                serial_no: serial === '0' ? '' : serial,
                item_name: String(item?.product_name ?? '').trim()
            };
            stockForm.querySelectorAll('output[data-stock-display]').forEach(function(output) {
                output.value = values[output.dataset.stockDisplay] || output.defaultValue;
                output.classList.toggle('text-muted', !values[output.dataset.stockDisplay]);
            });
        }
        function clearStockSelection() {
            clearFilledControls();
            updateStockDisplay(null);
            stockForm?.dispatchEvent(new CustomEvent('stock-asset-columns', {detail: []}));
            ['stock_in_id','stock_in_product_id','stock_in_ref_serial'].forEach(function(id) {
                var input = document.getElementById(id); if (input) input.value = '';
            });
            if (brandSelect) brandSelect.value = '';
            if (selector) selector.value = '';
            if (resetBtn) resetBtn.style.display = 'none';
        }

        function setVal(idOrName, val, allowEmpty = false) {
            if (val === null || val === undefined || (val === '' && !allowEmpty) || typeof val === 'object') return;
            var key = fieldKey(idOrName), root = stockForm || document;
            var els = Array.from(root.querySelectorAll('input,select,textarea')).filter(function(el) {
                return fieldKey(el.name) === key || fieldKey(el.id) === key;
            });
            els.forEach(function(el) {
                if (el.type === 'file' || el.type === 'submit' || el.type === 'button') return;
                var value = String(val);
                if (el.tagName === 'SELECT') {
                    var match = Array.from(el.options).find(function(option) {
                        return option.value === value || option.value.toLowerCase() === value.toLowerCase() || option.textContent.trim().toLowerCase() === value.trim().toLowerCase();
                    });
                    if (!match && value) { match = new Option(value, value); el.appendChild(match); }
                    el.value = match ? match.value : '';
                } else el.value = value;
                filledControls.add(el);
                // Company/model changes must not trigger dependent-list resets while applying a unit.
                if (!['company_code','brand_model','stock_in_item_selector'].includes(el.id) && key !== 'company_code') notifyField(el);
            });
        }

        function applyAutoFill(item) {
            if (!item || isAutoFilling) return;
            isAutoFilling = true;
            if (stockForm) stockForm.dataset.stockAutofilling = 'true';

            try {
                clearFilledControls();
                setVal('company_code', item.company_code || item.consignee_company || company);
                if (resetBtn) resetBtn.style.display = 'inline-block';

                // Each selection describes one physical stock unit.
                ['processor','ram','display_size','nv','nvme','ssd','hdd','motherboard','psu','graphics_card','specification','type','color_bw','toner_cartiage','mode'].forEach(function(key) {
                    setVal(key, '', true);
                });
                // 1. Direct and normalized property assignment
                Object.keys(item).forEach(function(key) {
                    if (['purbani_serial_number','company_code','stock_in_ref_serial','prd_serial_number','brand_model','specification_data'].includes(key)) return;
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
                            if (brandSelect.options[i].dataset.index !== undefined && currentStockInItems[brandSelect.options[i].dataset.index] && String(currentStockInItems[brandSelect.options[i].dataset.index].stock_in_id) === String(item.stock_in_id)) {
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

                // 3. Serial Numbers & Unique Code
                var prdSn = item.prd_serial_number || item.product_serial_number || '';
                if (prdSn) {
                    setVal('prd_serial_number', prdSn);
                } else {
                    var prdEl = document.getElementById('prd_serial_number') || document.querySelector('[name="prd_serial_number"]');
                    if (prdEl) prdEl.value = '';
                }

                if (item.sl_no || item.serial_no) {
                    setVal('serial_no', item.sl_no || item.serial_no);
                }

                if (item.purbani_serial_number) {
                    setVal('purbani_serial_number', item.purbani_serial_number);
                    setVal('stock_in_ref_serial', item.purbani_serial_number);
                }

                var uCode = item.unique_code || item.unique_id || '';
                if (uCode) {
                    setVal('unique_code', uCode);
                    var uInput = document.getElementById('unique_code_input');
                    if (uInput && !uInput.classList.contains('d-none')) {
                        uInput.value = uCode;
                    }
                }

                // 4. Dynamic Specification string parser
                setVal('specification', item.specification || '', true);
            if (item.specification && !item.specification_data) {
                    setVal('specification', item.specification);

                    var rawParts = item.specification.split(/[|\n;]/);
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
                            else if (/ram|memory/i.test(key)) {
                                setVal('ram', val);
                            }
                            else if (/display|screen|monitor/i.test(key)) {
                                var mD = val.match(/(\d+(?:\.\d+)?)/);
                                setVal('display_size', mD ? mD[1] : val);
                            }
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
                        } else {
                            var s = part.trim();
                            if (!s) return;
                            if (/i[3579]-|\b(?:core\s*i\d+|ryzen|xeon|celeron|pentium|intel|amd)\b/i.test(s) && !/nvme|ssd|hdd/i.test(s)) {
                                setVal('processor', s);
                            } else if (/\b(\d+)\s*(?:GB|gb)\b.*(?:ram|memory|ddr)/i.test(s) || /^\d+\s*GB$/i.test(s)) {
                                var mRam = s.match(/(\d+)/);
                                setVal('ram', mRam ? mRam[1] : s);
                            } else if (/nvme|m\.2/i.test(s)) {
                                setVal('nv', s);
                                setVal('nvme', s);
                            } else if (/ssd/i.test(s) && !/nvme/i.test(s)) {
                                setVal('ssd', s);
                            } else if (/hdd|\btb\b|\bhard\s*disk\b/i.test(s) && !/ssd|nvme/i.test(s)) {
                                setVal('hdd', s);
                            } else if (/(\d+(?:\.\d+)?)\s*(?:inch|"|''|fhd)/i.test(s)) {
                                var mDisp = s.match(/(\d+(?:\.\d+)?)/);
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
                            }
                        });
                    }
                }

                // Structured per-unit values take precedence; never infer from free text.
                if(item.specification_data && typeof item.specification_data === 'object'){
                    Object.keys(item.specification_data).forEach(function(key){if(!['brand_model','company_code','unique_code','unique_id','serial_no','sl_no','purbani_serial_number','prd_serial_number','stock_in_id','stock_in_product_id','stock_in_ref_serial','emp_id','csrf','csrf_token','action','category'].includes(key) && /^[a-z][a-z0-9_]*$/.test(key))setVal(key,item.specification_data[key],true);});
                }

                // 5. Purchase & Warranty info
                var vendor = item.purchase_from_vendor || item.purchase_from || '';
                if (vendor) {
                    setVal('purchase_from_vendor', vendor);
                    setVal('purchase_from', vendor);
                }
                var pDate = item.purchase_date || item.sr_date || '';
                if (pDate) {
                    var cleanDate = pDate.split(' ')[0];
                    setVal('purchase_date', cleanDate);
                    setVal('assign_date', cleanDate);
                }
                var wRep = item.replacement_warranty || '';
                var wSvc = item.service_warranty || '';
                var wPer = item.warranty_period || '';
                if (!wPer) {
                    if (wRep && wSvc) wPer = (wRep === wSvc) ? wRep : (wRep + ' (Replacement) | ' + wSvc + ' (Service)');
                    else if (wRep) wPer = wRep;
                    else if (wSvc) wPer = wSvc;
                }
                if (!wRep && !wSvc && wPer) {
                    if (/replacement/i.test(wPer) || /service/i.test(wPer)) {
                        var repPart = wPer.match(/([^|;,/]+)\s*(?:\(Replacement\)|Replacement)/i);
                        var svcPart = wPer.match(/([^|;,/]+)\s*(?:\(Service\)|Service)/i);
                        if (repPart) wRep = repPart[1].trim();
                        if (svcPart) wSvc = svcPart[1].trim();
                    }
                    if (!wRep && !wSvc) {
                        wRep = wPer;
                    }
                }
                setVal('warranty_period', wPer, true);
                setVal('replacement_warranty', wRep, true);
                setVal('service_warranty', wSvc, true);

                // 6. User Details
                var user = item.purchased_for_user || item.purchase_for_user || item.purchase_for || item.existing_user || item.existing_user_name || '';
                if (user) {
                    setVal('purchase_for', user);
                    setVal('purchased_for_user', user);
                    setVal('existing_user', user);
                    setVal('existing_user_name', user);
                }
                var uid = item.purchased_for_user_id || item.user_id || item.existing_user_id || '';
                if (uid) {
                    setVal('purchased_for_user_id', uid);
                    setVal('user_id', uid);
                    setVal('existing_user_id', uid);
                }
                var desig = item.purchased_user_designation || item.purchased_for_user_designation || item.user_designation || item.existing_user_designation || '';
                if (desig) {
                    setVal('purchased_user_designation', desig);
                    setVal('purchased_for_user_designation', desig);
                    setVal('user_designation', desig);
                    setVal('existing_user_designation', desig);
                }
                var dept = item.purchased_user_dept || item.purchased_for_dept || item.user_dept || item.existing_dept || item.assigned_department || '';
                if (dept) {
                    setVal('purchased_user_dept', dept);
                    setVal('purchased_for_dept', dept);
                    setVal('user_dept', dept);
                    setVal('existing_dept', dept);
                    setVal('assigned_department', dept);
                }
                var sec = item.purchased_user_section || item.purchased_for_user_section || item.existing_section || '';
                if (sec) {
                    setVal('purchased_user_section', sec);
                    setVal('purchased_for_user_section', sec);
                    setVal('existing_section', sec);
                }
                var userComp = item.existing_user_company || item.purchased_for_user_company || item.existing_company || '';
                if (userComp) {
                    setVal('existing_user_company', userComp);
                    setVal('purchased_for_user_company', userComp);
                    setVal('existing_company', userComp);
                }

                // 7. Present Condition & Comments (Default to 'Running' when assigning on entry form)
                var targetCondition = (item.present_condition && item.present_condition.toLowerCase() !== 'in stock') ? item.present_condition : 'Running';
                setVal('present_condition', targetCondition);

                // Purchase Condition resolution
                var pCond = item.purchase_condition || '';
                if (!pCond) {
                    var isRf = (item.unique_code && item.unique_code.toUpperCase() === 'RFLP') ||
                               (item.product_name && /rf\b/i.test(item.product_name)) ||
                               (item.brand_model && /rf\b/i.test(item.brand_model)) ||
                               (item.category && /rf/i.test(item.category));
                    pCond = isRf ? 'RF Laptop' : 'New Laptop';
                } else if (/rf/i.test(pCond)) {
                    pCond = 'RF Laptop';
                }
                setVal('purchase_condition', pCond);

                if (item.installed_location) setVal('installed_location', item.installed_location);
                if (item.used_for) setVal('used_for', item.used_for);
                if (item.comments) setVal('comments', item.comments);

                // 8. Hidden linking inputs
                if (item.stock_in_id) setVal('stock_in_id', item.stock_in_id);
                if (item.product_id) setVal('stock_in_product_id', item.product_id);
                if (item.purbani_serial_number) setVal('stock_in_ref_serial', item.purbani_serial_number);
                setVal('item_name', item.product_name || brand);
                updateStockDisplay(item);
                stockForm?.dispatchEvent(new CustomEvent('stock-asset-columns', {detail: item.asset_columns || []}));

            } finally {
                if (stockForm) delete stockForm.dataset.stockAutofilling;
                isAutoFilling = false;
            }
        }

        function loadStockInItems(selectedCompany) {
            var comp = selectedCompany || company;
            var cat = category;
            if (!cat) {
                var urlParams = new URLSearchParams(window.location.search);
                cat = urlParams.get('category') || window.location.pathname.split('/').pop().replace('.php', '') || '';
            }

            var requestId = ++loadRequest;
            company = comp;
            fetch('get_stock_in_assets.php?category=' + encodeURIComponent(cat) + '&company=' + encodeURIComponent(comp), {credentials:'same-origin',cache:'no-store'})
                .then(function(response) { if (!response.ok) throw new Error('Could not load available stock.'); return response.json(); })
                .then(function(stockData) {
                if (requestId !== loadRequest) return;
                if (!stockData || stockData.status !== 'success' || !Array.isArray(stockData.items)) throw new Error('Could not load available stock.');
                var selectedId = document.getElementById('stock_in_id')?.value || '';
                currentStockInItems = stockData.items;

                if (selector) {
                    selector.replaceChildren(stockPlaceholder);
                }
                if (brandSelect && brandSelect.tagName === 'SELECT') {
                    brandSelect.replaceChildren(new Option('', ''));
                }

                if (currentStockInItems.length > 0) {
                    if (badge) {
                        badge.textContent = currentStockInItems.length + ' Available in Stock';
                        badge.className = 'small text-secondary';
                    }

                    var optGroupStock = brandSelect ? document.createElement('optgroup') : null;
                    if (optGroupStock) {
                        optGroupStock.label = 'Available Stocked-In Units (Auto-fill)';
                    }
                    currentStockInItems.forEach(function(item, idx) {
                        var tag = item.purbani_serial_number || item.prd_serial_number || ('Item #' + (idx + 1));
                        var brand = item.brand_model || item.product_name || 'Unspecified Model';
                        var mfgSn = item.prd_serial_number ? (' [S/N: ' + item.prd_serial_number + ']') : '';
                        if (selector) selector.appendChild(new Option(tag + ' - ' + brand + mfgSn, idx));
                        if (optGroupStock) {
                            var optBm = document.createElement('option');
                            optBm.value = brand;
                            optBm.dataset.index = idx;
                            optBm.textContent = brand + ' (' + tag + ')';
                            optGroupStock.appendChild(optBm);
                        }
                    });
                    if (optGroupStock) brandSelect.appendChild(optGroupStock);
                } else {
                    if (badge) {
                        badge.textContent = '0 Available in Stock';
                        badge.className = 'small text-secondary';
                    }
                }

                if (requestedStock && selector) {
                    const requestedIndex = currentStockInItems.findIndex(item => String(item.stock_in_id) === requestedStock);
                    requestedStock = null;
                    if (requestedIndex >= 0) {
                        selector.value = String(requestedIndex);
                        selector.dispatchEvent(new Event('change', {bubbles:true}));
                        return;
                    }
                    if (badge) badge.textContent = 'Requested unit is no longer available in this office.';
                }
                var selectedIndex = currentStockInItems.findIndex(function(item) { return String(item.stock_in_id) === selectedId; });
                if (selectedIndex >= 0) {
                    if (selector) selector.value = String(selectedIndex);
                    updateStockDisplay(currentStockInItems[selectedIndex]);
                    if (!stockForm?.querySelector('[data-stock-asset-column]')) {
                        stockForm?.dispatchEvent(new CustomEvent('stock-asset-columns', {detail: currentStockInItems[selectedIndex].asset_columns || []}));
                    }
                    if (brandSelect) {
                        var selectedOption = brandSelect.querySelector('[data-index="' + selectedIndex + '"]');
                        if (selectedOption) selectedOption.selected = true;
                    }
                } else {
                    clearStockSelection();
                }
            }).catch(function() {
                if (requestId !== loadRequest) return;
                currentStockInItems = [];
                clearStockSelection();
                if (brandSelect) brandSelect.replaceChildren(new Option('', ''));
                if (selector) selector.replaceChildren(stockPlaceholder);
                if (badge) {
                    badge.textContent = 'Could not load available stock';
                    badge.className = 'small text-danger';
                }
            });
        }

        loadStockInItems(company);

        var companySelect = document.getElementById('company_code');
        if (companySelect) {
            companySelect.addEventListener('change', function() {
                if (!isAutoFilling) {
                    if (String(this.value).trim().toLowerCase() !== String(company).trim().toLowerCase()) clearStockSelection();
                    loadStockInItems(this.value);
                }
            });
        }

        if (selector) {
            selector.addEventListener('change', function() {
                var idx = this.value;
                if (idx === '' || idx === null || idx === undefined) {
                    clearStockSelection();
                    return;
                }
                var item = currentStockInItems[parseInt(idx, 10)];
                if (item) {
                    applyAutoFill(item);
                    if (brandSelect && brandSelect.tagName === 'SELECT') {
                        for (var i = 0; i < brandSelect.options.length; i++) {
                            if (brandSelect.options[i].dataset && brandSelect.options[i].dataset.index == idx) {
                                brandSelect.selectedIndex = i;
                                break;
                            }
                        }
                    }
                }
            });
        }

        if (brandSelect && brandSelect.tagName === 'SELECT') {
            brandSelect.addEventListener('change', function() {
                var selectedOpt = this.options[this.selectedIndex];
                var idx = selectedOpt ? selectedOpt.dataset.index : null;
                if (idx !== null && idx !== undefined && currentStockInItems[idx]) {
                    var item = currentStockInItems[idx];
                    applyAutoFill(item);
                    if (selector) {
                        selector.value = idx;
                    }
                } else clearStockSelection();
            });
        }

        if (resetBtn) {
            resetBtn.addEventListener('click', clearStockSelection);
        }
        if (brandSelect) brandSelect.addEventListener('focus', function() { loadStockInItems(company); });
        if (selector) selector.addEventListener('focus', function() { loadStockInItems(company); });
        document.addEventListener('visibilitychange', function() { if (!document.hidden) loadStockInItems(company); });
        setInterval(function() { if (!document.hidden && !isAutoFilling) loadStockInItems(company); }, 10000);

    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() {
            initStockInAutofill();
            var pcInputs = document.querySelectorAll('#present_condition, [name="present_condition"]');
            pcInputs.forEach(function(el) {
                if (!el.value || el.value.toLowerCase() === 'in stock') el.value = 'Running';
            });
        });
    } else {
        initStockInAutofill();
        var pcInputs = document.querySelectorAll('#present_condition, [name="present_condition"]');
        pcInputs.forEach(function(el) {
            if (!el.value || el.value.toLowerCase() === 'in stock') el.value = 'Running';
        });
    }
})();
</script>
