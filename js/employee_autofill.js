$(document).ready(function() {
    // A global delegated event listener for any input that represents a User ID.
    // It targets fields ending in "_id" or specific known fields like 'user_id', 'existing_user_id', 'purchased_for_user_id'
    $(document).on('change blur', 'input[name="existing_user_id"], input[name="purchased_for_user_id"], input[name="user_id"]', function() {
        var $input = $(this);
        var emp_id = $input.val().trim();
        var prefix = '';

        // Determine the prefix to locate the corresponding name/designation/dept fields
        var nameAttr = $input.attr('name');
        if (nameAttr === 'existing_user_id') {
            prefix = 'existing_'; // Targets existing_user_name, existing_user_designation, existing_dept or existing_user_dept
        } else if (nameAttr === 'purchased_for_user_id') {
            prefix = 'purchased_for_'; 
        } else if (nameAttr === 'user_id') {
            prefix = ''; // user_id fields are usually named user_designation, user_dept, etc.
        }

        if (emp_id !== '') {
            $.post('fetch_employee.php', { emp_id: emp_id }, function(response) {
                try {
                    var res = typeof response === 'object' ? response : JSON.parse(response);
                    if (res.status === 'success') {
                        var data = res.data;
                        
                        // Autofill Name
                        var $nameField = $('input[name="' + prefix + 'user_name"], input[name="' + prefix + 'user"]');
                        if($nameField.length === 0 && prefix === '') $nameField = $('input[name="purchased_for_user"]'); // Fallback for accessories
                        if ($nameField.length > 0) {
                            $nameField.val(data.name).addClass('is-valid');
                        }

                        // Autofill Designation
                        var $desigField = $('input[name="' + prefix + 'user_designation"], input[name="' + prefix + 'designation"], input[name="user_designation"]');
                        if ($desigField.length > 0) {
                            $desigField.val(data.designation).addClass('is-valid');
                        }

                        // Autofill Department
                        var $deptField = $('input[name="' + prefix + 'user_dept"], input[name="' + prefix + 'dept"]');
                        if ($deptField.length > 0) {
                            $deptField.val(data.department).addClass('is-valid');
                        }

                        // Floating labels workaround: force focus to move the label up after autofill
                        setTimeout(function() {
                            if ($nameField.length > 0) $nameField.trigger('change');
                            if ($desigField.length > 0) $desigField.trigger('change');
                            if ($deptField.length > 0) $deptField.trigger('change');
                        }, 100);

                    } else {
                        // User not found
                        var nameSelector = 'input[name="' + prefix + 'user_name"], input[name="' + prefix + 'user"]';
                        var desigSelector = 'input[name="' + prefix + 'user_designation"], input[name="' + prefix + 'designation"]';
                        var deptSelector = 'input[name="' + prefix + 'user_dept"], input[name="' + prefix + 'dept"]';
                        
                        if (prefix === '') {
                            nameSelector += ', input[name="purchased_for_user"]';
                        }
                        
                        $(nameSelector + ', ' + desigSelector + ', ' + deptSelector).removeClass('is-valid').val('');
                    }
                } catch (e) {
                    console.error("Error parsing employee data: ", e);
                }
            });
        }
    });
});
