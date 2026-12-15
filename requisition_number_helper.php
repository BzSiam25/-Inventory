<?php
function ensure_requisition_number_schema(PDO $pdo):void {
    static $ready=[];$key=spl_object_id($pdo);if(isset($ready[$key]))return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS requisition_number_aliases(old_id VARCHAR(100) NOT NULL PRIMARY KEY,new_id VARCHAR(100) NOT NULL,changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_new_req_number(new_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $ready[$key]=true;
}
function requisition_number_year(string $date):int {
    $parsed=DateTime::createFromFormat('!Y-m-d',$date);
    if(!$parsed||$parsed->format('Y-m-d')!==$date)throw new InvalidArgumentException('A valid requisition date is required.');return (int)$parsed->format('Y');
}
function format_requisition_number(string $company,string $type,int $year,int $number):string {
    if(!preg_match('/^[A-Z0-9_]+$/D',$company)||!in_array($type,['Requisition','Email','Service'],true)||$year<1900||$year>9999||$number<1)throw new InvalidArgumentException('Invalid requisition numbering details.');
    return $company.'-'.$type.'-'.$year.'-'.str_pad((string)$number,2,'0',STR_PAD_LEFT);
}
function requisition_number_tables(): array {
    return ['Requisition' => 'product_requisition', 'Email' => 'email_requisition', 'Service' => 'service_requisitions'];
}

function read_reserved_requisition_numbers(callable $read): mixed {
    if (!class_exists(InventoryCompanyScope::class, false)) return $read();
    $previous = InventoryCompanyScope::$includeArchivedRequisitions;
    InventoryCompanyScope::$includeArchivedRequisitions = true;
    try {
        return $read();
    } finally {
        InventoryCompanyScope::$includeArchivedRequisitions = $previous;
    }
}

function last_requisition_number(PDO $pdo, string $company, string $type, int $year): int {
    format_requisition_number($company, $type, $year, 1);
    $table = requisition_number_tables()[$type];
    $prefix = "$company-$type-$year-";
    return read_reserved_requisition_numbers(static function () use ($pdo, $table, $prefix): int {
        // A requisition can move offices while keeping its original ID. Read only IDs in the original prefix.
        $scoped = class_exists(InventoryCompanyScope::class, false) && InventoryCompanyScope::$active;
        if ($scoped) InventoryCompanyScope::$active = false;
        try {
            $query = $pdo->prepare("SELECT requisition_id FROM $table WHERE requisition_id LIKE ? ESCAPE '!'");
            $query->execute([str_replace('_', '!_', $prefix) . '%']);
            $last = 0;
            while (($number = $query->fetchColumn()) !== false) {
                if (preg_match('/^' . preg_quote($prefix, '/') . '([0-9]+)$/D', $number, $match)) {
                    $last = max($last, (int)$match[1]);
                }
            }
            return $last;
        } finally {
            if ($scoped) InventoryCompanyScope::$active = true;
        }
    });
}

function insert_numbered_requisition(PDO $pdo, string $company, string $type, string $date, $statement, array $values): string {
    if (!$pdo->inTransaction()) throw new LogicException('Allocate a requisition number inside the save transaction.');
    if (class_exists(InventoryCompanyScope::class, false) && InventoryCompanyScope::$active && !check_company_access($company)) {
        throw new RuntimeException('You cannot allocate a requisition number for this company.');
    }
    $year = requisition_number_year($date);
    $last = last_requisition_number($pdo, $company, $type, $year);
    for ($attempt = 1; $attempt <= 32; ++$attempt) {
        $number = format_requisition_number($company, $type, $year, $last + $attempt);
        try {
            $statement->execute([$number, ...$values]);
            return $number;
        } catch (PDOException $error) {
            // A competing INSERT can claim the number even if our transaction snapshot did not see it.
            if (($error->errorInfo[1] ?? 0) !== 1062 || !str_contains($error->errorInfo[2] ?? '', "'$number'")) throw $error;
        }
    }
    throw new RuntimeException('Multiple requisitions were saved at once. Please try again.');
}
// A reserved or live number takes precedence over a legacy redirect.
function requisition_number_exists(PDO $pdo,string $id):bool {
    return read_reserved_requisition_numbers(static function () use ($pdo, $id): bool {
        foreach (requisition_number_tables() as $table) {
            try {
                $query = $pdo->prepare("SELECT 1 FROM $table WHERE requisition_id=? LIMIT 1");
                $query->execute([$id]);
                if ($query->fetchColumn()) return true;
            } catch (PDOException $error) {
                if (($error->errorInfo[1] ?? 0) !== 1146) throw $error;
            }
        }
        return false;
    });
}
function resolve_requisition_number(PDO $pdo,string $id):string {
    if($id===''||requisition_number_exists($pdo,$id))return $id;
    try{$q=$pdo->prepare('SELECT new_id FROM requisition_number_aliases WHERE old_id=?');$q->execute([$id]);return $q->fetchColumn()?:$id;}catch(PDOException $e){if(($e->errorInfo[1]??0)!==1146)throw $e;return $id;}
}
function plan_requisition_numbers(array $rows,string $type):array {
    usort($rows,fn($a,$b)=>strcmp($a['req_date']?:substr($a['created_at'],0,10),$b['req_date']?:substr($b['created_at'],0,10))?:((int)$a['id']<=>(int)$b['id']));$used=[];$plan=[];
    foreach($rows as $row){$company=trim($row['company_name']??'');if(!preg_match('/^[A-Z0-9_]+$/D',$company)&&preg_match('/^(.+)-'.preg_quote($type,'/').'-/',$row['requisition_id'],$m))$company=$m[1];$year=requisition_number_year($row['req_date']?:substr($row['created_at'],0,10));$bucket=$company.'|'.$year;$prefix=$company.'-'.$type.'-'.$year.'-';if(preg_match('/^'.preg_quote($prefix,'/').'([0-9]{2,})$/D',$row['requisition_id'],$m))$used[$bucket][(int)$m[1]]=true;$row['_company']=$company;$row['_year']=$year;$row['_bucket']=$bucket;$row['_canonical']=isset($m[1])&&preg_match('/^'.preg_quote($prefix,'/').'([0-9]{2,})$/D',$row['requisition_id']);$plan[]=$row;unset($m);}
    $map=[];foreach($plan as $row){if($row['_canonical'])continue;$n=1;while(isset($used[$row['_bucket']][$n]))$n++;$used[$row['_bucket']][$n]=true;$new=format_requisition_number($row['_company'],$type,$row['_year'],$n);if($new!==$row['requisition_id'])$map[$row['requisition_id']]=$new;}return $map;
}
function replace_requisition_references(string $value,array $map):string {
    if(!$map||preg_match('~^/?uploads/~i',$value))return $value;
    $keys=array_keys($map);usort($keys,fn($a,$b)=>strlen($b)<=>strlen($a));
    return preg_replace_callback('~(?<![a-zA-Z0-9_-])(?:'.implode('|',array_map(fn($v)=>preg_quote($v,'~'),$keys)).')(?![a-zA-Z0-9_-])~',fn($m)=>$map[$m[0]],$value);
}
