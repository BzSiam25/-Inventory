<?php
session_start();
require 'config.php';
require 'vendor/autoload.php'; // Adjust path if your vendor folder is elsewhere

use PhpOffice\PhpSpreadsheet\IOFactory;

// Check if user is logged in
if (!isset($_SESSION['emp_id'])) {
   header("Location: login.php");
  exit;
}

$emp_id = $_SESSION['emp_id'];

// Check if admin
$is_admin = false;
$factory_name = null;

$stmt_admin = $pdo->prepare("SELECT * FROM admin WHERE emp_id = ?");
$stmt_admin->execute([$emp_id]);
if ($stmt_admin->rowCount() > 0) {
  $is_admin = true;
} else {
  $stmt_user = $pdo->prepare("SELECT factory_name FROM users WHERE emp_id = ?");
  $stmt_user->execute([$emp_id]);
  $user = $stmt_user->fetch();
  if ($user) {
    $factory_name = $user['factory_name'];
  }
}

// Handle delete single record
if (isset($_GET['delete_id']) && $is_admin) {
  $delete_id = $_GET['delete_id'];
  $pdo->prepare("DELETE FROM email_info WHERE id = ?")->execute([$delete_id]);
  header("Location: email_info.php");
  exit;
}

// Handle delete all records (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_all']) && $is_admin) {
  try {
    $pdo->exec("DELETE FROM email_info");
    $message = "All records have been deleted.";
  } catch (PDOException $e) {
    $message = "Database error: " . $e->getMessage();
  }
}

// Handle XLSX upload (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_xlsx']) && $is_admin) {
  if (!isset($_FILES['xlsx_file']) || $_FILES['xlsx_file']['error'] !== UPLOAD_ERR_OK) {
    $message = "XLSX file upload failed.";
  } else {
    $file = $_FILES['xlsx_file']['tmp_name'];

    try {
      $spreadsheet = IOFactory::load($file);
      $worksheet = $spreadsheet->getActiveSheet();

      $insert_stmt = $pdo->prepare("
        INSERT INTO email_info (company, email, name, designation, department, emp_id)
        VALUES (?, ?, ?, ?, ?, ?)
      ");

      $inserted = 0;
      $rowIndex = 1;
      foreach ($worksheet->getRowIterator() as $row) {
        if ($rowIndex++ == 1) continue; // Skip header row

        $cellIterator = $row->getCellIterator();
        $cellIterator->setIterateOnlyExistingCells(false);

        $cells = [];
        foreach ($cellIterator as $cell) {
          $cells[] = trim((string) $cell->getValue());
        }

        if (count($cells) < 5) continue; // Skip incomplete rows

        $company_xlsx = $cells[0];
        $email = $cells[1];
        $name = $cells[2] ?? null;
        $designation = $cells[3] ?? null;
        $department = $cells[4] ?? null;

        try {
          $insert_stmt->execute([$company_xlsx, $email, $name, $designation, $department, $emp_id]);
          $inserted++;
        } catch (PDOException $e) {
          // skip errors
          continue;
        }
      }
      $message = "$inserted record(s) inserted successfully from XLSX.";
    } catch (Exception $e) {
      $message = "Error reading XLSX file: " . $e->getMessage();
    }
  }
}

// Handle insert/update (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_all']) && !isset($_POST['upload_xlsx'])) {
  if (!$is_admin) {
    $message = "Unauthorized action. Only admin can add or edit records.";
  } else {
    $id = $_POST['id'] ?? '';
    $company = $_POST['company'];
    $email = $_POST['email'];
    $name = $_POST['name'] ?? null;
    $designation = $_POST['designation'] ?? null;
    $department = $_POST['department'] ?? null;

    try {
      if ($id) {
        $stmt = $pdo->prepare("UPDATE email_info SET company=?, email=?, name=?, designation=?, department=?, emp_id=? WHERE id=?");
        $stmt->execute([$company, $email, $name, $designation, $department, $emp_id, $id]);
        $message = "Updated successfully.";
      } else {
        $stmt = $pdo->prepare("INSERT INTO email_info (company, email, name, designation, department, emp_id) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$company, $email, $name, $designation, $department, $emp_id]);
        $message = "Saved successfully.";
      }
    } catch (PDOException $e) {
      $message = "Database error: " . $e->getMessage();
    }
  }
}

// Handle CSV export (still CSV export as before)
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
  header('Content-Type: text/csv');
  header('Content-Disposition: attachment; filename="email_info.csv"');
  $output = fopen('php://output', 'w');
  fputcsv($output, ['ID', 'Company', 'Email', 'Name', 'Designation', 'Department', 'Emp ID']);

  if ($is_admin) {
    $stmt = $pdo->query("SELECT * FROM email_info ORDER BY id ASC");
  } elseif ($factory_name) {
    $stmt = $pdo->prepare("SELECT * FROM email_info WHERE company = ? ORDER BY id ASC");
    $stmt->execute([$factory_name]);
  }

  foreach ($stmt as $row) {
    fputcsv($output, $row);
  }
  fclose($output);
  exit;
}

// Fetch records
try {
  if ($is_admin) {
    $stmt = $pdo->query("SELECT * FROM email_info ORDER BY id DESC");
  } elseif ($factory_name) {
    $stmt = $pdo->prepare("SELECT * FROM email_info WHERE company = ? ORDER BY id DESC");
    $stmt->execute([$factory_name]);
  }
  $records = $stmt->fetchAll();
} catch (PDOException $e) {
  $records = [];
  $message = "Database error: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8" />
  <title>Email Info</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet" />
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet" />
  <style>
    /* ONLY change the colors as requested */
    body {
      background-color: #f1f5f9 !important; /* Soft light grey/blue background */
      color: #1e293b !important; /* Deep modern text color */
    }
    
    h2 {
      color: #4f46e5 !important; /* Vibrant primary color for heading */
    }

    /* Update button colors using Bootstrap override patterns */
    .btn-secondary {
      background-color: #64748b !important;
      border-color: #64748b !important;
      color: white !important;
    }
    .btn-secondary:hover {
      background-color: #475569 !important;
      border-color: #475569 !important;
    }

    .btn-success {
      background-color: #10b981 !important;
      border-color: #10b981 !important;
      color: white !important;
    }
    .btn-success:hover {
      background-color: #059669 !important;
      border-color: #059669 !important;
    }

    .btn-primary {
      background-color: #4f46e5 !important;
      border-color: #4f46e5 !important;
      color: white !important;
    }
    .btn-primary:hover {
      background-color: #4338ca !important;
      border-color: #4338ca !important;
    }

    .btn-danger {
      background-color: #ef4444 !important;
      border-color: #ef4444 !important;
      color: white !important;
    }
    .btn-danger:hover {
      background-color: #dc2626 !important;
      border-color: #dc2626 !important;
    }

    /* Change table header color */
    .table-dark th {
      background-color: #1e293b !important; /* Dark modern grey */
      color: #f8fafc !important;
    }

    /* Alert color */
    .alert-info {
      background-color: #e0e7ff !important;
      color: #3730a3 !important;
      border-color: #c7d2fe !important;
    }
  </style>
</head>

<body>
  <div class="container py-4">

    <!-- Back to Dashboard Button -->
    <a href="dashboard.php" class="btn btn-secondary mb-3">
      <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
    </a>

    <!-- Centered Title -->
    <h2 class="mb-4 text-center">Email Info List</h2>

    <!-- Success/Info Message -->
    <?php if (!empty($message)): ?>
      <div id="messageAlert" class="alert alert-info"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <?php if ($is_admin): ?>
      <form method="POST" class="row g-3 mb-5">
        <input type="hidden" name="id" id="id" />
        <div class="col-md-4">
          <label for="company" class="form-label">Company</label>
          <input type="text" class="form-control" name="company" id="company" required />
        </div>
        <div class="col-md-4">
          <label for="email" class="form-label">Email</label>
          <input type="email" class="form-control" name="email" id="email" required />
        </div>
        <div class="col-md-4">
          <label for="name" class="form-label">Name</label>
          <input type="text" class="form-control" name="name" id="name" />
        </div>
        <div class="col-md-4">
          <label for="designation" class="form-label">Designation</label>
          <input type="text" class="form-control" name="designation" id="designation" />
        </div>
        <div class="col-md-4">
          <label for="department" class="form-label">Department</label>
          <input type="text" class="form-control" name="department" id="department" />
        </div>
        <!-- emp_id input removed as per your request -->
        <div class="col-12">
          <button type="submit" class="btn btn-success">
            <i class="fas fa-save me-1"></i> Save
          </button>
        </div>
      </form>
    <?php endif; ?>

    <div class="d-flex justify-content-end mb-3 gap-2 align-items-center flex-wrap">
      <?php if ($is_admin): ?>
        <form method="POST" onsubmit="return confirm('Are you sure to delete ALL records?');" style="margin-bottom: 0;">
          <input type="hidden" name="delete_all" value="1" />
          <button type="submit" class="btn btn-danger">
            <i class="fas fa-trash me-1"></i> Delete All
          </button>
        </form>

        <!-- Upload XLSX Button triggers modal -->
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#uploadXlsxModal">
          <i class="fas fa-upload me-1"></i> Upload XLSX
        </button>

        <!-- Modal -->
        <div class="modal fade" id="uploadXlsxModal" tabindex="-1" aria-labelledby="uploadXlsxModalLabel" aria-hidden="true">
          <div class="modal-dialog">
            <form method="POST" enctype="multipart/form-data" class="modal-content">
              <div class="modal-header">
                <h5 class="modal-title" id="uploadXlsxModalLabel">Upload XLSX File</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>
              <div class="modal-body">
                <input type="file" name="xlsx_file" class="form-control" accept=".xlsx" required />
                <small class="text-muted mt-2 d-block">
                  XLSX must have columns: <strong>company,email,name,designation,department</strong> (first row header)
                </small>
              </div>
              <div class="modal-footer">
                <button type="submit" name="upload_xlsx" class="btn btn-success">Upload XLSX</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
              </div>
            </form>
          </div>
        </div>
      <?php endif; ?>

      <a href="?export=csv" class="btn btn-primary">
        <i class="fas fa-file-csv me-1"></i> Export CSV
      </a>
    </div>

    <div class="table-responsive">
      <table class="table table-bordered table-striped align-middle">
        <thead class="table-dark">
          <tr>
            <th>ID</th>
            <th>Company</th>
            <th>Email</th>
            <th>Name</th>
            <th>Designation</th>
            <th>Department</th>
            <th>Emp ID</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($records as $row): ?>
            <tr>
              <td><?= $row['id'] ?></td>
              <td><?= htmlspecialchars($row['company']) ?></td>
              <td><?= htmlspecialchars($row['email']) ?></td>
              <td><?= htmlspecialchars($row['name']) ?></td>
              <td><?= htmlspecialchars($row['designation']) ?></td>
              <td><?= htmlspecialchars($row['department']) ?></td>
              <td><?= $row['emp_id'] ?></td>
              <td>
                <?php if ($is_admin): ?>
                  <button
                    class="btn btn-sm btn-primary"
                    onclick='editRow(<?= json_encode($row, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)'>
                    Edit
                  </button>
                  <a
                    href="email_info.php?delete_id=<?= $row['id'] ?>"
                    class="btn btn-sm btn-danger"
                    onclick="return confirm('Are you sure you want to delete this record?');">
                    Delete
                  </a>
                <?php else: ?>
                  <span class="text-muted">View Only</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // Fade out message after 3 seconds (3000 ms)
    window.addEventListener('DOMContentLoaded', () => {
      const messageAlert = document.getElementById('messageAlert');
      if (messageAlert) {
        setTimeout(() => {
          messageAlert.style.transition = 'opacity 0.5s ease';
          messageAlert.style.opacity = '0';
          setTimeout(() => messageAlert.remove(), 500); // remove from DOM after fade out
        }, 3000);
      }
    });

    function editRow(row) {
      document.getElementById('id').value = row.id;
      document.getElementById('company').value = row.company;
      document.getElementById('email').value = row.email;
      document.getElementById('name').value = row.name;
      document.getElementById('designation').value = row.designation;
      document.getElementById('department').value = row.department;
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }
  </script>
</body>

</html>
