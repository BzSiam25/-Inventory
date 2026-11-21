// js/stock_in_autofill.js - Dynamic Stock-In Auto-Fill & Selector for Asset Assignment
document.addEventListener('DOMContentLoaded', function() {
    var urlParams = new URLSearchParams(window.location.search);
    var action = urlParams.get('action') || 'entry';
    var company = urlParams.get('company') || (document.getElementById('company_code') ? document.getElementById('company_code').value : '') || '';
    var category = urlParams.get('category') || window.location.pathname.split('/').pop().replace('.php', '') || '';

    if (action !== 'entry' || !category) {
        return;
    }

    if (document.getElementById('stock_in_item_selector')) {
        return;
    }

    var targetInput = document.getElementById('brand_model') || document.getElementById('item_name') || document.querySelector('form input[name="brand_model"]') || document.querySelector('form input[name="item_name"]');
    if (!targetInput) return;

    var container = targetInput.closest('.form-floating') || targetInput.parentElement;
    if (!container) return;

    var selectWrapper = document.createElement('div');
    selectWrapper.className = 'form-floating mb-3';
    selectWrapper.innerHTML = `
        <select class="form-select border-primary fw-bold" id="stock_in_item_select" name="stock_in_id" style="border: 2px solid #3b82f6 !important; background-color: #eff6ff;">
            <option value="" selected>-- Select Available Stock In Item (Optional Auto-fill) --</option>
        </select>
        <label for="stock_in_item_select" class="text-primary fw-bold"><i class="fas fa-boxes me-1"></i> Available Stock In Items (${category})</label>
    `;

    container.parentNode.insertBefore(selectWrapper, container);

    var selectEl = document.getElementById('stock_in_item_select');

    fetch(`get_stock_in_items.php?company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}`)
        .then(response => response.json())
        .then(data => {
            if (Array.isArray(data) && data.length > 0) {
                data.forEach(function(item) {
                    var opt = document.createElement('option');
                    opt.value = item.id;
                    var labelParts = [];
                    var brand = item.brand_model || item.product_name || '';
                    if (brand) labelParts.push(brand);
                    if (item.sl_no || item.serial_number || item.prd_serial_number || item.purbani_serial_number) {
                        labelParts.push('S/N: ' + (item.sl_no || item.serial_number || item.prd_serial_number || item.purbani_serial_number));
                    }
                    if (item.purchase_from || item.purchase_from_vendor) labelParts.push('Vendor: ' + (item.purchase_from || item.purchase_from_vendor));
                    opt.textContent = labelParts.length > 0 ? labelParts.join(' | ') : ('Stock In #' + item.id);
                    opt.dataset.item = JSON.stringify(item);
                    selectEl.appendChild(opt);
                });
            } else {
                var opt = document.createElement('option');
                opt.value = "";
                opt.textContent = "-- No Stock In Available for " + category + " in " + (company || 'selected company') + " --";
                opt.disabled = true;
                selectEl.appendChild(opt);
            }
        })
        .catch(err => console.error("Error loading stock in items:", err));

    selectEl.addEventListener('change', function() {
        var selectedOpt = this.options[this.selectedIndex];
        if (!selectedOpt || !selectedOpt.dataset.item) return;

        try {
            var item = JSON.parse(selectedOpt.dataset.item);

            function setVal(idOrName, val, allowEmpty = false) {
                if (val === null || val === undefined || (val === '' && !allowEmpty)) return;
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

            // Dynamic loop over all properties in item object
            Object.keys(item).forEach(function(key) {
                if (key === 'purbani_serial_number' || key === 'company_code' || key === 'stock_in_ref_serial' || key === 'prd_serial_number') return;
                if (item[key] !== null && item[key] !== undefined && item[key] !== '') {
                    setVal(key, item[key]);
                    var normKey = key.toLowerCase().replace(/[^a-z0-9]/g, '_');
                    setVal(normKey, item[key]);
                }
            });

            var brand = item.brand_model || item.product_name || '';
            if (brand) setVal('brand_model', brand);
            var prdSn = item.prd_serial_number || item.product_serial_number || '';
            if (prdSn) {
                setVal('prd_serial_number', prdSn);
            } else {
                var prdEl = document.getElementById('prd_serial_number') || document.querySelector('[name="prd_serial_number"]');
                if (prdEl) prdEl.value = '';
            }
            if (item.unique_code || item.unique_id) {
                var uCode = item.unique_code || item.unique_id;
                setVal('unique_code', uCode);
                var uInput = document.getElementById('unique_code_input');
                if (uInput && !uInput.classList.contains('d-none')) {
                    uInput.value = uCode;
                }
            }

            setVal('specification', item.specification || '', true);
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

            var vendor = item.purchase_from_vendor || item.purchase_from || '';
            if (vendor) {
                setVal('purchase_from', vendor);
                setVal('purchase_from_vendor', vendor);
            }
            var rawDate = item.sr_date || item.purchase_date;
            if (rawDate) {
                setVal('purchase_date', rawDate.split(' ')[0]);
            }
            var rep = item.replacement_warranty || '';
            var svc = item.service_warranty || '';
            var warranty = item.warranty_period || '';
            if (!warranty) {
                if (rep && svc) warranty = (rep === svc) ? rep : (rep + ' (Replacement) | ' + svc + ' (Service)');
                else if (rep) warranty = rep;
                else if (svc) warranty = svc;
            }
            if (!rep && !svc && warranty) {
                if (/replacement/i.test(warranty) || /service/i.test(warranty)) {
                    var repPart = warranty.match(/([^|;,/]+)\s*(?:\(Replacement\)|Replacement)/i);
                    var svcPart = warranty.match(/([^|;,/]+)\s*(?:\(Service\)|Service)/i);
                    if (repPart) rep = repPart[1].trim();
                    if (svcPart) svc = svcPart[1].trim();
                }
                if (!rep && !svc) {
                    rep = warranty;
                }
            }
            setVal('warranty_period', warranty, true);
            setVal('replacement_warranty', rep, true);
            setVal('service_warranty', svc, true);
            if (item.product_serial_number || item.serial_number || item.sl_no) {
                var sn = item.product_serial_number || item.serial_number || item.sl_no;
                setVal('serial_number', sn);
                setVal('serial_no', sn);
                var pSn = document.getElementById('purbani_serial_number');
                if (pSn && !pSn.value) pSn.value = sn;
            }
            if (item.comments) setVal('comments', item.comments);

            // User info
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
            var uComp = item.existing_user_company || item.purchased_for_user_company || '';
            if (uComp) {
                setVal('existing_user_company', uComp);
                setVal('purchased_for_user_company', uComp);
            }

            var targetCondition = (item.present_condition && item.present_condition.toLowerCase() !== 'in stock') ? item.present_condition : 'Running';
            setVal('present_condition', targetCondition);

            if (action === 'entry') {
                var pcInputs = document.querySelectorAll('#present_condition, [name="present_condition"]');
                pcInputs.forEach(function(el) {
                    if (!el.value || el.value.toLowerCase() === 'in stock') el.value = 'Running';
                });
            }

        } catch (e) {
            console.error("Error auto-filling stock item:", e);
        }
    });
});
