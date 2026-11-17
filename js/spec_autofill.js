/**
 * js/spec_autofill.js - Dynamic & Real-time Asset Specification Auto-fetch
 * Automatically retrieves exact Processor, RAM, Display Size, NVMe, SSD, HDD
 * when Brand/Model or Stock item is selected or changed.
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

        function hasStockUnit() {
            return ['stock_in_id','stock_in_item_select','stock_in_item_selector'].some(function(id) {
                var field = document.getElementById(id);
                return field && field.value !== '' && (field.tagName !== 'SELECT' || field.selectedIndex > 0);
            });
        }

        // Perform AJAX lookup to fetch_model_specs.php
        function fetchAndApplySpecs(brandModel, specText) {
            var bm = (brandModel || '').trim();
            var sp = (specText || '').trim();

            if (hasStockUnit() || (!bm && !sp)) return;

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
                    if (hasStockUnit() || lastFetchedTerm !== cacheKey) return;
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

        function triggerLookup() {
            var bmEl = document.getElementById('brand_model');
            if (!bmEl) return;
            var bmVal = (bmEl.value || '').trim();
            var optText = (bmEl.tagName === 'SELECT' && bmEl.selectedIndex >= 0) ? bmEl.options[bmEl.selectedIndex].textContent : '';

            var specText = '';
            var stockSel = document.getElementById('stock_in_item_selector');
            if (stockSel && stockSel.value !== '') {
                var selectedOpt = stockSel.options[stockSel.selectedIndex];
                if (selectedOpt && selectedOpt.textContent) {
                    specText = selectedOpt.textContent;
                }
            }

            fetchAndApplySpecs(bmVal, specText || optText);
        }

        // Attach listeners directly to #brand_model if present or on document
        document.addEventListener('change', function(e) {
            if (e.target && (e.target.id === 'brand_model' || e.target.id === 'stock_in_item_selector')) {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(triggerLookup, 50);
            }
        });

        // If brand_model happens to be an input (e.g. when 0 stock items or standard form), listen to input event
        document.addEventListener('input', function(e) {
            if (e.target && e.target.id === 'brand_model' && e.target.tagName === 'INPUT') {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(triggerLookup, 300);
            }
        });

        // Trigger on initial load if brand_model already has a value
        setTimeout(function() {
            var bmEl = document.getElementById('brand_model');
            if (bmEl && bmEl.value) {
                triggerLookup();
            }
        }, 600);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSpecAutofill);
    } else {
        initSpecAutofill();
    }
})();
