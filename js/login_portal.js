// Show/hide password on the sign-in pages; remember the last company on the company page.
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var field = document.getElementById(btn.getAttribute('data-toggle-password'));
      var icon = btn.querySelector('i');
      var show = field.type === 'password';
      field.type = show ? 'text' : 'password';
      if (icon) icon.className = show ? 'far fa-eye-slash' : 'far fa-eye';
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  });
  var company = document.getElementById('factory_name');
  if (company) {
    try {
      var saved = localStorage.getItem('inventory_login_company');
      if (!company.value && saved && company.querySelector('option[value="' + CSS.escape(saved) + '"]')) company.value = saved;
      company.addEventListener('change', function () { localStorage.setItem('inventory_login_company', company.value); });
    } catch (e) {}
  }
});
