// Live password checklist + progress bar for any <input data-password-policy>.
// Rules mirror inventory_password_rules() in password_helper.php.
(function () {
  'use strict';
  var RULES = [
    ['length', 'At least 8 characters', function (p) { return p.length >= 8; }],
    ['upper', 'An uppercase letter (A-Z)', function (p) { return /[A-Z]/.test(p); }],
    ['lower', 'A lowercase letter (a-z)', function (p) { return /[a-z]/.test(p); }],
    ['number', 'A number (0-9)', function (p) { return /[0-9]/.test(p); }],
    ['special', 'A special character (e.g. @ # $ !)', function (p) { return /[^A-Za-z0-9\s]/.test(p); }]
  ];
  var LEVELS = ['Too weak', 'Weak', 'Fair', 'Good', 'Strong', 'Very strong'];

  function attach(input) {
    if (input.dataset.passwordPolicyReady) return;
    input.dataset.passwordPolicyReady = '1';
    var box = document.createElement('div');
    box.className = 'pw-policy';
    box.setAttribute('aria-live', 'polite');
    var head = document.createElement('div'); head.className = 'pw-policy-head';
    var label = document.createElement('span'); label.className = 'pw-policy-label';
    var score = document.createElement('span'); score.className = 'pw-policy-score';
    head.appendChild(label); head.appendChild(score);
    var bar = document.createElement('div'); bar.className = 'pw-policy-bar';
    bar.setAttribute('role', 'progressbar'); bar.setAttribute('aria-valuemin', '0'); bar.setAttribute('aria-valuemax', String(RULES.length));
    var fill = document.createElement('span'); bar.appendChild(fill);
    var list = document.createElement('ul'); list.className = 'pw-policy-list';
    var items = RULES.map(function (r) { var li = document.createElement('li'); li.textContent = r[1]; list.appendChild(li); return li; });
    box.appendChild(head); box.appendChild(bar); box.appendChild(list);
    var anchor = input.closest('.input-group, .input-wrap, .pw-field') || input;
    anchor.insertAdjacentElement('afterend', box);

    function update() {
      var p = input.value, met = 0;
      RULES.forEach(function (r, i) { var ok = r[2](p); items[i].classList.toggle('ok', ok); if (ok) met++; });
      var pct = met / RULES.length * 100;
      fill.style.width = pct + '%';
      box.dataset.level = String(met);
      bar.setAttribute('aria-valuenow', String(met));
      label.textContent = p ? LEVELS[met] : 'Password strength';
      score.textContent = met + '/' + RULES.length + ' criteria';
      var optional = input.dataset.passwordOptional === '1' && p === '';
      input.setCustomValidity(optional || met === RULES.length ? '' : 'Meet all password criteria: ' + RULES.filter(function (r) { return !r[2](p); }).map(function (r) { return r[1]; }).join(', '));
      box.classList.toggle('pw-policy-idle', p === '');
    }
    input.addEventListener('input', update);
    input.addEventListener('change', update);
    update();
    input.passwordPolicyUpdate = update;
  }

  window.inventoryPasswordPolicy = { attach: attach, check: function (p) { return RULES.every(function (r) { return r[2](p); }); } };
  function scan() { document.querySelectorAll('input[data-password-policy]').forEach(attach); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', scan); else scan();
})();
