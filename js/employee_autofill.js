
// Employee Autofill Handler with Keydown & Event Scoping
(function() {
    // Shared autofill execution function
    window.performEmployeeAutofill = function($input) {
        if (!$input || !$input.length) return;
        var emp_id = $input.val() ? $input.val().trim() : '';
        if (emp_id === '') return;

        var nameAttr = ($input.attr('name') || '').toLowerCase();
        var idAttr = ($input.attr('id') || '').toLowerCase();
        var isBeneficiary = $input.hasClass('b-emp-id') || nameAttr.indexOf('beneficiary') !== -1;
        var isExisting = nameAttr.indexOf('existing') !== -1 || idAttr.indexOf('existing') !== -1;
        var isPurchasedFor = nameAttr.indexOf('purchased') !== -1 || idAttr.indexOf('purchased') !== -1;

        // Determine container scope
        var $scope;
        if (isBeneficiary) {
            $scope = $input.closest('.beneficiary-card, .beneficiary-block');
        } else {
            $scope = $input.closest('.modal, form, .card, tr');
        }
        if (!$scope || !$scope.length) {
            $scope = isBeneficiary ? $input.parent() : $(document);
        }

        var findField = function(selectors) {
            if (isBeneficiary && $scope && $scope.length) {
                return $scope.find(selectors);
            }
            var $el = $scope.find(selectors);
            if (!$el.length) {
                $el = $(document).find(selectors);
            }
            return $el;
        };

        var setVal = function($field, val) {
            if (!$field || !$field.length) return;
            $field.each(function() {
                var $el = $(this);
                if ($el.is('select')) {
                    $el.val(val);
                    if (!$el.val() && val) {
                        $el.find('option').filter(function() {
                            return $(this).text().trim().toLowerCase() === String(val).trim().toLowerCase();
                        }).prop('selected', true);
                    }
                } else {
                    $el.val(val !== undefined && val !== null ? val : '');
                }
                $el.addClass('is-valid').removeClass('is-invalid');
                $el.trigger('input').trigger('change');
            });
        };

        $.post('fetch_employee.php', { emp_id: emp_id }, function(response) {
            try {
                var res = typeof response === 'object' ? response : JSON.parse(response);
                if (res.status === 'success' && res.data) {
                    var data = res.data;

                    if (isBeneficiary) {
                        if ($scope && $scope.length) {
                            setVal($scope.find('.b-name, input[name="beneficiary_name[]"]'), data.name);
                            setVal($scope.find('.b-desig, input[name="beneficiary_designation[]"]'), data.designation);
                            setVal($scope.find('.b-sec, input[name="beneficiary_section[]"]'), data.section);
                            setVal($scope.find('.b-dept, input[name="beneficiary_dept[]"]'), data.department);
                            setVal($scope.find('.b-join-date, input[name="emp_join_date[]"]'), data.date_of_joining);
                            if (typeof updateItemNumbers === 'function') {
                                updateItemNumbers();
                            }
                        }
                    } else if (isExisting) {
                        setVal(findField('input[name="existing_user"], input[name="existing_user_name"], #existing_user, #existing_user_name, #edit_existing_user, #edit_existing_user_name'), data.name);
                        setVal(findField('input[name="existing_user_designation"], input[name="user_designation"], #existing_user_designation, #user_designation, #edit_existing_user_designation'), data.designation);
                        setVal(findField('input[name="existing_section"], input[name="existing_user_section"], #existing_section, #existing_user_section, #edit_existing_section, #edit_existing_user_section'), data.section);
                        setVal(findField('input[name="existing_dept"], input[name="existing_user_dept"], #existing_dept, #existing_user_dept, #edit_existing_dept, #edit_existing_user_dept'), data.department);
                        setVal(findField('input[name="existing_company"], input[name="existing_user_company"], select[name="existing_company"], #existing_company, #existing_user_company, #edit_existing_company'), data.company);
                    } else if (isPurchasedFor) {
                        setVal(findField('input[name="purchased_for_user"], input[name="purchase_for_user"], #purchased_for_user, #purchase_for_user, #edit_purchased_for_user'), data.name);
                        setVal(findField('input[name="purchased_for_user_designation"], input[name="purchased_user_designation"], #purchased_for_user_designation, #purchased_user_designation, #edit_purchased_for_user_designation'), data.designation);
                        setVal(findField('input[name="purchased_for_user_section"], input[name="purchased_user_section"], #purchased_for_user_section, #purchased_user_section, #edit_purchased_for_user_section'), data.section);
                        setVal(findField('input[name="purchased_for_dept"], input[name="purchased_user_dept"], #purchased_for_dept, #purchased_user_dept, #edit_purchased_for_dept'), data.department);
                        setVal(findField('input[name="purchased_for_user_company"], input[name="existing_user_company"], input[name="consignee_company"], select[name="purchased_for_user_company"], #purchased_for_user_company'), data.company);
                    } else {
                        // Generic employee lookup (Requisition, Email info, User ID, Modal, etc.)
                        setVal(findField('input[name="requested_by"], #requested_by, input[name="name"], #name, input[name="modal_name"], #modal_name, input[name="user_name"], #user_name, input[name="purchased_for_user"]'), data.name);
                        setVal(findField('input[name="designation"], #designation, input[name="modal_designation"], #modal_designation, input[name="user_designation"], #user_designation'), data.designation);
                        setVal(findField('input[name="section"], #section, input[name="modal_section"], #modal_section, input[name="user_section"], #user_section, select[name="section"]'), data.section);
                        setVal(findField('input[name="dept"], #dept, input[name="department"], #department, input[name="modal_department"], #modal_department, input[name="user_dept"], #user_dept, select[name="department"], select[name="dept"]'), data.department);
                        setVal(findField('input[name="company"], #company, select[name="company"], select[name="company_name"]'), data.company);
                    }
                }
            } catch (e) {
                console.error("Error parsing employee data: ", e);
            }
        });
    };

    // Track explicit clicks on submit buttons
    var explicitSubmit = false;
    document.addEventListener('click', function(e) {
        var t = e.target;
        if (t && (t.type === 'submit' || (t.tagName === 'BUTTON' && t.getAttribute('type') === 'submit') || t.closest('button[type="submit"], input[type="submit"]'))) {
            explicitSubmit = true;
        }
    }, true);

    document.addEventListener('submit', function(e) {
        if (!explicitSubmit) {
            e.preventDefault();
            e.stopPropagation();
            return false;
        }
        explicitSubmit = false;
    }, true);

    // Capture-phase keydown event listener to block form submission on Enter key and immediately trigger autofill
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' || e.keyCode === 13) {
            var target = e.target;
            if (target && target.tagName === 'TEXTAREA') {
                return; // Allow multi-line comment entry
            }

            if (target && (target.tagName === 'INPUT' || target.tagName === 'SELECT') && target.type !== 'submit' && target.type !== 'button' && target.type !== 'reset') {
                e.preventDefault();
                e.stopPropagation();

                var $target = $(target);
                window.performEmployeeAutofill($target);

                // Focus next visible form input field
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
})();

$(document).ready(function() {
    var ID_SELECTORS = [
        'input[name="existing_user_id"]',
        'input[name="purchased_for_user_id"]',
        'input[name="purchased_user_id"]',
        'input[name="user_id"]',
        'input[name="emp_id"]',
        'input[name="beneficiary_emp_id[]"]',
        'input.b-emp-id',
        'input[name="emp_ids[]"]',
        'input#existing_user_id',
        'input#purchased_for_user_id',
        'input[id*="existing_user_id"]',
        'input[id*="purchased_for_user_id"]'
    ].join(', ');

    $(document).on('change blur', ID_SELECTORS, function() {
        window.performEmployeeAutofill($(this));
    });

    // Debounced input lookup: if user enters 4+ digits, auto-fetch after 400ms
    var typingTimer;
    $(document).on('input', ID_SELECTORS, function() {
        var $this = $(this);
        clearTimeout(typingTimer);
        var val = $this.val() ? $this.val().trim() : '';
        if (val.length >= 4) {
            typingTimer = setTimeout(function() {
                window.performEmployeeAutofill($this);
            }, 400);
        }
    });
});
