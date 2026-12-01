<?php if(!empty($EDIT_PREMIUM)): ?>
<link rel="stylesheet" href="css/asset_edit_workspace.css?v=<?= filemtime(__DIR__ . '/../css/asset_edit_workspace.css') ?>">
<script>document.body.classList.add('asset-edit-workspace');</script>
<header class="asset-edit-heading"><div><span class="asset-edit-eyebrow">EDIT INVENTORY</span><h1><?=htmlspecialchars(ucwords(str_replace(['_','-'],' ',$category)))?></h1><p>Review device records. Choose Edit to update an item.</p></div><span class="asset-edit-office"><i class="fas fa-building" aria-hidden="true"></i> <?=htmlspecialchars($company_code)?></span></header>
<?php endif; ?>
