<?php
require_once __DIR__ . '/office_transfer_helper.php';
require_once __DIR__ . '/return_stock_helper.php';
require_once __DIR__ . '/asset_upgrade_helper.php';
require_once __DIR__ . '/asset_exchange_helper.php';

function operation_approval_installed(PDO $pdo): bool
{
    return (bool)$pdo->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inventory_operation_approvals'")->fetchColumn();
}

function operation_approval_is_moderator(): bool
{
    return !is_super_admin() && !is_company_admin();
}

function operation_approval_can_decide(array $request): bool
{
    return $request['kind'] === 'office' ? is_super_admin()
        : is_company_admin() && !is_super_admin() && check_company_access($request['company_code']);
}

function operation_approval_where(): array
{
    if (is_super_admin()) return ['kind=\'office\'', []];
    $office = get_user_company();
    $empId = (string)$_SESSION['emp_id'];
    return is_company_admin()
        ? ["company_code=? AND (kind<>'office' OR requested_by=?)", [$office, $empId]]
        : ['company_code=? AND requested_by=?', [$office, $empId]];
}

function operation_approval_pending_count(PDO $pdo): int
{
    if (operation_approval_is_moderator() || !operation_approval_installed($pdo)) return 0;
    [$where, $params] = operation_approval_where();
    $query = $pdo->prepare("SELECT COUNT(*) FROM inventory_operation_approvals WHERE $where AND status='pending'" . (is_super_admin() ? '' : " AND kind<>'office'"));
    $query->execute($params);
    return (int)$query->fetchColumn();
}

function operation_approval_enqueue(PDO $pdo, string $kind, string $company, int $assetId, array $input, array $summary, string $snapshot): int
{
    if (!operation_approval_installed($pdo)) throw new RuntimeException('Approval setup is required before submitting this request. Contact your administrator.');
    $pendingKey = hash('sha256', "$kind:$company:$assetId");
    $payload = asset_upgrade_json(compact('input', 'summary', 'snapshot'));
    $query = $pdo->prepare('INSERT INTO inventory_operation_approvals
        (kind, company_code, asset_id, asset_tag, requested_by, requester_name, pending_key, payload)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    try {
        $query->execute([$kind, $company, $assetId, $summary['tag'], $_SESSION['emp_id'], $_SESSION['name'] ?? $_SESSION['emp_id'], $pendingKey, $payload]);
        return (int)$pdo->lastInsertId();
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) !== 1062) throw $error;
        throw new RuntimeException('This asset already has a pending request for this operation.');
    }
}

function operation_approval_transfer(PDO $pdo, string $kind, string $company, int $assetId, array $input, bool $preview): array|int|null
{
    if ($kind === 'office') {
        return process_office_asset_transfer($pdo, $assetId, $input['destination'], $input['employee_id'], $input['version'], $input['date'], $input['note'], $preview);
    }
    if ($input['mode'] === 'employee') {
        return process_internal_asset_transfer($pdo, $assetId, $company, $input['employee_id'], $input['version'], $input['date'], $input['note'], $preview);
    }
    return process_return_stock_action($pdo, $input['mode'], $assetId, $company, $input, [], $preview);
}

function operation_approval_request_transfer(PDO $pdo, string $kind, string $company, int $assetId, array $input): int
{
    if ($kind !== 'office' && ($kind !== 'internal' || !operation_approval_is_moderator())) {
        throw new DomainException('This transfer does not use the approval queue.');
    }
    $summary = operation_approval_transfer($pdo, $kind, $company, $assetId, $input, true);
    $summary['action'] = $kind === 'office' ? 'Office Transfer' : match ($input['mode']) {
        'return' => 'Return to Old Stock In', 'reassign' => 'Assign from Old Stock In', default => 'Employee handover',
    };
    return operation_approval_enqueue($pdo, $kind, $summary['source'] ?? $company, $assetId, $input, $summary, '');
}

function operation_approval_request_upgrade(PDO $pdo, string $kind, string $company, array $input, string $secret): int
{
    if (!in_array($kind, ['upgrade','exchange'], true) || !operation_approval_is_moderator()) {
        throw new DomainException('This upgrade does not use the approval queue.');
    }
    $exchange = $kind === 'exchange';
    $plan = $exchange ? asset_exchange_plan($pdo, $company, $input) : asset_upgrade_plan($pdo, $company, $input);
    $token = $exchange ? asset_exchange_preview_token($plan, $secret) : asset_upgrade_preview_token($plan, $secret);
    if (!is_string($input['preview_token'] ?? null) || !hash_equals($token, $input['preview_token'])) {
        throw new InvalidArgumentException('Device details or stock changed. Review a fresh preview before submitting.');
    }
    $preview = $exchange ? asset_exchange_preview_data($plan) : asset_upgrade_preview_data($plan);
    $target = $exchange ? $plan['source'] : $plan['target'];
    $summary = ['tag'=>$target['tag'], 'date'=>$plan['performed_at'], 'note'=>$plan['note'], 'changes'=>$preview[$exchange ? 'events' : 'parts']];
    $input = array_intersect_key($input, array_flip(['source_asset_id','asset_id','performed_at','note','events','lines']));
    $input['request_key'] = bin2hex(random_bytes(20));
    return operation_approval_enqueue($pdo, $kind, $company, (int)$target['id'], $input, $summary, hash('sha256', asset_upgrade_json($preview)));
}

function operation_approval_decide(PDO $pdo, int $id, string $decision, string $note): void
{
    if (!in_array($decision, ['approved', 'rejected'], true) || mb_strlen($note) > 500) throw new InvalidArgumentException('Choose a decision and keep the note within 500 characters.');
    $officeTransfer = null;
    $pdo->beginTransaction();
    try {
        [$where, $params] = operation_approval_where();
        $query = $pdo->prepare("SELECT * FROM inventory_operation_approvals WHERE id=? AND $where FOR UPDATE");
        $query->execute([$id, ...$params]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row || !operation_approval_can_decide($row)) throw new DomainException('You cannot review this request.');
        if ($row['status'] !== 'pending') throw new DomainException('This request has already been reviewed.');
        if ($decision === 'approved') {
            $payload = json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR);
            $company = $row['company_code'];
            $input = $payload['input'];
            switch ($row['kind']) {
                case 'upgrade':
                    asset_upgrade_confirm($pdo, $company, $input, $row['requested_by'], '', $payload['snapshot']);
                    break;
                case 'exchange':
                    asset_exchange_confirm($pdo, $company, $input, $row['requested_by'], '', $payload['snapshot']);
                    break;
                default:
                    $engines = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
                        AND TABLE_NAME IN ('assets','transfer_history','old_stock_in','stock_out','asset_components')")->fetchAll(PDO::FETCH_KEY_PAIR);
                    $required = ($row['kind'] === 'internal' && $input['mode'] !== 'employee') ? $engines
                        : array_intersect_key($engines, ['assets'=>true, 'transfer_history'=>true]);
                    if (!isset($engines['assets'], $engines['transfer_history']) || array_diff($required, ['InnoDB'])) {
                        throw new RuntimeException('Transfer tables must use InnoDB before this request can be approved.');
                    }
                    $preview = operation_approval_transfer($pdo, $row['kind'], $company, (int)$row['asset_id'], $input, true);
                    if (($payload['summary']['recipient'] ?? null) !== $preview['recipient']) throw new DomainException('The recipient changed. Ask for a new request.');
                    $result = operation_approval_transfer($pdo, $row['kind'], $company, (int)$row['asset_id'], $input, false);
                    if ($row['kind'] === 'office') $officeTransfer = $result;
            }
        }
        $pdo->prepare('UPDATE inventory_operation_approvals SET status=?, pending_key=NULL, decided_by=?, decided_at=NOW(), decision_note=? WHERE id=?')
            ->execute([$decision, $_SESSION['emp_id'], $note, $id]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    if ($officeTransfer) {
        try {
            require_once __DIR__ . '/notification_helper.php';
            create_notification($pdo, 'Transfer', 'Asset Transferred', 'Transferred ' . $officeTransfer['asset_tag'] . ' from '
                . $officeTransfer['from_company'] . ' to ' . $officeTransfer['company'] . ' after approval.',
                $officeTransfer['asset_tag'], 'Transfer', null, $row['requested_by'], 'transfer_history.php');
        } catch (Throwable $error) {
            error_log('Office transfer notification: ' . $error->getMessage());
        }
    }
}
