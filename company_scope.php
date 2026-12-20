<?php
require_once __DIR__ . '/login_required.php';

/** Company boundaries are applied after legacy category SQL is translated to assets. */
final class InventoryCompanyScope {
    public static bool $active = false;
    public static bool $initialized = false;
    public static bool $includeArchivedRequisitions = false;
    public static bool $super = false;
    public static array $aliases = [];
    public static string $employee = '';
    // Only the validated office-transfer workflow may move an owned asset to another office.
    public static ?int $movingAsset = null;
    public static ?array $transferEmployee = null;

    public static function bootstrap(PDO $pdo): void {
        if (PHP_SAPI === 'cli') return;
        if (session_status() === PHP_SESSION_NONE) session_start();
        // Login must be able to authenticate an account before a company is known.
        $route = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
        if (in_array($route, ['process_login.php','login.php','super_admin_login.php','register.php'], true)) return;
        if (!empty($_SESSION['logged_in']) && !empty($_SESSION['emp_id'])) {
            $source = $_SESSION['auth_source'] ?? null;
            $expectsSuper = $source === 'admin' || ($source === null && (($_SESSION['role'] ?? '') === 'super_admin' || !empty($_SESSION['is_super_admin'])));
            $q = $pdo->prepare('SELECT emp_id, role, factory_name, name FROM admin WHERE emp_id = ? AND super_identity = ?');
            $q->execute([$_SESSION['emp_id'], $expectsSuper ? 1 : 0]);
            $user = $q->fetch(PDO::FETCH_ASSOC);
            if (!$user) {
                $_SESSION = [];
                inventory_login_required('Your account is no longer active. Please sign in again.');
            }
            self::$super = $user['role'] === 'super_admin';
            if ($source === 'users') $_SESSION['auth_source'] = 'company';
            if (self::$super) {
                $_SESSION['is_super_admin'] = 1; $_SESSION['is_admin'] = 1; $_SESSION['role'] = 'super_admin';
            } else {
                require_once __DIR__.'/employee_lookup_helper.php';
                self::$aliases = employee_company_aliases($user['factory_name']);
                $_SESSION['factory_name'] = $_SESSION['branch'] = employee_company_code($user['factory_name']);
                $_SESSION['is_super_admin'] = 0; $_SESSION['is_admin'] = $user['role'] === 'admin' ? 1 : 0;
                $_SESSION['role'] = $user['role']; $_SESSION['name'] = $user['name'];
            }
            self::$employee = (string)$_SESSION['emp_id'];
        }
        self::$active = !self::$super;
        self::$initialized = true;
    }

    private static function values(PDO $pdo): string {
        return implode(',', array_map(fn($s) => $pdo->quote($s), self::$aliases ?: ['__NO_COMPANY__']));
    }
    public static function predicate(PDO $pdo, string $table, string $alias): ?string {
        $a = '`'.str_replace('`','',$alias).'`.';
        $values = self::values($pdo);
        $direct = [
            'assets'=>'company_code','stock_in'=>'company_code','stock_out'=>'company_code','old_stock_in'=>'company_code',
            'inventory_operation_approvals'=>'company_code',
            'employee_info'=>'company','admin'=>'factory_name',
            'branch_stocks'=>'company_name','product_requisition'=>'company_name','email_requisition'=>'company_name',
            'service_requisitions'=>'company_code','requisition_vendor_receipts'=>'company_code',
            'recycle_bin'=>'company_code','scrap'=>'company_code','custom_columns'=>'company_code','asset_column_labels'=>'company_code',
            'asset_entry_hidden_columns'=>'company_code',
            'edit_history'=>'company_code','user_logs'=>'company_code','email_info'=>'company',
            'it_clearance_documents'=>'company_code',
        ];
        if (isset($direct[$table])) {
            $condition="TRIM({$a}`{$direct[$table]}`) IN ($values)";
            if($table==='employee_info' && self::$transferEmployee){
                [$company,$employee]=self::$transferEmployee;
                $names=implode(',',array_map(fn($v)=>$pdo->quote($v),employee_company_aliases($company)));
                $condition='('.$condition." OR ({$a}emp_id=".$pdo->quote($employee)." AND TRIM({$a}company) IN ($names)))";
            }
            return $table === 'admin' ? "($condition AND {$a}super_identity=0)" : $condition;
        }
        $columnDecision = '';
        if ($table === 'notifications' && !empty($_SESSION['emp_id'])) {
            require_once __DIR__ . '/asset_serial_columns_helper.php';
            if (asset_serial_columns_installed($pdo)) {
                $owner = $pdo->quote((string)$_SESSION['emp_id']);
                $columnDecision = "({$a}module='Column Decisions' AND {$a}related_id IN
                    (SELECT __col.id FROM asset_serial_column_requests __col WHERE __col.requested_by=$owner
                    AND __col.company_code IN ($values))) OR ";
            }
        }
        $assetIds = "SELECT __owner.id FROM assets __owner WHERE TRIM(__owner.company_code) IN ($values)";
        $reqIds = "SELECT __req.requisition_id FROM product_requisition __req WHERE TRIM(__req.company_name) IN ($values)";
        $allReqIds=$reqIds." UNION SELECT __email.requisition_id COLLATE utf8mb4_unicode_ci FROM email_requisition __email WHERE TRIM(__email.company_name) IN ($values) UNION SELECT __service.requisition_id COLLATE utf8mb4_unicode_ci FROM service_requisitions __service WHERE TRIM(__service.company_code) IN ($values)";
        return match ($table) {
            'asset_upgrades' => "(TRIM({$a}company_code) IN ($values) OR {$a}target_asset_id IN ($assetIds))",
            'asset_upgrade_components' => "{$a}upgrade_id IN (SELECT __upgrade.id FROM asset_upgrades __upgrade
                WHERE TRIM(__upgrade.company_code) IN ($values) OR __upgrade.target_asset_id IN ($assetIds))",
            'requisition_items','requisition_invoices','requisition_allocations' => "CONVERT({$a}requisition_id USING utf8mb4) COLLATE utf8mb4_unicode_ci IN ($reqIds)",
            'requisition_invoice_items' => "{$a}invoice_id IN (SELECT __invoice.id FROM requisition_invoices __invoice WHERE CONVERT(__invoice.requisition_id USING utf8mb4) COLLATE utf8mb4_unicode_ci IN ($reqIds)) AND {$a}requisition_item_id IN (SELECT __item.id FROM requisition_items __item WHERE CONVERT(__item.requisition_id USING utf8mb4) COLLATE utf8mb4_unicode_ci IN ($reqIds))",
            'requisition_number_aliases' => "CONVERT({$a}new_id USING utf8mb4) COLLATE utf8mb4_unicode_ci IN ($allReqIds)",
            'stock_in_documents' => "{$a}stock_in_id IN (SELECT __stock.id FROM stock_in __stock WHERE TRIM(__stock.company_code) IN ($values))",
            'asset_repairs' => "{$a}asset_id IN ($assetIds)",
            'transfer_history' => "(TRIM({$a}from_company_code) IN ($values) OR TRIM({$a}to_location) IN ($values) OR (JSON_VALID({$a}internal_transfer_details) AND JSON_UNQUOTE(JSON_EXTRACT({$a}internal_transfer_details,'$.asset_id')) IN ($assetIds)))",
            'user_history','resigned_employee_history' => "({$a}emp_id IN (SELECT __emp.emp_id FROM employee_info __emp WHERE TRIM(__emp.company) IN ($values)) OR CONVERT({$a}original_prd_serial_number USING utf8mb4) COLLATE utf8mb4_unicode_ci IN (SELECT __asset.prd_serial_number FROM assets __asset WHERE TRIM(__asset.company_code) IN ($values) AND __asset.prd_serial_number<>''))",
            'upload_history' => "{$a}uploaded_by=".$pdo->quote(self::$employee),
            // Older notifications have no ownership information and must not be broadcast.
            'notifications' => $columnDecision . "CONVERT({$a}reference_no USING utf8mb4) COLLATE utf8mb4_unicode_ci IN ($allReqIds) OR CONVERT({$a}reference_no USING utf8mb4) COLLATE utf8mb4_unicode_ci IN (SELECT __asset.purbani_serial_number FROM assets __asset WHERE TRIM(__asset.company_code) IN ($values))",
            'purchase_history_delete' => "({$a}source_type='stock_in' AND {$a}source_id IN (SELECT __stock.id FROM stock_in __stock WHERE TRIM(__stock.company_code) IN ($values))) OR ({$a}source_type='asset' AND {$a}source_id IN ($assetIds))",
            default => null,
        };
    }

    /** Lex SQL without treating strings, comments or JSON paths as SQL identifiers. */
    public static function tokens(string $sql): array {
        preg_match_all('/\s+|--[^\r\n]*|#[^\r\n]*|\/\*[\s\S]*?\*\/|\'(?:\\\\.|\'\'|[^\'\\\\])*\'|"(?:\\\\.|""|[^"\\\\])*"|`(?:``|[^`])*`|:[a-zA-Z_]\w*|[a-zA-Z_]\w*|\d+(?:\.\d+)?|./', $sql, $m, PREG_OFFSET_CAPTURE);
        $out=[]; $depth=0;
        foreach ($m[0] as [$value,$pos]) {
            if (preg_match('/^(?:\s|--|#|\/\*)/', $value)) continue;
            if ($value===')') $depth--;
            $out[]=['v'=>$value,'word'=>strtolower(trim($value,'`')),'pos'=>$pos,'end'=>$pos+strlen($value),'depth'=>$depth];
            if ($value==='(') $depth++;
        }
        return $out;
    }

    public static function sql(PDO $pdo, string $sql): string {
        if (!self::$active && !preg_match('/\b(?:product_requisition|email_requisition|service_requisitions|requisition_items|requisition_allocations)\b/i', $sql)) return $sql;
        $t=self::tokens($sql); if (!$t) return $sql;
        $verb=$t[0]['word'];
        if (!self::$active && ($verb !== 'select' || self::$includeArchivedRequisitions)) return $sql;
        if (self::$active) foreach($t as $i=>$token)if($token['v']===';' && $i<count($t)-1)throw new RuntimeException('Use one company-scoped operation at a time.');
        if (!in_array($verb,['select','insert','update','delete','replace','with'],true)) return $sql;
        if ($verb==='with' || $verb==='replace') throw new RuntimeException('This operation requires a company-scoped statement.');
        $patch=[]; $dml=in_array($verb,['update','delete'],true); $target=null;
        $selectSystemInfo = $verb === 'select' && in_array('system_info_details', array_column($t, 'word'), true);
        $reserved=['where','on','using','set','left','right','inner','outer','cross','join','straight_join','group','order','having','limit','union','for','lock','offset','values','use','force','ignore','partition'];
        $fromDepth=[];
        foreach ($t as $i=>$token) {
            $w=$token['word']; $depth=$token['depth'];
            if (in_array($w,['where','group','order','having','limit','union','set','values'],true)) unset($fromDepth[$depth]);
            $start=in_array($w,['from','join','straight_join'],true) || ($w===',' && isset($fromDepth[$depth])) || ($verb==='update' && $i===0);
            if (!$start) continue;
            if ($w==='from') $fromDepth[$depth]=true;
            $j=$i+1; if (!isset($t[$j]) || !preg_match('/^(?:`[^`]+`|[a-zA-Z_]\w*)$/',$t[$j]['v'])) continue;
            $table=$t[$j]['word']; $end=$t[$j]['end']; $k=$j+1; $alias=$table; $hasAlias=false;
            if (($t[$k]['v']??'')==='.' && $table==='information_schema')continue;
            if (($t[$k]['v']??'')==='.') {
                if (self::$active) throw new RuntimeException('Cross-database queries are unavailable for company accounts.');
                continue;
            }
            if (($t[$k]['word']??'')==='as') $k++;
            if (isset($t[$k]) && preg_match('/^(?:`[^`]+`|[a-zA-Z_]\w*)$/',$t[$k]['v']) && !in_array($t[$k]['word'],$reserved,true)) { $alias=$t[$k]['word'];$hasAlias=true; }
            if(self::$active && $table==='stock_catalog' && !($dml&&$depth===0)){
                $values=self::values($pdo);
                $replacement="(SELECT __catalog.id,__catalog.product_name,__catalog.category,__catalog.created_at,__catalog.tracking_type,__catalog.product_key,__catalog.category_id,COALESCE((SELECT SUM(__branch.current_stock) FROM branch_stocks __branch WHERE __branch.product_id=__catalog.id AND TRIM(__branch.company_name) IN ($values)),0) current_stock, (SELECT __stock.unit_price FROM stock_in __stock WHERE __stock.product_id=__catalog.id AND TRIM(__stock.company_code) IN ($values) ORDER BY __stock.id DESC LIMIT 1) unit_price FROM stock_catalog __catalog)";
                if(!$hasAlias)$replacement.=' AS `stock_catalog`';
                $patch[]=[$t[$j]['pos'],$end-$t[$j]['pos'],$replacement];continue;
            }
            $policy=self::$active ? self::predicate($pdo,$table,$alias) : null;
            $archive = $verb === 'select' && !self::$includeArchivedRequisitions ? match ($table) {
                'product_requisition', 'email_requisition', 'service_requisitions' => '__company_row.archived_at IS NULL',
                'requisition_items', 'requisition_allocations' => 'EXISTS (SELECT 1 FROM product_requisition __active_req WHERE __active_req.requisition_id = __company_row.requisition_id AND __active_req.archived_at IS NULL)',
                default => null,
            } : null;
            if ($policy===null && $archive===null) continue;
            $isTarget=$dml && $depth===0 && $target===null;
            if ($isTarget) { $target=['table'=>$table,'alias'=>$alias,'policy'=>$policy]; continue; }
            if ($dml && $depth===0) throw new RuntimeException('Use a single company-scoped table for this operation.');
            $inner=implode(' AND ', array_map(fn($condition) => '(' . $condition . ')', array_filter([
                $policy === null ? null : self::predicate($pdo,$table,'__company_row'), $archive,
            ])));
            $projection = $table === 'assets' && $selectSystemInfo ? '__company_row.*, __company_row.system_info_details' : '*';
            $replacement='(SELECT '.$projection.' FROM `'.$table.'` AS __company_row WHERE ('.$inner.'))';
            if (!$hasAlias) $replacement.=' AS `'.$table.'`';
            $patch[]=[$t[$j]['pos'],$end-$t[$j]['pos'],$replacement];
        }
        if ($target) {
            $where=null;$stop=strlen(rtrim($sql,"; \t\r\n"));
            foreach ($t as $token) if ($token['depth']===0) {
                if ($token['word']==='where') $where=$token;
                if (in_array($token['word'],['order','limit','returning'],true)) {$stop=$token['pos'];break;}
            }
            if ($where) {
                $patch[]=[$where['end'],0,' ('];
                $patch[]=[$stop,0,') AND ('.$target['policy'].') '];
            } else $patch[]=[$stop,0,' WHERE ('.$target['policy'].') '];
        }
        usort($patch,fn($a,$b)=>$b[0]<=>$a[0]);
        foreach ($patch as [$pos,$len,$replacement]) $sql=substr_replace($sql,$replacement,$pos,$len);
        return $sql;
    }

    public static function guard(PDO $pdo, string $sql, array $params, callable $raw): void {
        if (!self::$active) return;
        $t=self::tokens($sql);$verb=$t[0]['word']??'';
        if (!in_array($verb,['insert','update','replace'],true))return;
        $tableIndex=$verb==='update'?1:2;
        if (($t[1]['word']??'')==='ignore')$tableIndex++;
        $table=$t[$tableIndex]['word']??'';
        if(self::predicate($pdo,$table,'__check')===null)return;
        if ($table === 'admin' && ($verb === 'replace' || ($verb === 'insert' && preg_match('/\bON\s+DUPLICATE\s+KEY\b/i', $sql)))) {
            throw new RuntimeException('Account replacement is restricted.');
        }
        $position=0;$bound=[];
        foreach($t as $i=>$token)if($token['v']==='?')$bound[$i]=(array_keys($params)===range(0,count($params)-1))?($params[$position++]??null):($params[++$position]??null);
        $resolve=function(int $i)use($t,$params,$bound) {
            $v=$t[$i]['v']??'';
            if($v==='?')return $bound[$i]??null;
            if(str_starts_with($v,':'))return $params[$v]??$params[substr($v,1)]??null;
            if(preg_match('/^[\'"].*[\'"]$/s',$v))return str_replace(["''",'""'],["'",'"'],substr($v,1,-1));
            if(is_numeric($v))return $v;
            if(strtolower($v)==='null')return null;
            throw new RuntimeException('Company ownership must be supplied explicitly.');
        };
        $rows=[];
        if($verb==='update') {
            $row=[];
            foreach($t as $i=>$token)if($token['word']==='set'&&$token['depth']===0){
                for($j=$i+1;isset($t[$j])&&$t[$j]['word']!=='where';$j++)if(($t[$j+1]['v']??'')==='='&&$t[$j]['depth']===0){
                    $key=$t[$j]['word'];
                    if(in_array($key,['company_code','company','company_name','factory_name','role','stock_in_id','asset_id','requisition_id','requisition_item_id','invoice_id','upgrade_id'],true))$row[$key]=$resolve($j+2);
                }
                break;
            }
            $rows[]=$row;
        } else {
            $j=$tableIndex+1;if(($t[$j]['v']??'')!=='(')throw new RuntimeException('Explicit columns are required for company records.');
            $cols=[];for($j++;isset($t[$j])&&$t[$j]['v']!==')';$j++)if($t[$j]['v']!==',')$cols[]=$t[$j]['word'];
            if(($t[++$j]['word']??'')!=='values')throw new RuntimeException('Use explicit values for company records.');
            while(($t[++$j]['v']??'')==='('){
                $row=[];$col=0;$start=$j+1;
                for($j++;isset($t[$j]);$j++){
                    if(($t[$j]['v']===','&&$t[$j]['depth']===1)||($t[$j]['v']===')'&&$t[$j]['depth']===0)){
                        $key=$cols[$col++]??'';
                        if(in_array($key,['id','emp_id','purbani_serial_number','company_code','company','company_name','factory_name','role','stock_in_id','asset_id','requisition_id','requisition_item_id','invoice_id','from_company_code','uploaded_by','upgrade_id'],true))$row[$key]=$resolve($start);
                        $start=$j+1;if($t[$j]['v']===')')break;
                    }
                }
                $rows[]=$row;if(($t[$j+1]['v']??'')!==',')break;
                $j++;
            }
        }
        foreach($rows as $row){
            $companyColumns=['assets'=>'company_code','stock_in'=>'company_code','stock_out'=>'company_code','old_stock_in'=>'company_code','employee_info'=>'company','admin'=>'factory_name','branch_stocks'=>'company_name','product_requisition'=>'company_name','email_requisition'=>'company_name','service_requisitions'=>'company_code','requisition_vendor_receipts'=>'company_code','recycle_bin'=>'company_code','scrap'=>'company_code','custom_columns'=>'company_code','edit_history'=>'company_code','user_logs'=>'company_code','email_info'=>'company','it_clearance_documents'=>'company_code','transfer_history'=>'from_company_code'];
            $companyColumn=in_array($table,['asset_column_labels','asset_upgrades'],true)?'company_code':($companyColumns[$table]??null);
            if($companyColumn && ($verb!=='update'||array_key_exists($companyColumn,$row))){
                $company=(string)($row[$companyColumn]??'');
                $allowed=in_array(strtolower(trim($company)),array_map(fn($v)=>strtolower(trim($v)),self::$aliases),true);
                if(!$allowed && !($table==='assets'&&$verb==='update'&&self::$movingAsset!==null))throw new RuntimeException('You can save records in your own company only.');
            }
            if($table==='admin' && ($verb==='insert' || array_key_exists('role',$row)) && ($row['role']??null)!=='moderator')throw new RuntimeException('Only Super Admin can grant administrator access.');
            if ($table === 'asset_upgrade_components' && $verb === 'insert') {
                $q = $raw('SELECT company_code FROM asset_upgrades WHERE id = ?');
                $q->execute([$row['upgrade_id'] ?? 0]);
                $owner = $q->fetchColumn();
                if (!$owner || !in_array($owner, self::$aliases, true)) {
                    throw new RuntimeException('The upgrade does not belong to your company.');
                }
                // Procurement identifiers come from the verified component source, which can predate an office transfer.
                continue;
            }
            $parents=['stock_in_id'=>'stock_in','asset_id'=>'assets','invoice_id'=>'requisition_invoices','requisition_item_id'=>'requisition_items','requisition_id'=>'product_requisition'];
            foreach($parents as $key=>$parent)if(isset($row[$key])&&$row[$key]!==''&&$row[$key]!==null){
                // Requisition headers are the ownership root, not their own parent.
                if(in_array($table,['product_requisition','email_requisition','service_requisitions'],true)&&$key==='requisition_id')continue;
                $idColumn=$key==='requisition_id'?'requisition_id':'id';
                $check=$pdo->prepare("SELECT $idColumn FROM `$parent` WHERE `$idColumn`=? LIMIT 1");$check->execute([$row[$key]]);
                if(!$check->fetchColumn())throw new RuntimeException('The related record does not belong to your company.');
            }
            if($verb==='insert')foreach(['id','emp_id','purbani_serial_number','requisition_id'] as $key)if(isset($row[$key])&&$row[$key]!==''&&in_array($key,match($table){'admin','employee_info'=>['id','emp_id'],'assets'=>['id','purbani_serial_number'],'product_requisition','email_requisition','service_requisitions'=>['id','requisition_id'],default=>['id']},true)){
                $policy=self::predicate($pdo,$table,'__check');
                $q=$raw("SELECT 1 FROM `$table` __check WHERE `$key`=? AND NOT ($policy) LIMIT 1");$q->execute([$row[$key]]);
                if($q->fetchColumn())throw new RuntimeException('This identifier belongs to another company.');
            }
        }
    }
}

/** Keeps ownership checks effective for execute arrays, bindValue and bindParam. */
final class InventoryCompanyStatement implements IteratorAggregate {
    private array $bound=[];
    public function __construct(private $statement,private PDO $pdo,private string $sql,private $raw) {}
    public function bindValue($key,$value,$type=PDO::PARAM_STR){$this->bound[$key]=$value;return $this->statement->bindValue($key,$value,$type);}
    public function bindParam($key,&$value,$type=PDO::PARAM_STR,$length=0,$options=null){$this->bound[$key]=&$value;return $this->statement->bindParam($key,$value,$type,$length,$options);}
    public function execute($params=null){InventoryCompanyScope::guard($this->pdo,$this->sql,$params??$this->bound,$this->raw);return $this->statement->execute($params);}
    public function getIterator(): Traversable {while(($row=$this->statement->fetch())!==false)yield $row;}
    public function __call($name,$args){return $this->statement->$name(...$args);}
    public function __get($name){return $this->statement->$name;}
}

