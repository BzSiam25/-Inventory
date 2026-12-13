<?php

function purchase_history_ledger_sql(PDO $pdo): string
{
    // Check optional legacy column on stock_in so fresh schemas without returned_asset_id work cleanly
    $stock_in_has_returned_col = false;
    $stock_in_has_req_item_col = false;
    $stock_in_has_receipt_col = false;
    try {
        $si_cols = $pdo->query("SHOW COLUMNS FROM stock_in")->fetchAll(PDO::FETCH_COLUMN);
        $stock_in_has_returned_col = in_array('returned_asset_id', $si_cols, true);
        $stock_in_has_req_item_col = in_array('requisition_item_id', $si_cols, true);
        $stock_in_has_receipt_col = in_array('vendor_receipt_id', $si_cols, true);
    } catch (Exception $e) {}
    $stock_in_return_cond = $stock_in_has_returned_col
        ? " AND (COALESCE(s.returned_asset_id,0)=0 OR NOT EXISTS (SELECT 1 FROM assets returned_asset WHERE returned_asset.id=s.returned_asset_id AND returned_asset.delete_flag=0))"
        : "";

    // Live requisition resolution: follow the current requisition item / vendor receipt links first,
    // then the stock-in record, then the snapshot saved on the asset. Aliases map renumbered requisitions.
    $req_item_sql = fn(string $id) => "(SELECT NULLIF(ri.requisition_id,'') COLLATE utf8mb4_unicode_ci FROM requisition_items ri WHERE ri.id=$id LIMIT 1)";
    $req_receipt_sql = fn(string $id) => "(SELECT NULLIF(rr.requisition_id,'') COLLATE utf8mb4_unicode_ci FROM requisition_vendor_receipts rr WHERE rr.id=$id LIMIT 1)";
    $asset_json_id = fn(string $key) => "CAST(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.$key')) AS UNSIGNED)";
    $asset_req_sql = 'COALESCE('.implode(',', array_filter([
        $req_item_sql($asset_json_id('requisition_item_id')),
        $stock_in_has_req_item_col ? $req_item_sql('ps.requisition_item_id') : null,
        $req_receipt_sql($asset_json_id('purchase_receipt_id')),
        $stock_in_has_receipt_col ? $req_receipt_sql('ps.vendor_receipt_id') : null,
        "NULLIF(ps.requisition_id,'')",
        "NULLIF(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.requisition_id')),'')",
        "''",
    ])).')';
    $stock_req_sql = 'COALESCE('.implode(',', array_filter([
        $stock_in_has_req_item_col ? $req_item_sql('s.requisition_item_id') : null,
        $stock_in_has_receipt_col ? $req_receipt_sql('s.vendor_receipt_id') : null,
        "NULLIF(s.requisition_id,'')",
        "''",
    ])).')';

    // Unified Raw Query Block
    return "
      SELECT ru.*, COALESCE(NULLIF(ral.new_id,''), ru.requisition_ref) COLLATE utf8mb4_unicode_ci AS requisition_id FROM (
        SELECT
            ('asset') COLLATE utf8mb4_unicode_ci AS src_type,a.id AS raw_id,
            COALESCE(NULLIF(a.purchase_date,'0000-00-00'),ps.sr_date,vr.received_date) AS purchase_date,
            (a.item_name) COLLATE utf8mb4_unicode_ci AS product_name,
            a.brand_model COLLATE utf8mb4_unicode_ci AS brand_model,
            (COALESCE(c.name,a.item_name,'General')) COLLATE utf8mb4_unicode_ci AS category_name,
            a.company_code COLLATE utf8mb4_unicode_ci AS company_code,
            (COALESCE(NULLIF(ps.challan_no,''),vr.invoice_no,'')) COLLATE utf8mb4_unicode_ci AS challan_no,
            (COALESCE(NULLIF(a.purchase_from,''),ps.purchase_from,vr.vendor_name,'')) COLLATE utf8mb4_unicode_ci AS purchase_from,
            1 AS quantity,
            COALESCE(NULLIF(a.unit_price,0),NULLIF(ps.unit_price,0),vr.unit_price,0) AS unit_price,
            COALESCE(NULLIF(a.unit_price,0),NULLIF(ps.unit_price,0),vr.unit_price,0) AS total_cost,
            (a.purbani_serial_number) COLLATE utf8mb4_unicode_ci AS asset_tag,
            (a.prd_serial_number) COLLATE utf8mb4_unicode_ci AS serial_no,
            a.warranty_period COLLATE utf8mb4_unicode_ci AS warranty_period,
            a.present_condition COLLATE utf8mb4_unicode_ci AS present_condition,
            a.comments COLLATE utf8mb4_unicode_ci AS comments,
            (a.custom_fields) COLLATE utf8mb4_unicode_ci AS custom_data,
            (CONCAT_WS(' | ',a.unique_code,a.serial_no,a.emp_id,a.location,ps.requisition_id,vr.requisition_id)) COLLATE utf8mb4_unicode_ci AS search_metadata,
            ($asset_req_sql) COLLATE utf8mb4_unicode_ci AS requisition_ref,
            (SELECT COUNT(*) FROM stock_in_documents d WHERE d.stock_in_id=ps.id AND d.status='active') AS doc_count,
            ((SELECT GROUP_CONCAT(CONCAT(d.id,':',COALESCE(NULLIF(d.document_type,''),'Document'),':',COALESCE(NULLIF(d.original_file_name,''),d.stored_file_name,'Attachment')) SEPARATOR '||') FROM stock_in_documents d WHERE d.stock_in_id=ps.id AND d.status='active')) COLLATE utf8mb4_unicode_ci AS doc_list,
            CONVERT(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.purchase_documents') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS recovered_documents
        FROM assets a LEFT JOIN categories c ON c.id=a.category_id
        LEFT JOIN stock_in ps ON ps.id=(
            SELECT s2.id FROM stock_in s2 WHERE (s2.company_code COLLATE utf8mb4_unicode_ci=a.company_code COLLATE utf8mb4_unicode_ci OR s2.consignee_company COLLATE utf8mb4_unicode_ci=a.company_code COLLATE utf8mb4_unicode_ci) AND (
              s2.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.stock_in_id')) AS UNSIGNED)
              OR (NULLIF(a.purbani_serial_number,'') IS NOT NULL AND s2.purbani_serial_number COLLATE utf8mb4_unicode_ci=a.purbani_serial_number COLLATE utf8mb4_unicode_ci AND (NULLIF(a.prd_serial_number,'') IS NULL OR s2.prd_serial_number COLLATE utf8mb4_unicode_ci=a.prd_serial_number COLLATE utf8mb4_unicode_ci))
              OR (NULLIF(a.prd_serial_number,'') IS NOT NULL AND a.prd_serial_number NOT IN ('N/A','NA','0','-') AND s2.prd_serial_number COLLATE utf8mb4_unicode_ci=a.prd_serial_number COLLATE utf8mb4_unicode_ci)
            ) ORDER BY (s2.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.stock_in_id')) AS UNSIGNED)) DESC,s2.id DESC LIMIT 1
        )
        LEFT JOIN requisition_vendor_receipts vr ON vr.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(a.custom_fields),a.custom_fields,'{}'),'$.purchase_receipt_id')) AS UNSIGNED) AND vr.company_code COLLATE utf8mb4_unicode_ci=a.company_code COLLATE utf8mb4_unicode_ci
        WHERE a.delete_flag=0
        UNION ALL
        SELECT
            ('stock_in') COLLATE utf8mb4_unicode_ci AS src_type,s.id AS raw_id,s.sr_date AS purchase_date,
            (COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(s.catalog_snapshot,'$.name')),'null'),p.product_name,s.brand_model,'General Product')) COLLATE utf8mb4_unicode_ci AS product_name,
            s.brand_model COLLATE utf8mb4_unicode_ci AS brand_model,
            (COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(s.catalog_snapshot,'$.category')),'null'),p.category,'General')) COLLATE utf8mb4_unicode_ci AS category_name,
            (COALESCE(s.company_code,s.consignee_company,'HO')) COLLATE utf8mb4_unicode_ci AS company_code,
            s.challan_no COLLATE utf8mb4_unicode_ci AS challan_no,
            s.purchase_from COLLATE utf8mb4_unicode_ci AS purchase_from,s.quantity,
            COALESCE(NULLIF(s.unit_price,0),s.total_cost/NULLIF(s.quantity,0),0) AS unit_price,
            COALESCE(NULLIF(s.unit_price,0)*s.quantity,s.total_cost,0) AS total_cost,
            (COALESCE(NULLIF(s.purbani_serial_number,''),s.product_prd_serial_number,'')) COLLATE utf8mb4_unicode_ci AS asset_tag,
            (s.prd_serial_number) COLLATE utf8mb4_unicode_ci AS serial_no,
            (CONCAT_WS(' | ',NULLIF(s.replacement_warranty,''),NULLIF(s.service_warranty,''))) COLLATE utf8mb4_unicode_ci AS warranty_period,
            (s.present_status) COLLATE utf8mb4_unicode_ci AS present_condition,
            s.comments COLLATE utf8mb4_unicode_ci AS comments,
            (CONCAT_WS(' | ',s.specification,s.purchase_for_user,s.purchased_for_user_id,s.purchased_user_dept,s.purchased_user_designation,s.requisition_id,s.sl_no,s.unique_id)) COLLATE utf8mb4_unicode_ci AS custom_data,
            (CONCAT_WS(' | ',s.product_prd_serial_number,s.purbani_serial_number,s.prd_serial_number)) COLLATE utf8mb4_unicode_ci AS search_metadata,
            ($stock_req_sql) COLLATE utf8mb4_unicode_ci AS requisition_ref,
            (SELECT COUNT(*) FROM stock_in_documents d WHERE d.stock_in_id=s.id AND d.status='active') AS doc_count,
            ((SELECT GROUP_CONCAT(CONCAT(d.id,':',COALESCE(NULLIF(d.document_type,''),'Document'),':',COALESCE(NULLIF(d.original_file_name,''),d.stored_file_name,'Attachment')) SEPARATOR '||') FROM stock_in_documents d WHERE d.stock_in_id=s.id AND d.status='active')) COLLATE utf8mb4_unicode_ci AS doc_list,
            CONVERT(NULL USING utf8mb4) COLLATE utf8mb4_unicode_ci AS recovered_documents
        FROM stock_in s LEFT JOIN stock_catalog p ON p.id=s.product_id
        WHERE s.quantity>0{$stock_in_return_cond}
      ) ru LEFT JOIN requisition_number_aliases ral ON ral.old_id COLLATE utf8mb4_unicode_ci=ru.requisition_ref AND ru.requisition_ref<>''
        AND NOT EXISTS (SELECT 1 FROM product_requisition live_pr WHERE live_pr.requisition_id COLLATE utf8mb4_unicode_ci=ru.requisition_ref)
    ";
}
