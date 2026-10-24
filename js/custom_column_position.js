// custom_column_position.js
// Moves custom columns (<th data-cc-after="...">) to the position chosen in "Add Column".
// data-cc-after holds a field name (e.g. "installed_location"), "__first__", or "" (keep at end).
// Built-in headers are matched by their text, so every category table works without extra markup.
(function () {
  function norm(s) {
    return String(s || '')
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '_')
      .replace(/^_+|_+$/g, '')
      .replace(/_(number|no)$/, '');
  }

  function headerKey(th) {
    return norm(th.getAttribute('data-cc-col') || th.getAttribute('data-col') || th.textContent);
  }

  function reorderTable(table) {
    var headRow = table.tHead ? table.tHead.rows[0] : null;
    if (!headRow || table.dataset.ccPositioned === '1') return;
    var headers = Array.prototype.slice.call(headRow.cells);
    var count = headers.length;
    var order = headers.map(function (_, i) { return i; });
    var moved = false;

    headers.forEach(function (th, idx) {
      if (!th.hasAttribute('data-cc-col')) return;
      var after = norm(th.getAttribute('data-cc-after'));
      if (!after) return;

      var pos = order.indexOf(idx);
      order.splice(pos, 1);
      var insertAt;
      if (th.getAttribute('data-cc-after') === '__first__') {
        insertAt = 0;
      } else {
        insertAt = -1;
        for (var k = 0; k < order.length; k++) {
          if (headerKey(headers[order[k]]) === after) { insertAt = k + 1; break; }
        }
        // Fallback: header text is a shortened field name (e.g. "Purchase From" for purchase_from_vendor)
        if (insertAt === -1) {
          for (var j = 0; j < order.length; j++) {
            var key = headerKey(headers[order[j]]);
            if (key && (after.indexOf(key + '_') === 0 || key.indexOf(after + '_') === 0)) { insertAt = j + 1; break; }
          }
        }
        if (insertAt === -1) { order.splice(pos, 0, idx); return; }
      }
      order.splice(insertAt, 0, idx);
      moved = true;
    });

    table.dataset.ccPositioned = '1';
    if (!moved) return;

    Array.prototype.forEach.call(table.rows, function (row) {
      if (row.cells.length !== count) return; // skip colspan / empty-state rows
      var cells = Array.prototype.slice.call(row.cells);
      order.forEach(function (i) { row.appendChild(cells[i]); });
    });
  }

  function apply(root) {
    (root || document).querySelectorAll('table').forEach(function (table) {
      if (table.querySelector('thead th[data-cc-col][data-cc-after]:not([data-cc-after=""])')) {
        reorderTable(table);
      }
    });
  }

  window.applyCustomColumnPositions = apply;
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { apply(); });
  } else {
    apply();
  }
})();
