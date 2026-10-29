<div class="assignment-ledger"><table class="table mb-0"><thead><tr>
<?php foreach($display_columns as $column):?><th><?=shared_h($base_columns[$column]??$custom_by_key[$column]['label'])?></th><?php endforeach;?></tr></thead><tbody>
<?php foreach($stock as $unit):
    $ready=$unit['details_status']==='completed'&&$unit['purbani_serial_number']&&$unit['prd_serial_number'];
    $destination=requisition_shared_destination($unit['required_for']);
?>
<tr data-destination="<?=shared_h(json_encode($destination))?>">
<?php foreach($display_columns as $column):?><td>
<?php switch($column): case 'select': ?>
<input type="checkbox" name="stock_ids[]" value="<?=(int)$unit['id']?>" aria-label="Select <?=shared_h($unit['product_name'].' '.$unit['purbani_serial_number'])?>" <?=$ready?'':'disabled'?>>
<?php break;case 'product':?><strong><?=shared_h($unit['product_name'])?></strong><br><small><?=shared_h($unit['brand_model'])?></small>
<?php break;case 'category':echo shared_h($unit['category']);break;case 'target':echo shared_h(requisition_shared_target_label($unit['required_for']));break;case 'tag':echo shared_h($unit['purbani_serial_number']);break;case 'hardware':echo shared_h($unit['prd_serial_number']);break;case 'requisition':echo shared_h($unit['requisition_id']);break;case 'details':echo $ready?'Ready':'Complete pending details first';break;default:$definition=$custom_by_key[$column];?>
<input class="form-control form-control-sm assignment-custom-value" type="<?=shared_h($definition['data_type'])?>" <?=$definition['data_type']==='number'?'step="any"':''?> name="custom_values[<?=(int)$unit['id']?>][<?=shared_h($column)?>]" aria-label="<?=shared_h($definition['label'].' for '.$unit['product_name'])?>" <?=$ready?'':'disabled'?>>
<?php endswitch;?></td><?php endforeach;?></tr><?php endforeach;?>
<?php if(!$stock):?><tr><td colspan="<?=count($display_columns)?>">No department / office stock is available for this company.</td></tr><?php endif;?>
</tbody></table></div>
