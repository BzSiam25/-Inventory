<?php
$columnCategories = asset_entry_column_categories($pdo);
$currentColumnCategory = get_table_for_category($pdo, $js_category);
$columnOffices = get_factory_names();
$_SESSION['asset_entry_columns_csrf'] ??= bin2hex(random_bytes(32));
foreach (['add' => 'Add Column', 'delete' => 'Delete Column'] as $mode => $title):
    $adding = $mode === 'add';
    $prefix = $adding ? 'addColumn' : 'deleteColumn';
?>
<?php if ($adding): ?>
<div id="ccAddModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center">
  <div style="background:#fff;border-radius:10px;padding:24px;width:min(420px,92vw)">
    <h5>Add Column</h5>
<?php else: ?>
<dialog id="deleteColumnDialog" class="entry-column-dialog" aria-labelledby="deleteColumnTitle">
    <h2 id="deleteColumnTitle">Delete Column</h2>
    <p>Hide eligible fields from Add Asset. Saved data stays available.</p>
<?php endif; ?>
    <form method="post" action="<?= htmlspecialchars($entry_url) ?>">
      <input type="hidden" name="cc_csrf" value="<?= htmlspecialchars($_SESSION['asset_entry_columns_csrf']) ?>">
      <input type="hidden" name="company" value="<?= htmlspecialchars($js_company_code) ?>">
      <input type="hidden" name="category" value="<?= htmlspecialchars($js_category) ?>">
      <?php if ($adding): ?>
      <input type="hidden" name="cc_action" value="add_column">
      <div class="mb-3">
        <label class="form-label" for="customColumnName">Column name</label>
        <input type="text" id="customColumnName" name="cc_label" class="form-control" maxlength="150" required>
      </div>
      <div class="mb-3">
        <label class="form-label" for="customColumnType">Data type</label>
        <select id="customColumnType" name="cc_type" class="form-select">
          <option value="text">Text</option><option value="number">Number</option><option value="date">Date</option>
        </select>
      </div>
      <div class="mb-3">
        <label class="form-label" for="customColumnRequired">Field requirement</label>
        <select id="customColumnRequired" name="cc_required" class="form-select">
          <option value="1">Required</option>
          <option value="0">Optional</option>
        </select>
      </div>
      <?php else: ?>
      <div class="mb-3">
        <label class="form-label" for="deleteColumnAction">Action</label>
        <select id="deleteColumnAction" name="cc_action" class="form-select">
          <option value="drop_column">Remove from Add Asset</option>
          <option value="restore_column">Restore to Add Asset</option>
        </select>
      </div>
      <?php endif; ?>
      <div class="mb-3">
        <label class="form-label" for="<?= $prefix ?>Product">Product category</label>
        <select class="form-select" name="cc_category_scope" id="<?= $prefix ?>Product" required>
          <option value="*">All Products</option>
          <?php foreach ($columnCategories as $table => $option): ?>
            <option value="<?= htmlspecialchars($table) ?>" <?= $table === $currentColumnCategory ? 'selected' : '' ?>><?= htmlspecialchars($option['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="mb-3">
        <label class="form-label" for="<?= $prefix ?>Office">Office</label>
        <select class="form-select" name="cc_office_scope" id="<?= $prefix ?>Office" required>
          <option value="*">All Offices</option>
          <?php foreach ($columnOffices as $code => $name): ?>
            <option value="<?= htmlspecialchars($code) ?>" <?= $code === $js_company_code ? 'selected' : '' ?>><?= htmlspecialchars("$code — $name") ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php if (!$adding): ?>
      <div class="mb-3">
        <label class="form-label" for="deleteColumnField">Column</label>
        <select id="deleteColumnField" name="cc_column" class="form-select" required disabled></select>
        <small id="deleteColumnStatus" role="status"></small>
      </div>
      <?php endif; ?>
      <div class="d-flex justify-content-end gap-2">
        <button type="button" class="btn btn-outline-secondary" onclick="<?= $adding ? "document.getElementById('ccAddModal').style.display='none'" : "this.closest('dialog').close()" ?>">Cancel</button>
        <button type="submit" class="btn btn-<?= $adding ? 'primary' : 'danger' ?>" <?= $adding ? '' : 'disabled' ?>><?= $title ?></button>
      </div>
    </form>
<?php if ($adding): ?>
  </div>
</div>
<?php else: ?>
</dialog>
<?php endif; ?>
<?php endforeach; ?>
