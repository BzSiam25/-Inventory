<?php
function valid_admin_registration_secret(PDO $pdo,string $candidate):bool {
    $candidate=trim($candidate);if($candidate==='')return false;
    foreach(['ADMIN_SECRET_KEY','ADMIN_BACKUP_SECRET_KEY'] as $key){$configured=defined($key)?(string)constant($key):'';if($configured!==''&&hash_equals($configured,$candidate))return true;}
    // Preserve the existing administrator-password recovery path.
    $q=$pdo->prepare('SELECT COUNT(*) FROM admin WHERE password=?');$q->execute([$candidate]);return (int)$q->fetchColumn()>0;
}
