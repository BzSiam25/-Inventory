// Password Reset page: search/filter accounts and open the reset dialog.
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var dialog = $('prDialog'), rows = Array.prototype.slice.call(document.querySelectorAll('.pr-table tbody tr'));
  function filter() {
    var q = ($('prSearch') ? $('prSearch').value : '').trim().toLowerCase(), role = $('prRole') ? $('prRole').value : '', shown = 0;
    rows.forEach(function (r) { var ok = (!q || r.dataset.search.indexOf(q) !== -1) && (!role || r.dataset.role === role); r.hidden = !ok; if (ok) shown++; });
    $('prEmpty').hidden = shown > 0;
  }
  if ($('prSearch')) $('prSearch').addEventListener('input', filter);
  if ($('prRole')) $('prRole').addEventListener('change', filter);

  function checkMatch() {
    var a = $('prNew').value, b = $('prConfirm').value, m = $('prMatch');
    if (!b) { m.textContent = ''; m.className = 'pr-match'; $('prConfirm').setCustomValidity(''); return; }
    var ok = a === b;
    m.textContent = ok ? 'Passwords match' : 'Passwords do not match';
    m.className = 'pr-match ' + (ok ? 'ok' : 'bad');
    $('prConfirm').setCustomValidity(ok ? '' : 'Passwords do not match');
  }
  $('prNew').addEventListener('input', checkMatch);
  $('prConfirm').addEventListener('input', checkMatch);

  function open(btn) {
    var self = btn.dataset.self === '1';
    $('prForm').reset();
    $('prAccount').value = btn.dataset.reset;
    $('prDialogTitle').textContent = (self ? 'Change your password' : 'Reset password for ' + btn.dataset.name);
    $('prDialogDetail').textContent = btn.dataset.detail;
    $('prVerifyLabel').textContent = self ? 'Current password' : 'Your password (to authorise this reset)';
    $('prVerifyHelp').textContent = self ? 'Enter the password you use now.' : 'Enter your own sign-in password, not ' + btn.dataset.name + '’s.';
    if ($('prNew').passwordPolicyUpdate) $('prNew').passwordPolicyUpdate();
    checkMatch();
    dialog.showModal();
    $('prNew').focus();
  }
  document.querySelectorAll('[data-reset]').forEach(function (b) { b.addEventListener('click', function () { open(b); }); });
  var close = function () { dialog.close(); };
  $('prClose').addEventListener('click', close);
  $('prCancel').addEventListener('click', close);
  document.querySelectorAll('[data-toggle-pw]').forEach(function (b) {
    b.addEventListener('click', function () {
      var f = $(b.dataset.togglePw), show = f.type === 'password';
      f.type = show ? 'text' : 'password'; b.querySelector('i').className = show ? 'far fa-eye-slash' : 'far fa-eye';
      b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  });
  if (window.passwordResetOpen) {
    var again = document.querySelector('[data-reset="' + CSS.escape(window.passwordResetOpen) + '"]');
    if (again) open(again);
  } else if (rows.length === 1) {
    // Moderators see only themselves: open the form directly.
    open(rows[0].querySelector('[data-reset]'));
  }
})();
