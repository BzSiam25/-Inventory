// js/stock_in_autofill.js - Dynamic Stock-In Auto-Fill & Selector for Asset Assignment
document.addEventListener('DOMContentLoaded', function() {
    var urlParams = new URLSearchParams(window.location.search);
    var action = urlParams.get('action') || 'entry';
    var company = urlParams.get('company') || '';
    var category = urlParams.get('category') || '';

    if (action !== 'entry' || !company || !category) {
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
                    if (item.brand_model) labelParts.push(item.brand_model);
                    if (item.sl_no || item.serial_number || item.product_serial_number) {
                        labelParts.push('S/N: ' + (item.sl_no || item.serial_number || item.product_serial_number));
                    }
                    if (item.purchase_from) labelParts.push('Vendor: ' + item.purchase_from);
                    opt.textContent = labelParts.length > 0 ? labelParts.join(' | ') : ('Stock In #' + item.id);
                    opt.dataset.item = JSON.stringify(item);
                    selectEl.appendChild(opt);
                });
            } else {
                var opt = document.createElement('option');
                opt.value = "";
                opt.textContent = "-- No Stock In Available for " + category + " in " + company + " --";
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

            function setVal(idOrName, val) {
                if (val === null || val === undefined || val === '') return;
                var el = document.getElementById(idOrName) || document.querySelector('[name="' + idOrName + '"]');
                if (el) el.value = val;
            }

            // Dynamic loop over all properties in item object
            Object.keys(item).forEach(function(key) {
                if (item[key] !== null && item[key] !== undefined && item[key] !== '') {
                    setVal(key, item[key]);
                    var normKey = key.toLowerCase().replace(/[^a-z0-9]/g, '_');
                    setVal(normKey, item[key]);
                }
            });

            if (item.brand_model) setVal('brand_model', item.brand_model);
            if (item.product_name && (!document.getElementById('brand_model') || !document.getElementById('brand_model').value)) {
                setVal('brand_model', item.product_name);
            }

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

            if (item.purchase_from) {
                setVal('purchase_from', item.purchase_from);
                setVal('purchase_from_vendor', item.purchase_from);
            }
            if (item.sr_date || item.purchase_date) {
                var rawDate = item.sr_date || item.purchase_date;
                if (rawDate) setVal('purchase_date', rawDate.split(' ')[0]);
            }
            if (item.replacement_warranty || item.service_warranty) {
                var w = item.replacement_warranty || item.service_warranty;
                setVal('warranty_period', w);
                setVal('replacement_warranty', item.replacement_warranty);
                setVal('service_warranty', item.service_warranty);
            }
            if (item.product_serial_number || item.serial_number || item.sl_no) {
                var sn = item.product_serial_number || item.serial_number || item.sl_no;
                setVal('serial_number', sn);
                setVal('serial_no', sn);
                var pSn = document.getElementById('purbani_serial_number');
                if (pSn && !pSn.value) pSn.value = sn;
            }
            if (item.comments) setVal('comments', item.comments);

            // User info
            if (item.purchased_for_user || item.purchase_for_user) setVal('purchased_for_user', item.purchased_for_user || item.purchase_for_user);
            if (item.purchased_for_user_id) setVal('purchased_for_user_id', item.purchased_for_user_id);
            if (item.purchased_user_designation || item.purchased_for_user_designation) setVal('purchased_for_user_designation', item.purchased_user_designation || item.purchased_for_user_designation);
            if (item.purchased_user_dept || item.purchased_for_dept) setVal('purchased_for_dept', item.purchased_user_dept || item.purchased_for_dept);
            if (item.purchased_user_section || item.purchased_for_user_section) setVal('purchased_for_user_section', item.purchased_user_section || item.purchased_for_user_section);
            if (item.existing_user_company || item.purchased_for_user_company) setVal('purchased_for_user_company', item.existing_user_company || item.purchased_for_user_company);

        } catch (e) {
            console.error("Error auto-filling stock item:", e);
        }
    });
});
