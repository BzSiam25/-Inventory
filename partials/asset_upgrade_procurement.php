<dl class="upgrade-details">
    <?php foreach ([
        'Component' => $details['name'] ?? '', 'Stock specification' => $details['stock_specification'] ?? '',
        'Model' => $details['model'] ?? '', 'Component serial' => $details['serial'] ?? '',
        'Original requisition' => $details['requisition_id'] ?? 'Original requisition not recorded',
        'Requisition item' => $details['requisition']['item_name'] ?? '', 'Requisition date' => $details['requisition']['req_date'] ?? '',
        'Requested by' => $details['requisition']['requested_by'] ?? '', 'Requisition department' => $details['requisition']['dept'] ?? '',
        'Purpose' => $details['requisition']['purpose_reason'] ?? '', 'Specification ordered' => $details['requisition']['specification'] ?? '',
        'Original receipt' => $details['original_stock_in_id'] ?? '', 'Received on' => $details['received_date'] ?? '',
        'Vendor' => $details['vendor'] ?? '', 'Invoice number' => $details['invoice_no'] ?? '',
        'Invoice date' => $details['invoice_date'] ?? '', 'Stock unit price' => isset($details['unit_price']) ? '৳ ' . $details['unit_price'] : '',
    ] as $label => $value): ?>
    <?php if ($value !== '' && $value !== null): ?><div><dt><?= $h($label) ?></dt><dd><?= $h($value) ?></dd></div><?php endif; ?>
    <?php endforeach; ?>
</dl>
<?php if (!empty($details['documents'])): ?>
<ul class="upgrade-documents">
    <?php foreach ($details['documents'] as $document): ?>
    <li><a href="<?= $h($document['url']) ?>" target="_blank" rel="noopener"><?= $h($document['name']) ?></a> <small><?= $h($document['scope']) ?></small></li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
