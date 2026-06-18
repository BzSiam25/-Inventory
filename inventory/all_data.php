<?php
include 'config.php';

// Get item (table name)
$item = isset($_GET['item']) ? $_GET['item'] : '';
if (!$item) {
  echo "No item selected.";
  exit;
}

// Pagination setup
$items_per_page = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $items_per_page;

try {
  // Fetch column names
  $stmt = $pdo->query("SHOW COLUMNS FROM `$item`");
  $columns = [];
  while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $field = $row['Field'];
    if (!in_array($field, ['delete_flag', 'scrap_flag', 'transfer_flag', 'location'])) {
      $columns[] = $field;
    }
  }

  // Get total number of records
  $count_stmt = $pdo->query("SELECT COUNT(*) FROM `$item`");
  $total_rows = $count_stmt->fetchColumn();
  $total_pages = ceil($total_rows / $items_per_page);

  // Fetch data
  $placeholders = implode(', ', array_map(fn($col) => "`$col`", $columns));
  $data_stmt = $pdo->prepare("SELECT $placeholders FROM `$item` LIMIT :offset, :limit");
  $data_stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
  $data_stmt->bindValue(':limit', $items_per_page, PDO::PARAM_INT);
  $data_stmt->execute();
  $data = $data_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
  echo "Error: " . $e->getMessage();
  exit;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>All Table Data</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />
  <link rel="stylesheet" href="css/all.css">
  <style>
    body {
        overflow-x: hidden !important;
        overflow-y: auto !important;
        height: auto !important;
        min-height: 100vh !important;
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
      }

    body > div {
      height: 100% !important;
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      display: flex !important;
      flex-direction: column !important;
      box-sizing: border-box !important;
      overflow: hidden !important;
    }

    body > div > * {
      flex-shrink: 0 !important;
    }

    .view-table-container,
    .table-responsive {
      flex: 1 1 auto !important;
      min-height: 0 !important;
      max-height: 60vh !important;
      width: 100% !important;
      display: block !important;
      overflow-x: auto !important;
      overflow-y: auto !important;
      margin-bottom: 2.5rem !important;
      border: 1px solid #edf2f7;
      border-radius: 15px;
      box-shadow: 0 4px 20px rgba(0,0,0,0.05);
      -webkit-overflow-scrolling: touch !important;
      box-sizing: border-box !important;
    }
    
    .view-table,
    .table {
      width: 100% !important;
      min-width: max-content !important;
      border-collapse: separate !important;
      border-spacing: 0 !important;
    }
    
    .view-table th, .view-table td,
    .table th, .table td {
      white-space: normal !important;
    }

    .table thead tr {
      position: sticky;
      top: 0;
      z-index: 10;
    }

    .header-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
    }

    .header-title {
      flex-grow: 1;
      text-align: center;
      margin-bottom: 0;
    }
  
/* Unified Table Header Styling - sticky + brand colour */
.view-table thead th, .table thead th, .edit-table thead th, table thead th {
    position: sticky !important;
    top: 0 !important;
    z-index: 100 !important;
    background-color: #4a0e4e !important;
    background: #4a0e4e !important;
    color: #ffffff !important;
    border-bottom: none !important;
    box-shadow: 0 2px 3px rgba(0,0,0,0.3) !important;
}



/* Unified Global Scrollbar - Support for all containers and directions */
::-webkit-scrollbar {
    width: 10px !important;
    height: 10px !important;
}
::-webkit-scrollbar-track {
    background: #f1f5f9 !important;
    border-radius: 5px !important;
}
::-webkit-scrollbar-thumb {
    background-color: #5a6268 !important;
    border-radius: 5px !important;
    border: 2px solid #f1f5f9 !important;
}
/* Firefox Support */
* {
    scrollbar-width: thin !important;
    scrollbar-color: #5a6268 #f1f5f9 !important;
}


/* Unified Search Button Styling */
.search-form button,
.search-container .btn,
.search-container form button,
.search-btn,
.search-btn-pill,
.search-btn-modern,
.search-container button,
.search-container .btn-primary {
    background-color: #5a6268 !important;
    background: #5a6268 !important;
    border-color: #5a6268 !important;
    color: #ffffff !important;
}

/* ===== GLOBAL TABLE LAYOUT RESET (authoritative override) ===== */
/* 1. Stop outer page from horizontally scrolling */
body, .main-content, .container-fluid {
  overflow-x: hidden !important;
}
/* 2. Strictly bound the table container and fix its scrollbars */
.view-table-container {
  width: 100% !important;
  max-width: 100% !important;
  height: auto !important;
  max-height: 75vh !important;
  overflow-x: auto !important;
  overflow-y: auto !important;
  display: block !important;
  padding: 0 !important;
  margin: 0 auto 1.5rem auto !important;
  box-sizing: border-box !important;
  border: 1px solid #e5e7eb !important;
  border-radius: 8px !important;
}
/* 3. Force the table to behave normally inside the container */
.view-table, .table {
  width: 100% !important;
  min-width: max-content !important;
  margin: 0 !important;
  border-collapse: collapse !important;
  display: table !important;
  table-layout: auto !important;
}</style>
</head>

<body>
  <div class="container my-5">
    <div class="header-row mb-4">
      <a href="dashboard.php" class="btn btn-secondary me-auto">
        <i class="fas fa-arrow-left"></i> Back
      </a>
      <h3 class="header-title">Data from Table: <strong><?= htmlspecialchars($item ?? '') ?></strong></h3>
      <div class="text-end">
        <span class="badge bg-primary fs-6">Total: <?= $total_rows ?></span>
      </div>
    </div>

    <div class="table-responsive">
      <table class="table table-bordered table-hover">
        <thead>
          <tr>
            <?php foreach ($columns as $col): ?>
              <th><?= htmlspecialchars($col) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($data as $row): ?>
            <tr>
              <?php foreach ($columns as $col): ?>
                <td><?= $row[$col] !== null ? htmlspecialchars($row[$col]) : ' ' ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Pagination -->
    <nav aria-label="Page navigation">
      <ul class="pagination justify-content-center">
        <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
          <a class="page-link" href="?item=<?= urlencode($item) ?>&page=<?= $page - 1 ?>" aria-label="Previous">
            <span aria-hidden="true">&laquo;</span>
          </a>
        </li>

        <?php
        $visible_pages = 3;
        $start = max(1, $page - 1);
        $end = min($total_pages, $start + $visible_pages - 1);

        if ($start > 1) {
          echo '<li class="page-item"><a class="page-link" href="?item=' . urlencode($item) . '&page=1">1</a></li>';
          if ($start > 2) {
            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
          }
        }

        for ($i = $start; $i <= $end; $i++): ?>
          <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
            <a class="page-link" href="?item=<?= urlencode($item) ?>&page=<?= $i ?>"><?= $i ?></a>
          </li>
        <?php endfor;

        if ($end < $total_pages) {
          if ($end < $total_pages - 1) {
            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
          }
          echo '<li class="page-item"><a class="page-link" href="?item=' . urlencode($item) . '&page=' . $total_pages . '">' . $total_pages . '</a></li>';
        }
        ?>

        <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
          <a class="page-link" href="?item=<?= urlencode($item) ?>&page=<?= $page + 1 ?>" aria-label="Next">
            <span aria-hidden="true">&raquo;</span>
          </a>
        </li>
      </ul>
    </nav>
  </div>
</body>

</html>