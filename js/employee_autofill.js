// Capture-phase keydown event listener to block form submission on Enter key
(function() {
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' || e.keyCode === 13) {
            var target = e.target;
            if (target && target.tagName === 'INPUT' && target.type !== 'submit' && target.type !== 'button' && target.type !== 'reset') {
                e.preventDefault();
                e.stopPropagation();

                // Dispatch change and blur events to execute autofill lookup
                target.dispatchEvent(new Event('change', { bubbles: true }));
                target.dispatchEvent(new Event('blur', { bubbles: true }));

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

    // A global delegated event listener for any input that represents a User ID.
    // It targets fields ending in "_id" or specific known fields like 'user_id', 'existing_user_id', 'purchased_for_user_id', 'emp_id'
    $(document).on('change blur', 'input[name="existing_user_id"], input[name="purchased_for_user_id"], input[name="user_id"], input[name="emp_id"]', function() {
        var $input = $(this);
        var emp_id = $input.val().trim();
        var prefix = '';

        // Determine the prefix to locate the corresponding name/designation/dept/section/company fields
        var nameAttr = $input.attr('name');
        if (nameAttr === 'existing_user_id') {
            prefix = 'existing_'; // Targets existing_user, existing_user_designation, existing_section, existing_dept, existing_company
        } else if (nameAttr === 'purchased_for_user_id') {
            prefix = 'purchased_for_'; // Targets purchased_for_user, purchased_for_user_designation, purchased_for_user_section, purchased_for_dept, purchased_for_user_company
        } else if (nameAttr === 'user_id') {
            prefix = ''; // user_id fields are usually named user_designation, user_dept, section, company etc.
        }

        var $form = $input.closest('form');
        var findField = function(selector) {
            var $el = $form.length ? $form.find(selector) : $(selector);
            return $el.length ? $el : $(selector);
        };

        if (emp_id !== '') {
            $.post('fetch_employee.php', { emp_id: emp_id }, function(response) {
                try {
                    var res = typeof response === 'object' ? response : JSON.parse(response);
                    if (res.status === 'success') {
                        var data = res.data;
                        
                        // Autofill Name
                        var $nameField = findField('input[name="' + prefix + 'user_name"], input[name="' + prefix + 'user"]');
                        if ($nameField.length === 0 && prefix === '') $nameField = findField('input[name="purchased_for_user"]');
                        if ($nameField.length > 0) {
                            $nameField.val(data.name || '').addClass('is-valid');
                        }

                        // Autofill Designation
                        var $desigField = findField('input[name="' + prefix + 'user_designation"], input[name="' + prefix + 'designation"], input[name="user_designation"]');
                        if ($desigField.length > 0) {
                            $desigField.val(data.designation || '').addClass('is-valid');
                        }

                        // Autofill Section
                        var $sectionField = findField('input[name="' + prefix + 'user_section"], input[name="' + prefix + 'section"], input[name="section"]');
                        if ($sectionField.length > 0) {
                            $sectionField.val(data.section || '').addClass('is-valid');
                        }

                        // Autofill Department
                        var $deptField = findField('input[name="' + prefix + 'user_dept"], input[name="' + prefix + 'dept"]');
                        if ($deptField.length > 0) {
                            $deptField.val(data.department || '').addClass('is-valid');
                        }

                        // Autofill Company
                        var $companyField = findField('input[name="' + prefix + 'company"], input[name="' + prefix + 'user_company"]');
                        if ($companyField.length > 0) {
                            $companyField.val(data.company || '').addClass('is-valid');
                        }

                        // Floating labels workaround: force focus/input event to move the label up after autofill
                        setTimeout(function() {
                            if ($nameField.length > 0) $nameField.trigger('change').trigger('input');
                            if ($desigField.length > 0) $desigField.trigger('change').trigger('input');
                            if ($sectionField.length > 0) $sectionField.trigger('change').trigger('input');
                            if ($deptField.length > 0) $deptField.trigger('change').trigger('input');
                            if ($companyField.length > 0) $companyField.trigger('change').trigger('input');
                        }, 100);

                    } else {
                        // User not found
                        var nameSelector = 'input[name="' + prefix + 'user_name"], input[name="' + prefix + 'user"]';
                        var desigSelector = 'input[name="' + prefix + 'user_designation"], input[name="' + prefix + 'designation"]';
                        var sectionSelector = 'input[name="' + prefix + 'user_section"], input[name="' + prefix + 'section"], input[name="section"]';
                        var deptSelector = 'input[name="' + prefix + 'user_dept"], input[name="' + prefix + 'dept"]';
                        var companySelector = 'input[name="' + prefix + 'company"], input[name="' + prefix + 'user_company"]';
                        
                        if (prefix === '') {
                            nameSelector += ', input[name="purchased_for_user"]';
                        }
                        
                        findField(nameSelector + ', ' + desigSelector + ', ' + sectionSelector + ', ' + deptSelector + ', ' + companySelector).removeClass('is-valid').val('');
                    }
                } catch (e) {
                    console.error("Error parsing employee data: ", e);
                }
            });
        }
    });
});
