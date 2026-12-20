/**
 * js/employee_autofill.js - Universal Employee Autofill Handler
 * Dual compatibility: Native Vanilla JS + jQuery.
 * Handles instant lookup, debounced input, blur, change, paste, and Enter key.
 * Automatically synchronizes employee details across all asset categories and requisitions.
 */
(function() {
    'use strict';

    // Helper: Dynamic URL resolution for fetch_employee.php
    function getFetchUrl() {
        var path = window.location.pathname;
        var dir = path.substring(0, path.lastIndexOf('/') + 1);
        return dir + 'fetch_employee.php';
    }

    // List of ID field identifiers (by name, id, or class)
    var ID_MATCH_REGEX = /^(existing_user_id|purchased_for_user_id|purchased_user_id|user_id|emp_id|beneficiary_emp_id(\[\])?|modal_existing_user_id|edit_existing_user_id)$/i;

    function isIdElement(el) {
        if (!el || el.tagName !== 'INPUT' || el.closest('form')?.dataset.stockAutofilling === 'true') return false;
        var name = (el.getAttribute('name') || '').trim();
        var id = (el.getAttribute('id') || '').trim();
        var cls = el.className || '';

        if (ID_MATCH_REGEX.test(name) || ID_MATCH_REGEX.test(id)) return true;
        if (cls.indexOf('b-emp-id') !== -1 || cls.indexOf('input-with-fetch') !== -1) return true;
        if (name.indexOf('existing_user_id') !== -1 || id.indexOf('existing_user_id') !== -1) return true;
        if (name.indexOf('purchased_for_user_id') !== -1 || id.indexOf('purchased_for_user_id') !== -1) return true;
        return false;
    }

    // Set value on input/select with full event dispatching
    function setFieldValue(el, val) {
        if (!el) return;
        var cleanVal = (val !== null && val !== undefined) ? String(val) : '';

        if (el.tagName === 'SELECT') {
            var matched = false;
            for (var i = 0; i < el.options.length; i++) {
                var opt = el.options[i];
                if (opt.value == cleanVal || opt.textContent.trim().toLowerCase() === cleanVal.toLowerCase()) {
                    el.selectedIndex = i;
                    matched = true;
                    break;
                }
            }
            if (!matched && cleanVal) {
                var newOpt = document.createElement('option');
                newOpt.value = cleanVal;
                newOpt.textContent = cleanVal;
                newOpt.selected = true;
                el.appendChild(newOpt);
            }
        } else {
            el.value = cleanVal;
        }

        el.classList.remove('is-invalid');
        el.classList.add('is-valid');

        // Dispatch native events for vanilla and framework listeners
        try { el.dispatchEvent(new Event('input', { bubbles: true })); } catch (e) {}
        try { el.dispatchEvent(new Event('change', { bubbles: true })); } catch (e) {}

        // Trigger jQuery events if available
        if (typeof window.jQuery !== 'undefined') {
            try { window.jQuery(el).trigger('input').trigger('change'); } catch (e) {}
        }
    }

    // Main autofill function
    window.performEmployeeAutofill = function(inputEl) {
        // Unpack jQuery object if passed
        var el = (inputEl && inputEl.jquery) ? inputEl[0] : inputEl;
        if (!el || !el.value || el.closest('form')?.dataset.stockAutofilling === 'true') return;

        var emp_id = el.value.trim();
        if (!emp_id) return;

        var requestForm = el.closest('form');
        var stockVersion = requestForm?.dataset.stockSelectionVersion || '';
        var nameAttr = (el.getAttribute('name') || '').toLowerCase();
        var idAttr = (el.getAttribute('id') || '').toLowerCase();
        var isBeneficiary = (el.className && el.className.indexOf('b-emp-id') !== -1) || nameAttr.indexOf('beneficiary') !== -1;
        var isExisting = nameAttr.indexOf('existing') !== -1 || idAttr.indexOf('existing') !== -1;
        var isPurchasedFor = nameAttr.indexOf('purchased') !== -1 || idAttr.indexOf('purchased') !== -1;

        // Determine context container scope
        var scope = null;
        if (isBeneficiary) {
            scope = el.closest('.beneficiary-card, .beneficiary-block, tr');
        } else {
            scope = el.closest('.modal, tr, form');
        }
        if (!scope) {
            scope = document;
        }

        // Helper to locate target elements within scope or document
        function findElements(selector) {
            var els = [];
            if (scope && scope !== document) {
                els = Array.from(scope.querySelectorAll(selector));
            }
            if (els.length === 0 && !isBeneficiary) {
                els = Array.from(document.querySelectorAll(selector));
            }
            return els;
        }

        function populate(selector, value) {
            var elements = findElements(selector);
            elements.forEach(function(targetEl) {
                // Don't overwrite the ID input that initiated the autofill
                if (targetEl === el) return;
                setFieldValue(targetEl, value);
            });
        }

        // Send lookup request using Fetch API with fallback to XMLHttpRequest
        var fetchUrl = getFetchUrl();
        var postData = 'emp_id=' + encodeURIComponent(emp_id);

        fetch(fetchUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: postData
        })
        .then(function(response) {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            return response.json();
        })
        .then(function(res) {
            if (el.value.trim() !== emp_id || (requestForm?.dataset.stockSelectionVersion || '') !== stockVersion) return;
            if (res && res.status === 'success' && res.data) {
                var data = res.data;

                if (isBeneficiary) {
                    if (scope && scope !== document) {
                        var bName = scope.querySelector('.b-name, input[name="beneficiary_name[]"]');
                        var bDesig = scope.querySelector('.b-desig, input[name="beneficiary_designation[]"]');
                        var bSec = scope.querySelector('.b-sec, input[name="beneficiary_section[]"]');
                        var bDept = scope.querySelector('.b-dept, input[name="beneficiary_dept[]"]');
                        var bDate = scope.querySelector('.b-join-date, input[name="emp_join_date[]"]');

                        if (bName) setFieldValue(bName, data.name);
                        if (bDesig) setFieldValue(bDesig, data.designation);
                        if (bSec) setFieldValue(bSec, data.section);
                        if (bDept) setFieldValue(bDept, data.department);
                        if (bDate) setFieldValue(bDate, data.date_of_joining);

                        if (typeof window.updateItemNumbers === 'function') {
                            window.updateItemNumbers();
                        }
                    }
                } else if (isExisting) {
                    // 1. Employee Name
                    populate('input[name="existing_user"], input[name="existing_user_name"], #existing_user, #existing_user_name, #edit_existing_user, #edit_existing_user_name', data.name);
                    
                    // 2. Designation
                    populate('input[name="existing_user_designation"], input[name="user_designation"], #existing_user_designation, #user_designation, #edit_existing_user_designation, #edit_user_designation', data.designation);
                    
                    // 3. Section
                    populate('input[name="existing_section"], input[name="existing_user_section"], #existing_section, #existing_user_section, #edit_existing_section, #edit_existing_user_section', data.section);
                    
                    // 4. Department
                    populate('input[name="existing_dept"], input[name="existing_user_dept"], #existing_dept, #existing_user_dept, #edit_existing_dept, #edit_existing_user_dept', data.department);
                    
                    // 5. Company
                    populate('input[name="existing_company"], input[name="existing_user_company"], select[name="existing_company"], select[name="existing_user_company"], #existing_company, #existing_user_company, #edit_existing_company, #edit_existing_user_company', data.company);
                } else if (isPurchasedFor) {
                    // 1. Purchased for User Name
                    populate('input[name="purchased_for_user"], input[name="purchase_for_user"], input[name="purchase_for"], #purchased_for_user, #purchase_for_user, #purchase_for, #edit_purchased_for_user', data.name);
                    
                    // 2. Designation
                    populate('input[name="purchased_for_user_designation"], input[name="purchased_user_designation"], #purchased_for_user_designation, #purchased_user_designation, #edit_purchased_for_user_designation', data.designation);
                    
                    // 3. Section
                    populate('input[name="purchased_for_user_section"], input[name="purchased_user_section"], #purchased_for_user_section, #purchased_user_section, #edit_purchased_for_user_section', data.section);
                    
                    // 4. Department
                    populate('input[name="purchased_for_dept"], input[name="purchased_user_dept"], #purchased_for_dept, #purchased_user_dept, #edit_purchased_for_dept', data.department);
                    
                    // 5. Company
                    populate('input[name="purchased_for_user_company"], select[name="purchased_for_user_company"], #purchased_for_user_company', data.company);
                } else {
                    // Generic employee lookup (e.g. accessories_and_others.php with user_id, requisitions, modals)
                    populate('input[name="purchased_for_user"], input[name="requested_by"], #requested_by, input[name="name"], #name, input[name="modal_name"], #modal_name, input[name="user_name"], #user_name', data.name);
                    populate('input[name="user_designation"], input[name="designation"], #designation, input[name="modal_designation"], #modal_designation', data.designation);
                    populate('input[name="section"], #section, input[name="modal_section"], #modal_section, input[name="user_section"], #user_section, select[name="section"]', data.section);
                    populate('input[name="user_dept"], input[name="dept"], #dept, input[name="department"], #department, input[name="modal_department"], #modal_department, select[name="department"], select[name="dept"]', data.department);
                    populate('input[name="company"], #company, select[name="company"], select[name="company_name"]', data.company);
                }

                // Success visual indicator on the ID input
                el.classList.remove('is-invalid');
                el.classList.add('is-valid');
            }
        })
        .catch(function(err) {
            console.warn('[EmployeeAutofill] Lookup error:', err);
        });
    };

    // Global Event Listeners Setup
    function initListeners() {
        var typingTimer = null;

        // 1. Input event with debounce
        document.addEventListener('input', function(e) {
            var target = e.target;
            if (!isIdElement(target)) return;

            clearTimeout(typingTimer);
            var val = (target.value || '').trim();
            if (val.length >= 3) {
                typingTimer = setTimeout(function() {
                    window.performEmployeeAutofill(target);
                }, 350);
            }
        }, true);

        // 2. Change event (immediate lookup)
        document.addEventListener('change', function(e) {
            var target = e.target;
            if (!isIdElement(target)) return;
            window.performEmployeeAutofill(target);
        }, true);

        // 3. Blur event (immediate lookup on field exit)
        document.addEventListener('blur', function(e) {
            var target = e.target;
            if (!isIdElement(target)) return;
            window.performEmployeeAutofill(target);
        }, true);

        // 4. Paste event (delayed slightly to allow pasted text into element)
        document.addEventListener('paste', function(e) {
            var target = e.target;
            if (!isIdElement(target)) return;
            setTimeout(function() {
                window.performEmployeeAutofill(target);
            }, 50);
        }, true);

        // 5. Enter key blocker & autofill trigger
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.keyCode === 13) {
                var target = e.target;
                if (!target || target.tagName === 'TEXTAREA') return; // Allow multiline comments

                if ((target.tagName === 'INPUT' || target.tagName === 'SELECT') && target.type !== 'submit' && target.type !== 'button' && target.type !== 'reset') {
                    e.preventDefault();
                    e.stopPropagation();

                    // If Enter was pressed on an ID element, immediately run autofill
                    if (isIdElement(target)) {
                        window.performEmployeeAutofill(target);
                    }

                    // Focus next form field
                    var form = target.closest('form');
                    if (form) {
                        var elements = Array.from(form.querySelectorAll('input:not([type="hidden"]), select, textarea'))
                            .filter(function(el) { return el.offsetParent !== null && !el.disabled && el.tabIndex !== -1; });
                        var idx = elements.indexOf(target);
                        if (idx > -1 && idx < elements.length - 1) {
                            elements[idx + 1].focus();
                        }
                    }
                    return false;
                }
            }
        }, true);

        // 6. Submit button debounce (prevents duplicate submissions)
        // Async forms with their own submission lock must keep control of their buttons.
        var explicitSubmit = false;
        var isSubmitting = false;

        document.addEventListener('click', function(e) {
            var t = e.target;
            if (t.closest('form[data-manages-submit]')) return;
            if (t && (t.type === 'submit' || (t.tagName === 'BUTTON' && t.getAttribute('type') === 'submit') || t.closest('button[type="submit"], input[type="submit"]'))) {
                if (isSubmitting) {
                    e.preventDefault();
                    e.stopPropagation();
                    return false;
                }
                explicitSubmit = true;
            }
        }, true);

        document.addEventListener('submit', function(e) {
            if (e.target.hasAttribute('data-manages-submit')) return;
            if (!explicitSubmit || isSubmitting) {
                e.preventDefault();
                e.stopPropagation();
                return false;
            }
            isSubmitting = true;
            explicitSubmit = false;

            var form = e.target;
            var submitBtns = form.querySelectorAll('button[type="submit"], input[type="submit"]');
            submitBtns.forEach(function(btn) {
                btn.disabled = true;
            });

            setTimeout(function() {
                isSubmitting = false;
                submitBtns.forEach(function(btn) {
                    btn.disabled = false;
                });
            }, 4000);
        }, true);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initListeners);
    } else {
        initListeners();
    }
})();
