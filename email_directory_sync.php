<?php
require_once __DIR__.'/email_progress_helper.php';

function email_directory_address(string $value): string {
    $value = strtolower(trim($value));
    return $value !== '' && strpos($value, '@') === false ? $value.'@purbanigroup.com' : $value;
}

/** Request item already linked to an email record, or null. Returns requisition_id, item_id, status. */
function email_directory_account_owner($pdo, int $accountId): ?array {
    foreach (email_storage_all_items($pdo) as $item) {
        $d = json_decode($item['fulfillment_details'] ?? '{}', true) ?: [];
        if ((int)($d['email_info_id'] ?? 0) === $accountId) {
            return ['requisition_id' => $item['requisition_id'], 'item_id' => (int)$item['id'], 'status' => $d['status'] ?? 'pending'];
        }
    }
    return null;
}

/**
 * Other non-cancelled requests in the same company asking for the same address for the same employee.
 * $people: list of employee IDs. Returns [requisition_id => status].
 */
function email_directory_open_duplicates($pdo, string $address, array $companies, array $people, ?string $excludeReq = null): array {
    $address = email_directory_address($address);
    $people = array_filter(array_map('strval', $people), fn($p) => $p !== '');
    $found = [];
    if ($address === '' || !$people) return $found;
    foreach ($pdo->query('SELECT * FROM email_requisition ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $parent) {
        if ($parent['requisition_id'] === $excludeReq || !in_array($parent['company_name'], $companies, true)) continue;
        $holders = array_map(fn($b) => (string)($b['emp_id'] ?? ''), email_progress_beneficiaries($pdo, $parent));
        foreach (email_storage_items($pdo, $parent['requisition_id']) as $item) {
            $d = json_decode($item['fulfillment_details'] ?? '{}', true) ?: [];
            $status = $d['status'] ?? 'pending';
            if ($status === 'cancelled' || email_directory_address($item['suggested_email'] ?? '') !== $address) continue;
            $who = !empty($d['beneficiary']['emp_id']) ? [(string)$d['beneficiary']['emp_id']] : $holders;
            if (array_intersect($who, $people)) $found[$parent['requisition_id']] = $status;
        }
    }
    return $found;
}

function email_directory_handover_links($pdo): array {
    $result=[];
    foreach (email_storage_all_items($pdo) as $item) {
        $d=json_decode($item['fulfillment_details']??'{}',true)?:[];
        if (empty($d['email_info_id'])||!in_array($d['status']??'',['created','handed_over'],true)) continue;
        $p=$pdo->prepare('SELECT company_name FROM email_requisition WHERE requisition_id=?');$p->execute([$item['requisition_id']]);$company=$p->fetchColumn();
        if (!$company||!check_company_access($company)) continue;
        $result[(int)$d['email_info_id']]=['item_id'=>(int)$item['id'],'req_id'=>$item['requisition_id'],'status'=>$d['status'],'date'=>$d['handed_over_on']??''];
    }
    return $result;
}

function record_email_directory_handover($pdo,int $accountId,int $itemId,string $date,string $note): void {
    if (!is_super_admin()&&!is_company_admin()) throw new RuntimeException('Administrator access required.');
    $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
    if (!$parsed||$parsed->format('Y-m-d')!==$date||$date>date('Y-m-d')) throw new InvalidArgumentException('Choose a valid handover date, today or earlier.');
    if (strlen($note)>1000) throw new InvalidArgumentException('Keep the note within 1000 characters.');
    $own=!$pdo->inTransaction();if($own)$pdo->beginTransaction();
    try {
        $found=email_storage_find_item($pdo,$itemId);$req=$found['requisition_id']??'';
        $q=$pdo->prepare('SELECT company_name FROM email_requisition WHERE requisition_id=? FOR UPDATE');$q->execute([$req]);$company=$q->fetchColumn();
        if (!$company||!check_company_access($company)) throw new RuntimeException('Company access denied.');
        $item=email_storage_find_item($pdo,$itemId,null,true);$before=json_decode($item['fulfillment_details']??'{}',true)?:[];
        if (($before['status']??'')!=='created'||(int)($before['email_info_id']??0)!==$accountId) throw new RuntimeException('This email is not awaiting handover. Refresh and try again.');
        $q=$pdo->prepare('SELECT company,email,emp_id FROM email_info WHERE id=? FOR UPDATE');$q->execute([$accountId]);$account=$q->fetch(PDO::FETCH_ASSOC);$names=get_factory_names();
        if (!$account||!in_array($account['company'],[$company,$names[$company]??$company],true)||email_directory_address($account['email'])!==email_directory_address($before['actual_email']??'')||empty($before['beneficiary']['emp_id'])||(string)$account['emp_id']!==(string)$before['beneficiary']['emp_id']) throw new RuntimeException('Email record no longer matches this request.');
        if (!empty($before['account_created_on'])&&$date<$before['account_created_on']) throw new InvalidArgumentException('Handover cannot be before account creation.');
        $after=array_merge($before,['status'=>'handed_over','handed_over_on'=>$date,'note'=>trim($note),'updated_at'=>date('Y-m-d H:i:s'),'updated_by'=>(string)($_SESSION['emp_id']??'')]);
        email_storage_progress($pdo,$item['requisition_id'],$itemId,$after);
        $event=['requisition_id'=>$req,'item_id'=>$itemId,'requested_email'=>$item['suggested_email'],'before'=>$before,'after'=>$after];
        email_storage_event($pdo,$req,$company,$event);
        if($own)$pdo->commit();
    } catch(Throwable $e){if($own&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function pending_email_directory_requests($pdo): array {
    $rows=[];$names=get_factory_names();
    foreach ($pdo->query('SELECT * FROM email_requisition ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC) as $parent) {
        $company=array_search($parent['company_name'],$names,true);
        if ($company===false) $company=$parent['company_name'] ?: 'HO';
        if (!check_company_access($company)) continue;
        $items=email_storage_items($pdo,$parent['requisition_id']);
        $people=email_progress_beneficiaries($pdo,$parent);
        foreach ($items as $index=>$item) {
            $d=json_decode($item['fulfillment_details']??'{}',true)?:[];
            if (!in_array($d['status']??'pending',['pending','in_progress'],true)||!empty($d['email_info_id'])) continue;
            $targets=!empty($d['beneficiary']['emp_id'])?[$d['beneficiary']]:email_progress_request_people($item,$people,$index,count($items));
            foreach ($targets as $person) {
                $duplicateOf = '';
                foreach (email_directory_open_duplicates($pdo, $item['suggested_email'], [$parent['company_name']], [(string)$person['emp_id']], $parent['requisition_id']) as $otherReq => $otherStatus) {
                    if (in_array($otherStatus, ['created', 'handed_over'], true)) { $duplicateOf = $otherReq; break; }
                }
                $rows[]=['item_id'=>(int)$item['id'],'req_id'=>$parent['requisition_id'],'company'=>$company,'email'=>email_directory_address($item['suggested_email']),'emp_id'=>(string)$person['emp_id'],'name'=>$person['name']??'','department'=>$person['department']??'','section'=>$person['section']??'','designation'=>$person['designation']??'','status'=>$d['status']??'pending','duplicate_of'=>$duplicateOf];
            }
        }
    }
    return $rows;
}

function link_email_directory_request($pdo,int $itemId,int $accountId,string $employeeId): void {
    if (!is_super_admin()&&!is_company_admin()) throw new RuntimeException('Administrator access required.');
    if (!$pdo->inTransaction()) throw new RuntimeException('Save the email and request in one transaction.');
    $found=email_storage_find_item($pdo,$itemId);$reqId=$found['requisition_id']??'';
    $q=$pdo->prepare('SELECT * FROM email_requisition WHERE requisition_id=? FOR UPDATE');$q->execute([$reqId]);
    if (!$q->fetch(PDO::FETCH_ASSOC)) throw new RuntimeException('Email request no longer exists.');
    $target=null;foreach(pending_email_directory_requests($pdo) as $row)if($row['item_id']===$itemId&&$row['emp_id']===$employeeId)$target=$row;
    if (!$target) throw new RuntimeException('Email request changed or is no longer pending. Refresh and try again.');
    $q=$pdo->prepare('SELECT id,email,emp_id,company FROM email_info WHERE id=? FOR UPDATE');$q->execute([$accountId]);$account=$q->fetch(PDO::FETCH_ASSOC);$names=get_factory_names();
    if (!$account||email_directory_address($account['email'])!==$target['email']||(string)$account['emp_id']!==$employeeId||!in_array($account['company'],[$target['company'],$names[$target['company']]??$target['company']],true)) throw new RuntimeException('Company, email and employee must match the selected request.');
    if($owner=email_directory_account_owner($pdo,$accountId)) throw new RuntimeException($account['email'].' is already linked to request '.$owner['requisition_id'].'. If '.$target['req_id'].' asks for the same account, cancel it as a duplicate from Email Request Progress.');
    $item=email_storage_find_item($pdo,$itemId,null,true);$before=json_decode($item['fulfillment_details']??'{}',true)?:['status'=>'pending'];
    if (!in_array($before['status']??'pending',['pending','in_progress'],true)||!empty($before['email_info_id'])||email_directory_address($item['suggested_email'])!==$target['email']) throw new RuntimeException('This request was already updated. Refresh and try again.');
    $person=array_intersect_key($target,array_flip(['emp_id','name','designation','department','section']));
    $after=array_merge($before,['status'=>'created','email_info_id'=>$accountId,'actual_email'=>$account['email'],'beneficiary'=>$person,'sync_source'=>'email_info','verified_on'=>date('Y-m-d'),'updated_at'=>date('Y-m-d H:i:s'),'updated_by'=>(string)($_SESSION['emp_id']??''),'note'=>'Saved from the selected Email Info request. Handover remains separate.']);
    email_storage_progress($pdo,$item['requisition_id'],$itemId,$after);
    $event=['requisition_id'=>$target['req_id'],'item_id'=>$itemId,'requested_email'=>$item['suggested_email'],'before'=>$before,'after'=>$after];
    email_storage_event($pdo,$target['req_id'],$target['company'],$event);
}

// Reconcile only unique, same-company email/employee matches. Never copy credentials.
function sync_email_directory_progress($pdo, string $company): int {
    if ((!is_super_admin() && !is_company_admin()) || !check_company_access($company)) return 0;
    $names = get_factory_names();
    $own = !$pdo->inTransaction();
    if ($own) $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT * FROM email_requisition WHERE company_name IN (?,?) ORDER BY id FOR UPDATE');
        $q->execute([$company, $names[$company] ?? $company]);
        $parents = $q->fetchAll(PDO::FETCH_ASSOC);
        $q = $pdo->prepare('SELECT id,email,emp_id FROM email_info WHERE company IN (?,?) ORDER BY id FOR UPDATE');
        $q->execute([$company, $names[$company] ?? $company]);
        $accounts = $q->fetchAll(PDO::FETCH_ASSOC);
        $byEmail = [];
        foreach ($accounts as $account) $byEmail[email_directory_address($account['email'])][] = $account;
        $used = array_column(email_storage_all_items($pdo),'fulfillment_details');
        $linked = [];
        foreach ($used as $json) { $d = json_decode($json, true) ?: []; if (!empty($d['email_info_id'])) $linked[(int)$d['email_info_id']] = true; }
        $candidates = [];
        foreach ($parents as $parent) {
            $people = email_progress_beneficiaries($pdo, $parent);
            $items = email_storage_items($pdo,$parent['requisition_id'],true);
            foreach ($items as $index => $item) {
                $before = json_decode($item['fulfillment_details'] ?? '{}', true) ?: ['status'=>'pending'];
                if (!in_array($before['status'] ?? 'pending', ['pending','in_progress'], true) || !empty($before['email_info_id'])) continue;
                $matches = $byEmail[email_directory_address($item['suggested_email'])] ?? [];
                if (count($matches) !== 1) continue;
                $account = $matches[0];
                if (isset($linked[(int)$account['id']])) continue;
                $targets = !empty($before['beneficiary']['emp_id']) ? [$before['beneficiary']] : email_progress_request_people($item, $people, $index, count($items));
                $beneficiaries = array_values(array_filter($targets, fn($p) => !empty($account['emp_id']) && (string)$p['emp_id'] === (string)$account['emp_id']));
                if (count($beneficiaries) !== 1) continue;
                $candidates[(int)$account['id']][] = [$parent,$item,$before,$account,$beneficiaries[0]];
            }
        }
        $count = 0;
        foreach ($candidates as $matches) {
            if (count($matches) !== 1) continue;
            [$parent,$item,$before,$account,$beneficiary] = $matches[0];
            $after = array_merge($before, ['status'=>'created','email_info_id'=>(int)$account['id'],'actual_email'=>$account['email'],'beneficiary'=>$beneficiary,'sync_source'=>'email_info','verified_on'=>date('Y-m-d'),'updated_at'=>date('Y-m-d H:i:s'),'updated_by'=>(string)($_SESSION['emp_id'] ?? ''),'note'=>'Automatically matched to Email Info. Account creation date is not verified; handover remains separate.']);
            email_storage_progress($pdo,$parent['requisition_id'],(int)$item['id'],$after);
            $event = ['requisition_id'=>$parent['requisition_id'],'item_id'=>$item['id'],'requested_email'=>$item['suggested_email'],'before'=>$before,'after'=>$after];
            email_storage_event($pdo,$parent['requisition_id'],$company,$event);
            $count++;
        }
        if ($own) $pdo->commit();
        return $count;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}
