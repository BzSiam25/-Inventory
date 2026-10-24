// all_data_table.js
// Client-side table for all_data.php (standalone page and the All Table Data AJAX panel):
// search, paging, column visibility, row selection kept across pages, and export of
// selected rows + chosen columns to Excel/CSV (SheetJS).
(function ($) {
  'use strict';

  window.initAllDataTable = function (opts) {
    opts = opts || {};
    var cfg = window.__allDataConfig;
    var $table = $('#myTable');
    if (!cfg || !$table.length) return;

    if ($.fn.dataTable.isDataTable($table)) {
      $table.DataTable().destroy();
    }

    // Modals must live directly under <body> (the AJAX panel is replaced on every load)
    var $exportModal = $('#allDataCard').nextAll('#adExportModal').first();
    if ($exportModal.length) {
      $('body > #adExportModal').remove();
      $exportModal.appendTo('body');
    }

    var selected = new Set();
    var table = $table.DataTable({
      dom: 'rt',
      paging: true,
      pageLength: 20,
      info: false,
      ordering: true,
      order: [],
      autoWidth: false,
      columnDefs: [{ targets: 0, orderable: false, searchable: false }],
      language: {
        emptyTable: 'There is no data in this table.',
        zeroRecords: 'No matching records found.'
      }
    });

    // ── Selection ─────────────────────────────────────────────────────
    function filteredIndexes() {
      return table.rows({ search: 'applied', order: 'applied' }).indexes().toArray();
    }

    function syncSelectionUi() {
      $table.find('tbody .ad-row-check').each(function () {
        var idx = +this.dataset.idx;
        this.checked = selected.has(idx);
        $(this).closest('tr').toggleClass('table-primary', this.checked);
      });
      var filtered = filteredIndexes();
      var selInFilter = filtered.filter(function (i) { return selected.has(i); }).length;
      var all = document.getElementById('ad-check-all');
      if (all) {
        all.checked = filtered.length > 0 && selInFilter === filtered.length;
        all.indeterminate = selInFilter > 0 && selInFilter < filtered.length;
      }
      $('#ad-selected-count').text(selected.size);
      $('#ad-selected-badge').toggleClass('d-none', selected.size === 0);
    }

    $table.off('change.ad').on('change.ad', '.ad-row-check', function () {
      var idx = +this.dataset.idx;
      if (this.checked) selected.add(idx); else selected.delete(idx);
      syncSelectionUi();
    });

    $('#ad-check-all').off('change.ad').on('change.ad', function () {
      var check = this.checked;
      filteredIndexes().forEach(function (i) {
        if (check) selected.add(i); else selected.delete(i);
      });
      syncSelectionUi();
    });

    $('#ad-clear-selection').off('click.ad').on('click.ad', function (e) {
      e.preventDefault();
      selected.clear();
      syncSelectionUi();
    });

    // ── Paging footer ─────────────────────────────────────────────────
    function renderPager() {
      var info = table.page.info();
      var $pager = $('#ad-pager').empty();
      $('#ad-page-info').text(info.recordsDisplay
        ? 'Showing ' + (info.start + 1) + ' to ' + info.end + ' of ' + info.recordsDisplay + ' entries' +
          (info.recordsDisplay !== info.recordsTotal ? ' (filtered from ' + info.recordsTotal + ')' : '')
        : 'No entries');
      if (info.pages <= 1) return;

      function add(label, page, disabled, active) {
        var $li = $('<li class="page-item"></li>').toggleClass('disabled', !!disabled).toggleClass('active', !!active);
        $('<a class="page-link" href="#"></a>').text(label).on('click', function (e) {
          e.preventDefault();
          if (!disabled && !active) table.page(page).draw('page');
        }).appendTo($li);
        $pager.append($li);
      }
      var cur = info.page, last = info.pages - 1;
      add('Previous', cur - 1, cur === 0);
      var start = Math.max(0, cur - 1), end = Math.min(last, start + 2);
      if (start > 0) { add('1', 0); if (start > 1) add('…', 0, true); }
      for (var p = start; p <= end; p++) add(String(p + 1), p, false, p === cur);
      if (end < last) { if (end < last - 1) add('…', 0, true); add(String(last + 1), last); }
      add('Next', cur + 1, cur === last);
    }

    table.off('draw.ad').on('draw.ad', function () {
      renderPager();
      syncSelectionUi();
    });

    $('#ad-search').off('input.ad').on('input.ad', function () {
      table.search(this.value).draw();
    });
    $('#dt-length').off('change.ad').on('change.ad', function () {
      table.page.len(+this.value).draw();
    });

    // ── Column visibility ─────────────────────────────────────────────
    var $colMenu = $('#ad-colvis-menu').empty();
    cfg.columns.forEach(function (c, i) {
      var id = 'ad-colvis-' + i;
      $colMenu.append(
        $('<div class="form-check mb-1"></div>').append(
          $('<input class="form-check-input" type="checkbox" checked>').attr('id', id).on('change', function () {
            table.column(i + 1).visible(this.checked);
          }),
          $('<label class="form-check-label"></label>').attr('for', id).text(c.label)
        )
      );
    });

    // ── Export ────────────────────────────────────────────────────────
    var $cols = $('#ad-export-cols').empty();
    cfg.columns.forEach(function (c, i) {
      var id = 'ad-expcol-' + i;
      $cols.append(
        $('<div class="col-6 col-md-4"></div>').append(
          $('<div class="form-check"></div>').append(
            $('<input class="form-check-input ad-expcol" type="checkbox" checked>').attr({ id: id, 'data-i': i }),
            $('<label class="form-check-label text-truncate d-block"></label>').attr('for', id).text(c.label)
          )
        )
      );
    });

    $('#ad-cols-all').off('click.ad').on('click.ad', function (e) { e.preventDefault(); $('.ad-expcol').prop('checked', true); });
    $('#ad-cols-none').off('click.ad').on('click.ad', function (e) { e.preventDefault(); $('.ad-expcol').prop('checked', false); });
    $('#ad-cols-visible').off('click.ad').on('click.ad', function (e) {
      e.preventDefault();
      $('.ad-expcol').each(function () { this.checked = table.column(+this.dataset.i + 1).visible(); });
    });

    function defaultFileName() {
      var d = new Date();
      var stamp = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
      return (cfg.title + ' ' + (cfg.company || 'All Companies') + ' ' + stamp).replace(/[\\\/:*?"<>|]+/g, '').replace(/\s+/g, '_');
    }

    $('#btn-export').off('click.ad').on('click.ad', function (e) {
      e.preventDefault();
      var filtered = filteredIndexes().length;
      $('.ad-count-selected').text(selected.size);
      $('.ad-count-filtered').text(filtered);
      $('.ad-count-all').text(cfg.rows.length);
      var $sel = $('input[name="ad_export_scope"][value="selected"]');
      $sel.prop('disabled', selected.size === 0);
      $('input[name="ad_export_scope"][value="' + (selected.size ? 'selected' : (filtered !== cfg.rows.length ? 'filtered' : 'all')) + '"]').prop('checked', true);
      $('#ad-export-filename').val(defaultFileName());
      $('#ad-export-error').addClass('d-none');
      bootstrap.Modal.getOrCreateInstance(document.getElementById('adExportModal')).show();
    });

    $('#ad-export-go').off('click.ad').on('click.ad', function () {
      var $err = $('#ad-export-error').addClass('d-none');
      var scope = $('input[name="ad_export_scope"]:checked').val();
      var colIdx = $('.ad-expcol:checked').map(function () { return +this.dataset.i; }).get();
      if (!colIdx.length) { $err.text('Select at least one column.').removeClass('d-none'); return; }

      var rowIdx;
      if (scope === 'selected') {
        // keep the table's current sort order
        rowIdx = table.rows({ order: 'applied' }).indexes().toArray().filter(function (i) { return selected.has(i); });
      } else if (scope === 'filtered') {
        rowIdx = filteredIndexes();
      } else {
        rowIdx = table.rows({ order: 'applied' }).indexes().toArray();
      }
      if (!rowIdx.length) { $err.text('There are no rows to export.').removeClass('d-none'); return; }
      if (typeof XLSX === 'undefined') { $err.text('Export library failed to load. Refresh the page and try again.').removeClass('d-none'); return; }

      var aoa = [colIdx.map(function (i) { return cfg.columns[i].label; })];
      rowIdx.forEach(function (r) {
        var row = cfg.rows[r];
        aoa.push(colIdx.map(function (i) { return row[i] === null || row[i] === undefined ? '' : row[i]; }));
      });

      var ws = XLSX.utils.aoa_to_sheet(aoa);
      ws['!cols'] = colIdx.map(function (i) {
        var max = cfg.columns[i].label.length;
        for (var k = 1; k < Math.min(aoa.length, 200); k++) {
          max = Math.max(max, String(aoa[k][colIdx.indexOf(i)]).length);
        }
        return { wch: Math.min(Math.max(max + 2, 8), 50) };
      });
      var wb = XLSX.utils.book_new();
      XLSX.utils.book_append_sheet(wb, ws, String(cfg.title).substring(0, 31) || 'Data');

      var format = $('#ad-export-format').val();
      var name = ($('#ad-export-filename').val() || defaultFileName()).trim().replace(/\.(xlsx|csv)$/i, '');
      XLSX.writeFile(wb, name + '.' + format, { bookType: format });
      bootstrap.Modal.getInstance(document.getElementById('adExportModal')).hide();
    });

    // ── Other toolbar buttons ─────────────────────────────────────────
    $('#btn-refresh').off('click').on('click', function (e) {
      e.preventDefault();
      if (opts.onRefresh) opts.onRefresh();
    });
    if (opts.onDeleteAll) {
      $('#btn-delete-all').off('click').on('click', function (e) {
        e.preventDefault();
        opts.onDeleteAll();
      });
    }

    renderPager();
    syncSelectionUi();
    return table;
  };
})(jQuery);
