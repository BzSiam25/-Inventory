// Notification inbox: open on row click (marks read first), mark one or all as read in place.
(function () {
  'use strict';
  var feedback = document.getElementById('historyFeedback');
  var markAll = document.getElementById('historyMarkAllBtn');

  function showError(text) { feedback.textContent = text; feedback.hidden = false; }
  function markRead(id) {
    var body = new URLSearchParams({ action: 'mark_read', id: String(id) });
    return fetch('ajax_notifications.php', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
      .then(function (d) { if (!d || !d.success) throw new Error(); return d; });
  }
  function setUnread(n) {
    var badge = document.getElementById('nhUnreadCount');
    if (badge) { badge.textContent = Number(n).toLocaleString(); badge.hidden = Number(n) === 0; }
    if (markAll) markAll.disabled = Number(n) === 0;
    document.querySelectorAll('.notification-badge, #notificationBadge, .notif-badge').forEach(function (b) { b.textContent = n; b.style.display = Number(n) ? '' : 'none'; });
  }
  function settle(row) {
    row.classList.remove('is-unread');
    ['.nh-dot', '.nh-mark'].forEach(function (s) { var el = row.querySelector(s); if (el) el.remove(); });
  }
  function open(row, newTab) {
    var href = row.dataset.href;
    if (!href) return;
    if (newTab || !row.classList.contains('is-unread')) { if (newTab) window.open(href, '_blank'); else window.location.href = href; return; }
    var go = function () { window.location.href = href; };
    markRead(row.dataset.id).then(go, go);
  }

  document.querySelectorAll('.nh-row').forEach(function (row) {
    if (!row.dataset.href) return;
    row.addEventListener('click', function (e) {
      if (e.target.closest('button')) return;
      if (e.target.closest('a')) { if (e.ctrlKey || e.metaKey || e.shiftKey) return; e.preventDefault(); }
      open(row, e.ctrlKey || e.metaKey);
    });
  });
  document.querySelectorAll('[data-mark]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var row = btn.closest('.nh-row');
      btn.disabled = true;
      markRead(btn.dataset.mark).then(function (d) { settle(row); setUnread(d.unread_count); })
        .catch(function () { btn.disabled = false; showError('Could not mark this notification as read. Please try again.'); });
    });
  });
  if (markAll) markAll.addEventListener('click', function () {
    markAll.disabled = true;
    markRead('all').then(function (d) { document.querySelectorAll('.nh-row.is-unread').forEach(settle); setUnread(d.unread_count || 0); })
      .catch(function () { markAll.disabled = false; showError('Could not mark notifications as read. Please try again.'); });
  });
})();
