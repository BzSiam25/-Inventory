<?php
/**
 * partials/edit_table.php
 * Modern read-only edit table + edit modal + pagination for category pages.
 *
 * Expected variables (set by the calling page):
 *   $EDIT_COLUMNS : ordered list: ['label'=>'...', 'key'=>'...', 'type'=>'ro'|'text'|'number'|'date'|'textarea']
 *                   'ro'  -> read-only (shown in table, posted as hidden input unchanged)
 *   $EDIT_HW      : bool  -> include H/W replacement history editor fields
 *   $EDIT_COMPACT_ACTIONS : bool -> show three labeled actions without a repeated asset tag
 *   $items, $company_code, $category, $table_name, $total_items, $search,
 *   $page, $total_pages   : provided by surrounding edit block
 */
if (empty($EDIT_COLUMNS)) {
  return;
}
require_once __DIR__ . '/../asset_column_labels.php';
$EDIT_ACTIONS_FIRST = $EDIT_ACTIONS_FIRST ?? true;
$EDIT_PREMIUM = $EDIT_PREMIUM ?? true;
$compactActions = !empty($EDIT_COMPACT_ACTIONS);
$edit_page = basename($_SERVER['PHP_SELF'] ?? '');
$edit_cc   = get_custom_columns($pdo, $table_name, $company_code);
$columnLabels = $pdo ? asset_column_labels($pdo, $table_name, $company_code) : [];
$edit_ro_keys = [];
foreach ($EDIT_COLUMNS as $_ec) {
  if (($_ec['type'] ?? 'text') === 'ro') { $edit_ro_keys[] = $_ec['key']; }
}
?>

<?php include __DIR__.'/edit_workspace_header.php'; ?>
<!-- Search / Toolbar -->
<div class="search-container search-container-modern">
  <form class="search-form d-flex align-items-center" action="<?= htmlspecialchars($edit_page) ?>" method="GET" style="margin-bottom: 0;">
    <i class="fa fa-search search-prefix" aria-hidden="true"></i>
    <input type="search" class="form-control form-control-sm" aria-label="Search asset records" placeholder="Search by asset tag, serial or usage" name="search" value="<?= htmlspecialchars($search ?? '') ?>" required>
    <input type="hidden" name="action" value="edit">
    <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
    <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
    <button type="submit" class="btn btn-sm btn-primary d-flex align-items-center"><i class="fa fa-search me-1"></i> Search</button>
  </form>
  <?php if (!empty($search)): ?>
    <a href="?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" class="btn btn-sm btn-outline-secondary clear-search">
      <i class="fa fa-times"></i> Clear
    </a>
  <?php endif; ?>
  <span class="total-pill"><?= number_format((int)$total_items) ?> records</span>
  <?php if ($total_items > 0): ?>
    <button type="button" class="btn btn-sm btn-danger" onclick="confirmDeleteAll()"><i class="fa fa-trash-alt"></i> Delete All</button>
  <?php endif; ?>
  <?php if (($action ?? 'edit') === 'edit'): ?>
    <?php
    $renameColumns = $EDIT_COLUMNS;
    $renameCustomColumns = $edit_cc;
    include __DIR__ . '/rename_asset_column.php';
    ?>
  <?php endif; ?>
  <?php if (!empty($edit_cc)): ?>
    <button type="button" class="btn btn-sm btn-outline-warning" onclick="document.getElementById('ccDropModal').style.display='flex';">
      <i class="fa fa-minus"></i> Delete Column
    </button>
  <?php endif; ?>
</div>

<?php if (!empty($edit_cc)): ?>
<div id="ccDropModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9999; align-items:center; justify-content:center;">
  <div style="background:#fff; border-radius:10px; padding:24px; width:min(420px, 92vw); box-shadow:0 10px 30px rgba(0,0,0,.2);">
    <h5 style="margin-bottom:16px; color:#b45309;">Delete Custom Column</h5>
    <p style="color:#6b7280; font-size:0.9rem;">Select a column to permanently remove it (data will be lost).</p>
    <form method="POST" action="<?= htmlspecialchars($edit_page) ?>?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" onsubmit="return confirm('Are you sure you want to delete this column permanently?');">
      <input type="hidden" name="cc_action" value="drop_column">
      <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
      <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
      <div class="mb-3">
        <label class="form-label">Column</label>
        <select name="cc_column" class="form-select" required>
          <?php foreach ($edit_cc as $cce): ?>
            <option value="<?= htmlspecialchars($cce['column_name']) ?>"><?= htmlspecialchars($cce['label']) ?> (<?= htmlspecialchars($cce['column_name']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-secondary" onclick="document.getElementById('ccDropModal').style.display='none';">Cancel</button>
        <button type="submit" class="btn btn-warning">Delete Column</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Table Card Section -->
<div class="edit-table-container view-table-container" role="region" aria-label="<?= htmlspecialchars($category) ?> records. Scroll horizontally to view more columns." tabindex="0">
  <table class="edit-table table table-hover<?= $compactActions ? ' edit-actions-inline' : '' ?>" id="categoryEditTable">
    <thead>
      <tr>
        <?php if(!empty($EDIT_ACTIONS_FIRST)):?><th class="actions-column" scope="col">Action</th><?php endif;?>
        <?php foreach ($EDIT_COLUMNS as $ed): ?>
          <th scope="col"><?= asset_column_label_html($columnLabels, $ed['key'], $ed['label']) ?></th>
        <?php endforeach; ?>
        <?= render_custom_view_th($pdo, $table_name, $company_code, $columnLabels) ?>
        <?php if(empty($EDIT_ACTIONS_FIRST)):?><th class="actions-column">Actions</th><?php endif;?>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($items as $item):
        $actionTag = htmlspecialchars(json_encode((string)($item['purbani_serial_number'] ?? ''), JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8');
        ob_start();
      ?>
          <td class="actions-column">
            <div class="button-group">
              <button type="button" class="btn btn-outline-primary btn-sm <?= $compactActions ? 'asset-action-button' : 'pill-btn' ?>" title="Edit" onclick='openEditModal(<?= json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                <i class="fa fa-edit" aria-hidden="true"></i> <span>Edit</span>
              </button>
              <button type="button" class="btn btn-outline-danger btn-sm <?= $compactActions ? 'asset-action-button' : 'icon-btn' ?>" title="Delete" aria-label="Delete asset" onclick="confirmDelete(<?= $actionTag ?>)">
                <i class="fa fa-trash-alt" aria-hidden="true"></i><?php if ($compactActions): ?> <span>Delete</span><?php endif; ?>
              </button>
              <button type="button" class="btn btn-outline-warning btn-sm <?= $compactActions ? 'asset-action-button' : 'icon-btn' ?>" title="Scrap" aria-label="Scrap asset" onclick="confirmScrap(<?= $actionTag ?>)">
                <i class="fa fa-ban" aria-hidden="true"></i><?php if ($compactActions): ?> <span>Scrap</span><?php endif; ?>
              </button>
            </div>
            <?php if (!$compactActions && !empty($EDIT_PREMIUM) && !empty($EDIT_ACTIONS_FIRST) && !empty($item['purbani_serial_number'])): ?>
              <span class="edit-action-tag"><?= htmlspecialchars($item['purbani_serial_number']) ?></span>
            <?php endif; ?>
          </td>
      <?php $edit_actions_html=ob_get_clean(); ?>
        <tr>
          <?php if(!empty($EDIT_ACTIONS_FIRST))echo $edit_actions_html;?>
          <?php foreach ($EDIT_COLUMNS as $ec): ?>
            <?php
              $key = $ec['key'];
              $typ = $ec['type'] ?? 'text';
              $val = $item[$key] ?? '';
              if ($key === 'purchase_condition') {
                $u_code = strtoupper(trim($item['unique_code'] ?? ''));
                if ($u_code === 'RFLP' || stripos($val, 'rf') !== false) {
                  $val = 'RF Laptop';
                } elseif (empty($val)) {
                  if (stripos($item['brand_model'] ?? '', 'RF') !== false) {
                    $val = 'RF Laptop';
                  } else {
                    $val = 'New Laptop';
                  }
                }
              }
              if ($key === 'purchased_for_user_designation' && empty($val) && !empty($item['purchased_for_user_id']) && function_exists('get_employee_designation_by_id')) {
                $val = get_employee_designation_by_id($pdo ?? null, $item['purchased_for_user_id']);
              }
              if ($key === 'existing_user_designation' && empty($val) && !empty($item['existing_user_id']) && function_exists('get_employee_designation_by_id')) {
                $val = get_employee_designation_by_id($pdo ?? null, $item['existing_user_id']);
              }
            ?>
            <?php if ($typ === 'date'): ?>
              <td><?= fmt_date($val) ?></td>
            <?php elseif ($key === 'purbani_serial_number'): ?>
              <td><span class="badge-serial"><?= htmlspecialchars($val) ?></span></td>
            <?php elseif ($key === 'present_condition'): ?>
              <td><span class="condition-badge"><?= htmlspecialchars($val) ?></span></td>
            <?php elseif ($key === 'comments'): ?>
              <td class="comments-cell"><?= trim((string)$val) !== '' ? htmlspecialchars($val) : '—' ?></td>
            <?php elseif ($key === 'h_w_replace_history'): ?>
              <td><button class="btn btn-link btn-sm edit-hist-link" type="button" data-bs-toggle="modal" data-bs-target="#editHistModal" data-history="<?= htmlspecialchars(str_replace("\n", '<br>', $val)) ?>"><i class="fa-regular fa-clock me-1"></i>View</button></td>
            <?php else: ?>
              <td><?= htmlspecialchars($val) ?></td>
            <?php endif; ?>
          <?php endforeach; ?>
          <?php foreach ($edit_cc as $cc_td): ?>
            <td><?= htmlspecialchars($item[$cc_td['column_name']] ?? '') ?></td>
          <?php endforeach; ?>
          <?php if(empty($EDIT_ACTIONS_FIRST))echo $edit_actions_html;?>
        </tr>
      <?php endforeach; ?>
      <?php if(empty($items)&&!empty($EDIT_PREMIUM)):?><tr><td class="asset-edit-empty" colspan="<?=count($EDIT_COLUMNS)+count($edit_cc)+1?>"><i class="fas fa-box-open" aria-hidden="true"></i><strong>No records found</strong><span>Try another search or add a device to this category.</span></td></tr><?php endif;?>
    </tbody>
  </table>
</div>

<!-- Edit Item Modal -->
<div class="modal fade" id="editItemModal" tabindex="-1" aria-labelledby="editItemModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header edit-modal-header">
        <h5 class="modal-title"><i class="fa fa-edit me-1"></i> Edit <?= htmlspecialchars(ucfirst($category)) ?> Asset</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form id="editItemForm" action="<?= htmlspecialchars($edit_page) ?>?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" method="POST">
        <?php foreach ($edit_ro_keys as $_rk): ?>
          <input type="hidden" name="<?= htmlspecialchars($_rk) ?>" id="edit_<?= htmlspecialchars($_rk) ?>">
        <?php endforeach; ?>
        <div class="modal-body">
          <h6 class="section-title"><i class="fa-regular fa-file-lines me-2"></i>Asset Details</h6>
          <div class="row g-3 mb-2">
            <?php foreach ($EDIT_COLUMNS as $ec):
              if ($ec['type'] === 'ro' || $ec['key'] === 'h_w_replace_history') continue;
              $key = $ec['key'];
              $typ = $ec['type'];
              $fid = 'edit_' . $key;
            ?>
              <div class="<?= $key === 'comments' ? 'col-12' : 'col-md-4' ?>">
                <label class="form-label" for="<?= htmlspecialchars($fid) ?>"><?= asset_column_label_html($columnLabels, $key, $ec['label']) ?></label>
                <?php if ($typ === 'date'): ?>
                  <input type="date" class="form-control" name="<?= htmlspecialchars($key) ?>" id="<?= htmlspecialchars($fid) ?>">
                <?php elseif ($typ === 'textarea'): ?>
                  <textarea class="form-control" name="<?= htmlspecialchars($key) ?>" id="<?= htmlspecialchars($fid) ?>" rows="<?= $key === 'comments' ? 4 : 2 ?>"></textarea>
                <?php elseif ($typ === 'select'): ?>
                  <select class="form-select" name="<?= htmlspecialchars($key) ?>" id="<?= htmlspecialchars($fid) ?>">
                    <?php foreach (($ec['options'] ?? []) as $opt): ?>
                      <option value="<?= htmlspecialchars($opt) ?>"><?= htmlspecialchars($opt) ?></option>
                    <?php endforeach; ?>
                  </select>
                <?php else: ?>
                  <input type="<?= ($typ === 'number') ? 'number' : 'text' ?>" class="form-control" name="<?= htmlspecialchars($key) ?>" id="<?= htmlspecialchars($fid) ?>">
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>

          <?php if (!empty($edit_cc)): ?>
          <h6 class="section-title mt-3"><i class="fa-solid fa-diagram-project me-2"></i>Custom Fields</h6>
          <div class="row g-3 mb-2">
            <?php foreach ($edit_cc as $ccf): ?>
              <?php $cType = $ccf['data_type']; ?>
              <div class="col-md-4">
                <label class="form-label"><?= asset_column_label_html($columnLabels, $ccf['column_name'], $ccf['label']) ?></label>
                <?php if ($cType === 'date'): ?>
                  <input type="date" class="form-control" name="<?= htmlspecialchars($ccf['column_name']) ?>" id="edit_custom_<?= htmlspecialchars($ccf['column_name']) ?>">
                <?php elseif ($cType === 'number'): ?>
                  <input type="number" class="form-control" name="<?= htmlspecialchars($ccf['column_name']) ?>" id="edit_custom_<?= htmlspecialchars($ccf['column_name']) ?>">
                <?php else: ?>
                  <input type="text" class="form-control" name="<?= htmlspecialchars($ccf['column_name']) ?>" id="edit_custom_<?= htmlspecialchars($ccf['column_name']) ?>">
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>

          <?php if (!empty($EDIT_HW)): ?>
          <h6 class="section-title mt-3"><i class="fa-solid fa-toolbox me-2"></i>Hardware / Replacement History</h6>
          <div class="row g-3 mb-2">
            <div class="col-md-7">
              <label class="form-label">Replace existing last entry (DD-MM-YYYY - note)</label>
              <textarea class="form-control" name="editable_hw_entry" id="edit_editable_hw_entry" rows="2"></textarea>
              <input type="hidden" name="existing_hw_history" id="edit_existing_hw_history">
              <input type="hidden" name="last_entry_date" id="edit_last_entry_date">
            </div>
            <div class="col-md-5">
              <label class="form-label">Add new H/W note (appended with today's date)</label>
              <input type="text" class="form-control" name="h_w_replace_history" id="edit_h_w_replace_history" placeholder="e.g. Replaced fan & cleaned ports">
            </div>
          </div>
          <?php endif; ?>

          <div class="row g-3 mt-1">
            <div class="col-12 text-muted small">
              <i class="fa-solid fa-circle-info me-1"></i>
              Company / Unique / Serial / Purbani Serial / PRD Serial cannot be changed.
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1"></i> Save Changes</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php if (!empty($EDIT_HW)): ?>
<!-- HW History Viewer Modal -->
<div class="modal fade" id="editHistModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header edit-modal-header">
        <h5 class="modal-title"><i class="fa-solid fa-toolbox me-1"></i> Hardware / Replacement History</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="editHistBody" style="white-space: pre-wrap; font-size: 0.85rem; color: #334155; max-height: 60vh; overflow-y:auto;"></div>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Pagination Controls -->
<nav aria-label="Page navigation">
<ul class="pagination justify-content-center">
  <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
    <a class="page-link" href="?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>" aria-label="Previous">
      <span aria-hidden="true">&laquo;</span>
    </a>
  </li>
  <?php
  $visible_pages = 3;
  $start = max(1, $page - 1);
  $end = min($total_pages, $start + $visible_pages - 1);
  if ($start > 1) {
    echo '<li class="page-item"><a class="page-link" href="?action=edit&company=' . urlencode($company_code) . '&category=' . urlencode($category) . '&page=1&search=' . urlencode($search) . '">1</a></li>';
    if ($start > 2) {
      echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
    }
  }
  for ($i = $start; $i <= $end; $i++): ?>
    <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
      <a class="page-link" href="?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $i ?>&search=<?= urlencode($search) ?>"><?= $i ?></a>
    </li>
  <?php endfor;
  if ($end < $total_pages) {
    if ($end < $total_pages - 1) {
      echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
    }
    echo '<li class="page-item"><a class="page-link" href="?action=edit&company=' . urlencode($company_code) . '&category=' . urlencode($category) . '&page=' . $total_pages . '&search=' . urlencode($search) . '">' . $total_pages . '</a></li>';
  }
  ?>
  <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
    <a class="page-link" href="?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>" aria-label="Next">
      <span aria-hidden="true">&raquo;</span>
    </a>
  </li>
</ul>
</nav>

<script>
  var EDIT_FIELDS = {
<?php foreach ($EDIT_COLUMNS as $ec):
  if ($ec['type'] === 'ro' || $ec['key'] === 'h_w_replace_history') continue;
?>    'edit_<?= htmlspecialchars($ec['key']) ?>': {
      key: '<?= addslashes($ec['key']) ?>',
      type: '<?= htmlspecialchars($ec['type']) ?>'
    },
<?php endforeach; ?>
<?php foreach ($edit_cc as $ccf): ?>
    'edit_custom_<?= htmlspecialchars($ccf['column_name']) ?>': {
      key: '<?= addslashes($ccf['column_name']) ?>',
      type: '<?= htmlspecialchars($ccf['data_type']) ?>'
    },
<?php endforeach; ?>
    'edit_existing_hw_history': { key: 'h_w_replace_history', type: 'ro' },
    'edit_last_entry_date':    { key: 'last_entry_date', type: 'ro' }
  };

  function acmeFmtDateVal(v) {
    if (!v) return '';
    var m = String(v).match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (m) return m[1] + '-' + m[2] + '-' + m[3];
    var d = new Date(v);
    if (isNaN(d)) return '';
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  }

  function hwLastLine(history) {
    var lines = (history || '').split(/\r\n|\n|\r/);
    var lastRaw = lines.length ? lines[lines.length - 1].trim() : '';
    var m = lastRaw.match(/^(\d{2})-(\d{2})-(\d{4}) - (.*)$/);
    if (m) return { editable: m[0], last: m[1] + '-' + m[2] + '-' + m[3] };
    return { editable: '', last: '' };
  }

  function openEditModal(item) {
<?php foreach ($edit_ro_keys as $_rk): ?>
    {
      var el = document.getElementById('edit_<?= htmlspecialchars($_rk) ?>');
      if (el) el.value = (item['<?= addslashes($_rk) ?>'] !== undefined && item['<?= addslashes($_rk) ?>'] !== null) ? item['<?= addslashes($_rk) ?>'] : '';
    }
<?php endforeach; ?>
    for (var id in EDIT_FIELDS) {
      if (['edit_existing_hw_history','edit_last_entry_date'].indexOf(id) !== -1) continue;
      var spec = EDIT_FIELDS[id];
      var el = document.getElementById(id);
      if (!el) continue;
      var raw = (item[spec.key] !== undefined && item[spec.key] !== null) ? item[spec.key] : '';
      if (el.type === 'date') { el.value = acmeFmtDateVal(raw); }
      else { el.value = raw; }
    }
<?php if (!empty($EDIT_HW)): ?>
    var hwRaw = (item['h_w_replace_history'] !== undefined) ? item['h_w_replace_history'] : '';
    document.getElementById('edit_existing_hw_history').value = hwRaw;
    var lastLine = hwLastLine(hwRaw);
    document.getElementById('edit_editable_hw_entry').value = lastLine.editable;
    document.getElementById('edit_last_entry_date').value = lastLine.last;
    document.getElementById('edit_h_w_replace_history').value = '';
<?php endif; ?>
    var modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('editItemModal'));
    modal.show();
  }
</script>
