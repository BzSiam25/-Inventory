<?php
$renameFields = array_column($renameColumns, 'label', 'key');
foreach ($renameCustomColumns as $column) {
    $renameFields[$column['column_name']] = $column['label'];
}
$_SESSION['asset_column_label_csrf'] ??= bin2hex(random_bytes(32));
$renameNotice = $_SESSION['asset_column_label_notice'] ?? null;
unset($_SESSION['asset_column_label_notice']);
?>
<button type="button" class="btn btn-sm btn-outline-primary"
        onclick="document.getElementById('renameAssetColumn').showModal()">
  <i class="fa fa-pen" aria-hidden="true"></i> Rename Column
</button>
<dialog id="renameAssetColumn" class="border rounded-3 shadow p-4" style="width:min(420px, calc(100% - 2rem));"
        aria-labelledby="renameAssetColumnTitle">
  <h5 id="renameAssetColumnTitle" class="mb-3">Rename Column</h5>
  <form method="post">
    <input type="hidden" name="rename_asset_column" value="1">
    <input type="hidden" name="column_csrf" value="<?= htmlspecialchars($_SESSION['asset_column_label_csrf']) ?>">
    <label class="form-label" for="renameColumnKey">Column</label>
    <select class="form-select mb-3" id="renameColumnKey" name="column_key" required
            onchange="this.form.elements.column_label.value = this.selectedOptions[0].dataset.label || ''">
      <option value="">Select a column</option>
      <?php foreach ($renameFields as $key => $label): ?>
        <?php $current = asset_column_label_html($columnLabels, $key, $label); ?>
        <option value="<?= htmlspecialchars($key) ?>" data-label="<?= $current ?>"><?= $current ?></option>
      <?php endforeach; ?>
    </select>
    <label class="form-label" for="renameColumnLabel">New column name</label>
    <input class="form-control mb-3" id="renameColumnLabel" name="column_label" maxlength="150" required>
    <div class="d-flex justify-content-end gap-2">
      <button type="button" class="btn btn-sm btn-outline-secondary"
              onclick="document.getElementById('renameAssetColumn').close()">Cancel</button>
      <button type="submit" class="btn btn-sm btn-primary">Save name</button>
    </div>
  </form>
</dialog>
<?php if ($renameNotice): ?>
  <span class="text-<?= htmlspecialchars($renameNotice[0]) ?>" role="status"><?= htmlspecialchars($renameNotice[1]) ?></span>
<?php endif; ?>
