/**
 * js/spec_autofill.js - Dynamic & Real-time Asset Specification Auto-fetch
 * Automatically retrieves exact Processor, RAM, Display Size, NVMe, SSD, HDD
 * when Brand/Model is entered, typed, or selected.
 */
(function() {
    'use strict';

    function initSpecAutofill() {
        var urlParams = new URLSearchParams(window.location.search);
        var category = urlParams.get('category') || (window.location.pathname.split('/').pop().replace('.php', '')) || 'laptop';
        var action = urlParams.get('action') || 'entry';

        // Only run on entry and edit forms where specifications exist
        if (action !== 'entry' && action !== 'edit' && !document.getElementById('processor')) {
            return;
        }

        var debounceTimer = null;
        var lastFetchedTerm = null;

        // Target specification fields
        var specFieldIds = ['processor', 'ram', 'display_size', 'nv', 'ssd', 'hdd'];

        function setFieldValue(fieldId, val) {
            if (val === undefined || val === null) return;
            var cleanVal = String(val).trim();
            if (cleanVal === 'null' || cleanVal === 'undefined') cleanVal = '';

            var els = document.querySelectorAll('#' + fieldId + ', [name="' + fieldId + '"]');
            if (fieldId === 'nv' && els.length === 0) {
                els = document.querySelectorAll('#nvme, [name="nvme"]');
            }

            els.forEach(function(el) {
                if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
                    // Update value
                    el.value = cleanVal;

                    // Brief visual highlight to show real-time auto-fetch
                    el.classList.remove('is-invalid');
                    el.classList.add('is-valid');
                    el.style.transition = 'background-color 0.3s ease, border-color 0.3s ease';
                    el.style.backgroundColor = '#f0fdf4';
                    el.style.borderColor = '#22c55e';
                    setTimeout(function() {
                        el.style.backgroundColor = '';
                        el.style.borderColor = '';
                    }, 1200);

                    // Trigger native & jQuery events
                    try { el.dispatchEvent(new Event('input', { bubbles: true })); } catch(e) {}
                    try { el.dispatchEvent(new Event('change', { bubbles: true })); } catch(e) {}
                    if (window.jQuery) {
                        try { window.jQuery(el).trigger('input').trigger('change'); } catch(e) {}
                    }
                }
            });
        }

        // Perform AJAX lookup to fetch_model_specs.php
        function fetchAndApplySpecs(brandModel, specText) {
            var bm = (brandModel || '').trim();
            var sp = (specText || '').trim();

            if (!bm && !sp) return;

            var cacheKey = bm + ':::' + sp;
            if (cacheKey === lastFetchedTerm) return;
            lastFetchedTerm = cacheKey;

            var url = 'fetch_model_specs.php?category=' + encodeURIComponent(category) +
                      '&brand_model=' + encodeURIComponent(bm) +
                      '&specification=' + encodeURIComponent(sp);

            fetch(url, { credentials: 'same-origin', cache: 'no-store' })
                .then(function(res) {
                    if (!res.ok) throw new Error('Network error: ' + res.status);
                    return res.json();
                })
                .then(function(data) {
                    if (data && data.status === 'success' && data.found && data.specs) {
                        var specs = data.specs;
                        if (specs.processor !== undefined) setFieldValue('processor', specs.processor);
                        if (specs.ram !== undefined) setFieldValue('ram', specs.ram);
                        if (specs.display_size !== undefined) setFieldValue('display_size', specs.display_size);
                        if (specs.nv !== undefined) setFieldValue('nv', specs.nv);
                        if (specs.ssd !== undefined) setFieldValue('ssd', specs.ssd);
                        if (specs.hdd !== undefined) setFieldValue('hdd', specs.hdd);
                    }
                })
                .catch(function(err) {
                    console.error('Error fetching model specs:', err);
                });
        }

        // Setup custom input toggle if #brand_model is a select
        function setupBrandModelControls() {
            var bmEl = document.getElementById('brand_model');
            if (!bmEl) return;

            var container = bmEl.closest('.form-floating') || bmEl.parentElement;
            if (!container) return;

            // Create datalist for autocomplete
            var datalist = document.getElementById('brand_model_datalist');
            if (!datalist) {
                datalist = document.createElement('datalist');
                datalist.id = 'brand_model_datalist';
                document.body.appendChild(datalist);

                // Fetch registered models for datalist
                fetch('fetch_model_specs.php?action=list&category=' + encodeURIComponent(category))
                    .then(function(r) { return r.json(); })
                    .then(function(res) {
                        if (res && res.status === 'success' && Array.isArray(res.models)) {
                            datalist.innerHTML = '';
                            res.models.forEach(function(m) {
                                var opt = document.createElement('option');
                                opt.value = m;
                                datalist.appendChild(opt);
                            });
                        }
                    })
                    .catch(function() {});
            }

            // Create custom model text input if not already present
            var customInput = document.getElementById('brand_model_custom_input');
            if (!customInput) {
                customInput = document.createElement('input');
                customInput.type = 'text';
                customInput.id = 'brand_model_custom_input';
                customInput.className = 'form-control d-none border-primary fw-semibold';
                customInput.placeholder = 'Type Brand / Model (e.g. HP Elitebook 840-g6)';
                customInput.setAttribute('list', 'brand_model_datalist');
                customInput.autocomplete = 'off';

                container.appendChild(customInput);

                // Listen to typing in custom input with debounced real-time lookup
                customInput.addEventListener('input', function() {
                    var val = this.value.trim();
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(function() {
                        if (val.length >= 2) {
                            fetchAndApplySpecs(val, '');
                        }
                    }, 250);
                });

                customInput.addEventListener('change', function() {
                    var val = this.value.trim();
                    if (val) fetchAndApplySpecs(val, '');
                });

                customInput.addEventListener('blur', function() {
                    var val = this.value.trim();
                    if (val) fetchAndApplySpecs(val, '');
                });
            }

            // Create small toggle link if #brand_model is currently a SELECT
            var toggleBtn = document.getElementById('btn_toggle_brand_model_mode');
            if (!toggleBtn && container) {
                toggleBtn = document.createElement('button');
                toggleBtn.type = 'button';
                toggleBtn.id = 'btn_toggle_brand_model_mode';
                toggleBtn.className = 'btn btn-link btn-sm py-0 px-1 text-decoration-none';
                toggleBtn.style.fontSize = '0.74rem';
                toggleBtn.style.position = 'absolute';
                toggleBtn.style.right = '10px';
                toggleBtn.style.top = '4px';
                toggleBtn.style.zIndex = '5';
                toggleBtn.innerHTML = '<i class="fas fa-keyboard me-1"></i>Type Custom';
                
                container.style.position = 'relative';
                container.appendChild(toggleBtn);

                toggleBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    var curBm = document.getElementById('brand_model');
                    if (!curBm || !customInput) return;

                    var isCustomVisible = !customInput.classList.contains('d-none');
                    if (isCustomVisible) {
                        // Switch back to select
                        customInput.classList.add('d-none');
                        customInput.name = 'brand_model_custom_temp';
                        curBm.classList.remove('d-none');
                        curBm.name = 'brand_model';
                        toggleBtn.innerHTML = '<i class="fas fa-keyboard me-1"></i>Type Custom';
                        if (curBm.value) {
                            triggerFromBrandModel(curBm);
                        }
                    } else {
                        // Switch to custom text input
                        curBm.classList.add('d-none');
                        curBm.name = 'brand_model_select_temp';
                        customInput.classList.remove('d-none');
                        customInput.name = 'brand_model';
                        customInput.value = (curBm.value && curBm.value !== 'Laptop' && curBm.value !== 'RF Laptop') ? curBm.value : '';
                        customInput.focus();
                        toggleBtn.innerHTML = '<i class="fas fa-list me-1"></i>Stock List';
                        if (customInput.value) {
                            fetchAndApplySpecs(customInput.value, '');
                        }
                    }
                });
            }

            // If brand_model is an INPUT directly
            if (bmEl.tagName === 'INPUT') {
                bmEl.setAttribute('list', 'brand_model_datalist');
                bmEl.addEventListener('input', function() {
                    var val = this.value.trim();
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(function() {
                        if (val.length >= 2) {
                            fetchAndApplySpecs(val, '');
                        }
                    }, 250);
                });
                bmEl.addEventListener('change', function() {
                    var val = this.value.trim();
                    if (val) fetchAndApplySpecs(val, '');
                });
                bmEl.addEventListener('blur', function() {
                    var val = this.value.trim();
                    if (val) fetchAndApplySpecs(val, '');
                });
            }
        }

        function triggerFromBrandModel(el) {
            if (!el) return;
            var val = (el.value || '').trim();
            var text = (el.options && el.selectedIndex >= 0) ? el.options[el.selectedIndex].textContent : '';
            var spec = '';

            // Check if stock_in_item_selector has selected item
            var stockSel = document.getElementById('stock_in_item_selector');
            if (stockSel && stockSel.value !== '') {
                var selectedOpt = stockSel.options[stockSel.selectedIndex];
                if (selectedOpt && selectedOpt.textContent) {
                    spec = selectedOpt.textContent;
                }
            }

            fetchAndApplySpecs(val, spec || text);
        }

        // Listen for changes on brand_model (whether input or select)
        document.addEventListener('change', function(e) {
            if (e.target && e.target.id === 'brand_model') {
                triggerFromBrandModel(e.target);
            }
            if (e.target && e.target.id === 'stock_in_item_selector') {
                var opt = e.target.options[e.target.selectedIndex];
                var optText = opt ? opt.textContent : '';
                var bmEl = document.getElementById('brand_model');
                var curBm = bmEl ? bmEl.value : '';
                fetchAndApplySpecs(curBm, optText);
            }
        });

        // Initialize controls once DOM is ready and after stock_in_autofill_card has run
        setupBrandModelControls();
        setTimeout(setupBrandModelControls, 500);
        setTimeout(setupBrandModelControls, 1500);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSpecAutofill);
    } else {
        initSpecAutofill();
    }
})();
