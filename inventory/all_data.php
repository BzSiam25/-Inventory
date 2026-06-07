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
    .table-responsive {
      max-height: 70vh;
      overflow-y: auto;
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
  </style>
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