<?php
function assert_recycle_restore_has_no_active_conflict($pdo,array $serials):void {
    if(!$serials)return;
    $ph=implode(',',array_fill(0,count($serials),'?'));
    $q=$pdo->prepare("SELECT purbani_serial_number,delete_flag FROM assets WHERE purbani_serial_number IN ($ph) FOR UPDATE");$q->execute($serials);$deleted=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
        if((int)$row['delete_flag']===0)throw new RuntimeException('Cannot restore: serial '.$row['purbani_serial_number'].' already belongs to a current inventory record. The archived record was kept unchanged.');
        $serial=$row['purbani_serial_number'];$deleted[$serial]=($deleted[$serial]??0)+1;
        if($deleted[$serial]>1)throw new RuntimeException('Multiple archived records share serial '.$serial.'. Resolve their identities before restoring.');
    }
}
