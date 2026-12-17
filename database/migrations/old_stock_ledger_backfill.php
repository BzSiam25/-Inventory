<?php

require_once __DIR__ . '/../../old_stock_ledger_helper.php';

function migrate_old_stock_ledger(PDO $db): array
{
    $db->exec(file_get_contents(__DIR__ . '/old_stock_ledger.sql'));
    $db->beginTransaction();
    try {
        $assets = $db->query('SELECT id, company_code, category_id, custom_fields FROM assets')
            ->fetchAll(PDO::FETCH_UNIQUE | PDO::FETCH_ASSOC);
        $events = $db->query("SELECT id, transfer_date, from_company_code, emp_id, purbani_serial_number, internal_transfer_details,
            (SELECT id FROM categories WHERE slug=CONVERT(transfer_history.category USING utf8mb4) COLLATE utf8mb4_unicode_ci LIMIT 1) AS category_id
            FROM transfer_history WHERE JSON_VALID(internal_transfer_details)
            AND JSON_UNQUOTE(JSON_EXTRACT(internal_transfer_details,'$.event')) IN
                ('return_stock_return','it_clearance_return','return_stock_release','return_stock_reassign')
            ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        $cycles = [];
        $missingAssets = 0;
        foreach ($events as $history) {
            $event = json_decode($history['internal_transfer_details'], true, 512, JSON_THROW_ON_ERROR);
            $id = (int)($event['asset_id'] ?? 0);
            $categoryId = (int)($event['category_id'] ?? $history['category_id'] ?? $assets[$id]['category_id'] ?? 0);
            $company = trim((string)$history['from_company_code']);
            if (!$id || !$categoryId || $company === '') {
                ++$missingAssets;
                continue;
            }
            $cycle = max(1, (int)($event['cycle'] ?? 1));
            $key = "$id:$company:$cycle";
            $date = (string)(($event['handover_date'] ?? '') ?: substr($history['transfer_date'], 0, 10));
            if (!isset($cycles[$key])) {
                $cycles[$key] = ['asset' => $id, 'category' => $categoryId, 'company' => $company, 'operator' => null,
                    'details' => ['cycle' => $cycle, 'returned_from_company' => $company, 'device_name' => $event['item_name'] ?? null,
                        'asset_tag' => $history['purbani_serial_number']]];
            }
            $details = &$cycles[$key]['details'];
            $details['condition'] = $event['condition'] ?? null;
            $details['location'] = $event['location'] ?? null;
            if (in_array($event['event'], ['return_stock_return','it_clearance_return'], true)) {
                $details['returned_on'] = $date;
                $details['source_module'] = $event['source_module'] ?? 'internal_transfer';
                $details['note'] = $event['note'] ?? '';
                $details['previous_holder'] = $event['previous_holder'] ?? $event['from'] ?? [];
                $cycles[$key]['operator'] = (string)$history['emp_id'];
            }
            if ($event['event'] === 'return_stock_reassign') {
                $details['state'] = 'reassigned';
                $details['reassigned_on'] = $date;
                $details['assigned_to'] = $event['to'] ?? [];
                $details['previous_holder'] ??= $event['previous_holder'] ?? [];
                $event['handover_date'] = $date;
                $cycles[$key]['issue'] = [$event, (int)$history['id']];
            } else {
                $details['state'] = $details['condition'] === 'Working' ? 'available' : 'repair';
            }
            unset($details);
        }
        foreach ($assets as $id => $asset) {
            $current = (json_decode((string)$asset['custom_fields'], true) ?: [])['return_stock'] ?? [];
            if (!in_array($current['state'] ?? '', ['available','repair','reassigned','installed_component'], true)) continue;
            $company = trim((string)($current['returned_from_company'] ?? $asset['company_code']));
            if ($company === '') continue;
            $cycle = $current['cycle'] = max(1, (int)($current['cycle'] ?? 1));
            $key = "$id:$company:$cycle";
            $cycles[$key] ??= ['asset' => (int)$id, 'category' => (int)$asset['category_id'], 'company' => $company, 'operator' => null, 'details' => []];
            $cycles[$key]['details'] = array_replace($cycles[$key]['details'], $current);
        }
        $inserted = $issued = 0;
        $findIssue = $db->prepare('SELECT id FROM stock_out WHERE old_stock_in_id=? OR transfer_history_id=?');
        foreach ($cycles as $entry) {
            ['asset' => $id, 'category' => $category, 'company' => $company, 'details' => $details, 'operator' => $operator] = $entry;
            $existing = old_stock_ledger_cycle($db, $id, $company, $details['cycle']);
            $returnId = $existing ? (int)$existing['id'] : old_stock_ledger_save($db, $id, $category, $company, $details, $operator);
            if (!$existing) ++$inserted;
            if (isset($entry['issue'])) {
                [$event, $historyId] = $entry['issue'];
                $findIssue->execute([$returnId, $historyId]);
                if (!$findIssue->fetchColumn()) {
                    old_stock_ledger_issue($db, $returnId, $id, (int)($existing['category_id'] ?? $category), $company, $event, $historyId);
                    ++$issued;
                }
            }
        }
        $db->exec("UPDATE old_stock_in o
            JOIN assets a ON a.id = o.asset_id
            LEFT JOIN categories c ON c.id = a.category_id
            SET o.device_name = COALESCE(NULLIF(o.device_name, ''), NULLIF(a.item_name, ''), c.name),
                o.asset_tag = COALESCE(NULLIF(o.asset_tag, ''), NULLIF(a.purbani_serial_number, ''))
            WHERE (o.device_name IS NULL OR o.device_name = '' OR o.asset_tag IS NULL OR o.asset_tag = '')");
        $db->commit();
        return ['return_cycles' => $inserted, 'stock_out_rows' => $issued, 'unlinked_history_events' => $missingAssets];
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}
