<?php
/**
 * IT Clearance Signed Form Documents Helper
 * Handles schema provisioning, strict PDF/image validation, company-scoped storage,
 * real-time listing, and deletion of HR resignation/clearance forms.
 */
require_once __DIR__ . '/it_clearance_helper.php';

function ensure_clearance_documents_schema(PDO $pdo): void {
    static $checked = false;
    if ($checked) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `it_clearance_documents` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `emp_id` varchar(50) NOT NULL,
            `emp_name` varchar(255) NOT NULL DEFAULT '',
            `company_code` varchar(50) NOT NULL,
            `department` varchar(255) DEFAULT NULL,
            `designation` varchar(255) DEFAULT NULL,
            `document_title` varchar(255) NOT NULL DEFAULT 'HR Resignation / Clearance Form',
            `remarks` text DEFAULT NULL,
            `original_file_name` varchar(255) NOT NULL,
            `stored_file_name` varchar(255) NOT NULL,
            `file_path` varchar(500) NOT NULL,
            `file_extension` varchar(20) NOT NULL,
            `mime_type` varchar(120) NOT NULL,
            `file_size` bigint(20) NOT NULL DEFAULT 0,
            `file_hash` varchar(64) DEFAULT NULL,
            `uploaded_by` varchar(50) NOT NULL,
            `uploaded_by_name` varchar(255) DEFAULT NULL,
            `status` enum('active','deleted') NOT NULL DEFAULT 'active',
            `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
            `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
            PRIMARY KEY (`id`),
            KEY `idx_clearance_doc_emp` (`emp_id`, `status`),
            KEY `idx_clearance_doc_company` (`company_code`, `status`),
            KEY `idx_clearance_doc_uploaded_at` (`uploaded_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
    ");
    $checked = true;
}

function clearance_document_normalize_upload(array $upload): array {
    if (!isset($upload['name'])) {
        return [];
    }
    if (!is_array($upload['name'])) {
        return (($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) ? [] : [$upload];
    }
    $files = [];
    foreach ($upload['name'] as $idx => $name) {
        $file = [
            'name' => $name,
            'tmp_name' => $upload['tmp_name'][$idx] ?? '',
            'error' => $upload['error'][$idx] ?? UPLOAD_ERR_NO_FILE,
            'size' => $upload['size'][$idx] ?? 0,
        ];
        if ($file['error'] !== UPLOAD_ERR_NO_FILE) {
            $files[] = $file;
        }
    }
    if (count($files) > 10) {
        throw new InvalidArgumentException('You can upload at most 10 files at once.');
    }
    return $files;
}

function clearance_document_validate(array $file): array {
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) {
        $msgMap = [
            UPLOAD_ERR_INI_SIZE => 'File exceeds the server upload limit.',
            UPLOAD_ERR_FORM_SIZE => 'File exceeds the allowed size limit.',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded. Please try again.',
            UPLOAD_ERR_NO_FILE => 'No file was selected.',
        ];
        throw new InvalidArgumentException($msgMap[$err] ?? 'File upload failed. Please try again.');
    }
    $rawName = basename((string)($file['name'] ?? ''));
    $ext = strtolower(pathinfo($rawName, PATHINFO_EXTENSION));
    $allowed = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
    ];
    if (!isset($allowed[$ext])) {
        throw new InvalidArgumentException('Only PDF, JPG, JPEG, PNG, and WEBP files are allowed.');
    }
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > 20 * 1024 * 1024) {
        throw new InvalidArgumentException('Each file must be non-empty and at most 20 MB.');
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_file($tmp)) {
        throw new InvalidArgumentException('Uploaded temporary file is missing.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmp);
    if (!in_array($mime, $allowed[$ext], true)) {
        throw new InvalidArgumentException("File content ($mime) does not match its .$ext extension.");
    }
    if ($ext === 'pdf') {
        $header = @file_get_contents($tmp, false, null, 0, 5);
        if ($header !== '%PDF-') {
            throw new InvalidArgumentException('Invalid PDF file header.');
        }
    } else {
        if (@getimagesize($tmp) === false) {
            throw new InvalidArgumentException('Invalid or corrupted image file.');
        }
    }
    $cleanOriginal = preg_replace('/[\x00-\x1F\x7F]+/', '', $rawName);
    if ($cleanOriginal === '' || $cleanOriginal === null) {
        $cleanOriginal = 'clearance_form.' . $ext;
    }
    return [
        'original_name' => $cleanOriginal,
        'ext' => $ext,
        'mime' => $mime,
        'size' => $size,
        'tmp_name' => $tmp,
    ];
}

function clearance_document_format_row(array $row): array {
    $id = (int)$row['id'];
    $ext = strtolower((string)($row['file_extension'] ?? ''));
    $mime = (string)($row['mime_type'] ?? '');
    $isPdf = ($ext === 'pdf' || $mime === 'application/pdf');
    $isImage = !$isPdf && in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true);
    $bytes = (int)($row['file_size'] ?? 0);
    if ($bytes >= 1048576) {
        $humanSize = number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        $humanSize = number_format($bytes / 1024, 1) . ' KB';
    } else {
        $humanSize = $bytes . ' B';
    }
    $ts = !empty($row['uploaded_at']) ? strtotime((string)$row['uploaded_at']) : false;
    return [
        'id' => $id,
        'emp_id' => (string)($row['emp_id'] ?? ''),
        'emp_name' => (string)($row['emp_name'] ?? ''),
        'company_code' => (string)($row['company_code'] ?? ''),
        'department' => (string)($row['department'] ?? ''),
        'designation' => (string)($row['designation'] ?? ''),
        'document_title' => (string)($row['document_title'] ?? 'HR Resignation / Clearance Form'),
        'remarks' => (string)($row['remarks'] ?? ''),
        'original_file_name' => (string)($row['original_file_name'] ?? ''),
        'file_extension' => $ext,
        'mime_type' => $mime,
        'file_size' => $bytes,
        'file_size_label' => $humanSize,
        'is_pdf' => $isPdf,
        'is_image' => $isImage,
        'uploaded_by' => (string)($row['uploaded_by'] ?? ''),
        'uploaded_by_name' => (string)($row['uploaded_by_name'] ?? ''),
        'uploaded_at' => (string)($row['uploaded_at'] ?? ''),
        'uploaded_at_label' => $ts ? date('Y-M-d h:i A', $ts) : '',
        'view_url' => 'download.php?id=clearance-' . $id,
        'download_url' => 'download.php?id=clearance-' . $id . '&download=1',
    ];
}

function clearance_documents_stats(PDO $pdo, string $empId = ''): array {
    ensure_clearance_documents_schema($pdo);
    $row = $pdo->query("
        SELECT
            COUNT(*) AS total_docs,
            COUNT(DISTINCT emp_id) AS unique_employees,
            SUM(CASE WHEN LOWER(file_extension) = 'pdf' THEN 1 ELSE 0 END) AS pdf_count,
            SUM(CASE WHEN LOWER(file_extension) IN ('jpg','jpeg','png','webp') THEN 1 ELSE 0 END) AS image_count
        FROM it_clearance_documents
        WHERE status = 'active'
    ")->fetch(PDO::FETCH_ASSOC) ?: [];
    $empCount = 0;
    if ($empId !== '') {
        $q = $pdo->prepare("SELECT COUNT(*) FROM it_clearance_documents WHERE status = 'active' AND emp_id = ?");
        $q->execute([$empId]);
        $empCount = (int)$q->fetchColumn();
    }
    return [
        'total_docs' => (int)($row['total_docs'] ?? 0),
        'unique_employees' => (int)($row['unique_employees'] ?? 0),
        'pdf_count' => (int)($row['pdf_count'] ?? 0),
        'image_count' => (int)($row['image_count'] ?? 0),
        'employee_doc_count' => $empCount,
    ];
}

function clearance_documents_list(PDO $pdo, string $empId = '', string $search = '', int $limit = 100): array {
    ensure_clearance_documents_schema($pdo);
    $limit = max(1, min(200, $limit));
    $conditions = ["status = 'active'"];
    $params = [];
    if ($empId !== '') {
        $conditions[] = "emp_id = :emp_id";
        $params[':emp_id'] = trim($empId);
    }
    $search = trim($search);
    if ($search !== '') {
        $conditions[] = "(emp_id LIKE :q OR emp_name LIKE :q OR document_title LIKE :q OR original_file_name LIKE :q OR department LIKE :q OR remarks LIKE :q)";
        $params[':q'] = '%' . $search . '%';
    }
    $sql = "SELECT * FROM it_clearance_documents WHERE " . implode(' AND ', $conditions) . " ORDER BY uploaded_at DESC, id DESC LIMIT $limit";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    return array_map('clearance_document_format_row', $rows);
}

function clearance_document_store(PDO $pdo, string $empId, array $uploadField, string $title = '', string $remarks = ''): array {
    ensure_clearance_documents_schema($pdo);
    $empId = trim($empId);
    $employee = clearance_employee($pdo, $empId);
    $files = clearance_document_normalize_upload($uploadField);
    if (!$files) {
        throw new InvalidArgumentException('Please select at least one PDF or image file to upload.');
    }
    $validated = [];
    foreach ($files as $file) {
        $validated[] = clearance_document_validate($file);
    }
    $title = trim($title);
    if ($title === '') {
        $title = 'HR Resignation / Clearance Form';
    }
    if (mb_strlen($title) > 200) {
        $title = mb_substr($title, 0, 200);
    }
    $remarks = trim($remarks);
    if (mb_strlen($remarks) > 1000) {
        throw new InvalidArgumentException('Remarks must be 1000 characters or fewer.');
    }

    $dir = __DIR__ . '/uploads/it_clearance_docs/';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('Could not create uploads/it_clearance_docs directory.');
    }
    if (!file_exists($dir . 'index.html')) {
        @file_put_contents($dir . 'index.html', '');
    }
    if (!file_exists($dir . '.htaccess')) {
        @file_put_contents($dir . '.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5|phps|exe|sh|pl|cgi)$\">\nRequire all denied\n</FilesMatch>\n");
    }

    $uploadedBy = (string)($_SESSION['emp_id'] ?? '0');
    $uploadedByName = (string)($_SESSION['name'] ?? ($_SESSION['role'] ?? 'Admin'));
    $savedFiles = [];
    $inserted = [];
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        $ins = $pdo->prepare("
            INSERT INTO it_clearance_documents
                (emp_id, emp_name, company_code, department, designation, document_title, remarks,
                 original_file_name, stored_file_name, file_path, file_extension, mime_type, file_size,
                 file_hash, uploaded_by, uploaded_by_name, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')
        ");
        foreach ($validated as $v) {
            $safeEmp = preg_replace('/[^0-9A-Za-z_-]/', '', $empId);
            $storedName = 'clearance_' . $safeEmp . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $v['ext'];
            $destPath = $dir . $storedName;
            $moved = is_uploaded_file($v['tmp_name'])
                ? move_uploaded_file($v['tmp_name'], $destPath)
                : @copy($v['tmp_name'], $destPath);
            if (!$moved) {
                throw new RuntimeException('Failed to store uploaded file on server.');
            }
            $relPath = 'uploads/it_clearance_docs/' . $storedName;
            $savedFiles[] = $destPath;
            $hash = hash_file('sha256', $destPath) ?: null;

            $ins->execute([
                (string)$employee['emp_id'],
                (string)($employee['name'] ?? ''),
                (string)$employee['office'],
                (string)($employee['department'] ?? ''),
                (string)($employee['designation'] ?? ''),
                $title,
                $remarks !== '' ? $remarks : null,
                $v['original_name'],
                $storedName,
                $relPath,
                $v['ext'],
                $v['mime'],
                $v['size'],
                $hash,
                $uploadedBy,
                $uploadedByName,
            ]);
            $newId = (int)$pdo->lastInsertId();
            $q = $pdo->prepare("SELECT * FROM it_clearance_documents WHERE id = ? LIMIT 1");
            $q->execute([$newId]);
            if ($row = $q->fetch(PDO::FETCH_ASSOC)) {
                $inserted[] = clearance_document_format_row($row);
            }
        }
        if ($ownTx) {
            $pdo->commit();
        }
        try {
            $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, 'IT Clearance Doc', ?, ?, ?)")
                ->execute([
                    $uploadedBy,
                    $uploadedByName,
                    (string)($_SESSION['role'] ?? 'admin'),
                    (string)$employee['office'],
                    'Uploaded ' . count($inserted) . ' clearance form(s) for Employee #' . $employee['emp_id'] . ' (' . ($employee['name'] ?? '') . ')',
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                    substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250),
                ]);
        } catch (Throwable $logErr) {}
        return $inserted;
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($savedFiles as $path) {
            @unlink($path);
        }
        throw $e;
    }
}

function clearance_document_delete(PDO $pdo, int $docId): array {
    ensure_clearance_documents_schema($pdo);
    if ($docId <= 0) {
        throw new InvalidArgumentException('Invalid document ID.');
    }
    $q = $pdo->prepare("SELECT * FROM it_clearance_documents WHERE id = ? AND status = 'active' LIMIT 1");
    $q->execute([$docId]);
    $doc = $q->fetch(PDO::FETCH_ASSOC);
    if (!$doc || !check_company_access((string)$doc['company_code'])) {
        throw new RuntimeException('Clearance document not found or access denied.');
    }
    $pdo->prepare("UPDATE it_clearance_documents SET status = 'deleted', updated_at = NOW() WHERE id = ?")->execute([$docId]);

    $relPath = ltrim(str_replace('\\', '/', (string)$doc['file_path']), '/');
    if (preg_match('~^uploads/it_clearance_docs/[^/]+$~D', $relPath)) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM it_clearance_documents WHERE file_path = ? AND status = 'active'");
        $chk->execute([$relPath]);
        if ((int)$chk->fetchColumn() === 0) {
            @unlink(__DIR__ . '/' . $relPath);
        }
    }
    try {
        $pdo->prepare("INSERT INTO user_logs (emp_id, user_name, role, company_code, action_type, description, ip_address, user_agent) VALUES (?, ?, ?, ?, 'IT Clearance Doc Delete', ?, ?, ?)")
            ->execute([
                (string)($_SESSION['emp_id'] ?? '0'),
                (string)($_SESSION['name'] ?? 'Admin'),
                (string)($_SESSION['role'] ?? 'admin'),
                (string)$doc['company_code'],
                'Removed clearance form #' . $docId . ' (' . $doc['original_file_name'] . ') for Employee #' . $doc['emp_id'],
                $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250),
            ]);
    } catch (Throwable $logErr) {}
    return $doc;
}
