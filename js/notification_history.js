// Notification history: mark one or all notifications as read without losing your place.
(function () {
  'use strict';
  var feedback = document.getElementById('historyFeedback');
  var unreadEl = document.getElementById('nhUnreadCount');
  var markAll = document.getElementById('historyMarkAllBtn');

  function showError(text) { feedback.textContent = text; feedback.hidden = false; }
  function markRead(id) {
    var body = new URLSearchParams({ action: 'mark_read', id: String(id) });
    return fetch('ajax_notifications.php', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
      .then(function (d) { if (!d || !d.success) throw new Error(); return d; });
  }
  function setUnread(n) {
    if (unreadEl) unreadEl.textContent = Number(n).toLocaleString();
    if (markAll) markAll.disabled = Number(n) === 0;
    document.querySelectorAll('.notification-badge, #notificationBadge, .notif-badge').forEach(function (b) {
      b.textContent = n; b.style.display = Number(n) ? '' : 'none';
    });
  }
  function settle(item) {
    item.classList.remove('is-unread');
    item.classList.add('just-read');
    var dot = item.querySelector('.nh-unread-dot'); if (dot) dot.remove();
    var btn = item.querySelector('.nh-mark'); if (btn) btn.remove();
  }

  document.querySelectorAll('[data-mark]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var item = btn.closest('.nh-item');
      btn.disabled = true;
      markRead(btn.dataset.mark).then(function (d) { settle(item); setUnread(d.unread_count); })
        .catch(function () { btn.disabled = false; showError('Could not mark this notification as read. Please try again.'); });
    });
  });

  // Opening an unread notification marks it read first (navigation continues either way).
  document.querySelectorAll('[data-open]').forEach(function (link) {
    link.addEventListener('click', function (e) {
      var item = link.closest('.nh-item');
      if (!item.classList.contains('is-unread') || e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1) return;
      e.preventDefault();
      var go = function () { window.location.href = link.href; };
      markRead(link.dataset.open).then(go, go);
    });
  });

  if (markAll) markAll.addEventListener('click', function () {
    markAll.disabled = true;
    markRead('all').then(function () { window.location.reload(); })
      .catch(function () { markAll.disabled = false; showError('Could not mark notifications as read. Please try again.'); });
  });
})();
