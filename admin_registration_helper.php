<?php
function valid_admin_registration_secret(PDO $pdo,string $candidate):bool {
    $candidate=trim($candidate);if($candidate==='')return false;
    foreach(['ADMIN_SECRET_KEY','ADMIN_BACKUP_SECRET_KEY'] as $key){$configured=defined($key)?(string)constant($key):'';if(admin_registration_secret_is_strong($configured)&&hash_equals($configured,$candidate))return true;}
    // Preserve the existing administrator-password recovery path.
    if(!admin_registration_secret_is_strong($candidate))return false;
    foreach($pdo->query('SELECT password FROM admin WHERE super_identity=1')->fetchAll(PDO::FETCH_COLUMN) as $stored)if(inventory_password_verify($candidate,(string)$stored))return true;
    return false;
}

// Registration creates a Super Admin, so guessable or default keys are never accepted.
function admin_registration_secret_is_strong(string $key):bool {
    if(strlen($key)<12)return false;
    $weak=['admin123','pgadmin','password','123456','2026','purbani','admin'];
    $lower=strtolower($key);
    foreach($weak as $w)if($lower===$w||$lower===$w.$w)return false;
    return true;
}
