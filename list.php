<?php
// Include the database connection
include('config.php');

session_start();
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}
$emp_id = $_SESSION['emp_id'];

$factory_names = [
  'HO' => 'Head Office',
  'STML' => 'Shohagpur Textiles Mills LTD.',
  'KSML' => 'Karim Spinning Mills LTD.',
  'KTL' => 'Karim Textile LTD.',
  'PFL' => 'Purbani Fabrics LTD.',
  'PYDL' => 'Purbani Yarn Dyeing LTD.',
  'PRSL' => 'Purbani Rotor Spinning LTD.',
  'PSSL' => 'Purbani Synthetic Spinning LTD.',
  'PFS' => 'Purbani Fashion LTD.',
];

// Get the company code from the request
$company_code = isset($_GET['company']) ? $_GET['company'] : '';
//$company = $_GET['company']; // 'HO' in this case
$short_code = $company_code;

// Get the full company name dynamically
$company_name = isset($factory_names[$company_code]) ? $factory_names[$company_code] : 'Unknown Company';

$message = "";
$alert_type = "";

// Retrieve the action parameter from the URL
$action = isset($_GET['action']) ? htmlspecialchars($_GET['action']) : 'entry'; // Default to 'entry' if no action is passed

$category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
$table_name = strtolower($category);

if ($action == 'entry' && $_SERVER["REQUEST_METHOD"] == "POST") {
    $item_name = $_POST['item_name'];
    $short_name = $_POST['short_name'];

    $last_id_stmt = $pdo->prepare("SELECT MAX(id) AS last_id FROM $table_name");
    $last_id_stmt->execute();
    $last_id_row = $last_id_stmt->fetch(PDO::FETCH_ASSOC);
    $new_id = ($last_id_row['last_id'] ?? 0) + 1;

    $sql = "INSERT INTO $table_name (id, item_name, short_name) VALUES (:id, :item_name, :short_name)";
    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':id', $new_id, PDO::PARAM_INT);
    $stmt->bindParam(':item_name', $item_name);
    $stmt->bindParam(':short_name', $short_name);

    if ($stmt->execute()) {
        $_SESSION['message'] = "New record created successfully.";
        $_SESSION['alert_type'] = "success";
    } else {
        $_SESSION['message'] = "Error: " . $stmt->errorInfo()[2];
        $_SESSION['alert_type'] = "danger";
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['short_name']) && isset($_POST['item_name'])) {
    try {
        $sql = "UPDATE $table_name SET short_name = :short_name WHERE item_name = :item_name";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':short_name', $_POST['short_name']);
        $stmt->bindParam(':item_name', $_POST['item_name']);
        if ($stmt->execute()) {
            $_SESSION['message'] = "Record updated successfully.";
            $_SESSION['alert_type'] = "success";
        }
    } catch (Exception $e) {
        $_SESSION['message'] = "Error updating record: " . $e->getMessage();
        $_SESSION['alert_type'] = "danger";
    }
}

try {
    $records_per_page = 20;
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    if($page < 1) $page = 1;
    $offset = ($page - 1) * $records_per_page;
    $search = isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '';

    if ($search) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM $table_name WHERE item_name LIKE :search OR short_name LIKE :search");
        $stmt->bindValue(':search', "%" . $search . "%");
    } else {
        $stmt = $pdo->query("SELECT COUNT(*) FROM $table_name");
    }
    $stmt->execute();
    $total_items = $stmt->fetchColumn();
    $total_pages = ceil($total_items / $records_per_page);

    if ($search) {
        $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE item_name LIKE :search OR short_name LIKE :search ORDER BY id ASC LIMIT :offset, :limit");
        $stmt->bindValue(':search', "%" . $search . "%");
    } else {
        $stmt = $pdo->prepare("SELECT * FROM $table_name ORDER BY id ASC LIMIT :offset, :limit");
    }
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
    $stmt->execute();
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $items = [];
    $total_items = 0;
    $total_pages = 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Master List Management</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <style>
        :root {
            --bg-color: #F5F7FA;
            --card-bg: #FFFFFF;
            --primary: #2563EB;
            --primary-hover: #1D4ED8;
            --text-main: #111827;
            --text-muted: #6B7280;
            --border-color: #E5E7EB;
            --hover-bg: #F9FAFB;
            --success-bg: #DEF7EC;
            --success-text: #03543F;
            --spacing: 24px;
            --radius: 16px;
        }

        body {
            font-family: 'Inter', sans-serif !important;
            background-color: var(--bg-color) !important;
            margin: 0 !important;
            padding: 0 !important;
            color: var(--text-main);
            overflow-x: hidden !important;
            overflow-y: auto !important;
        }

        .mdm-layout {
            padding: var(--spacing);
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            flex-direction: column;
            gap: var(--spacing);
        }

        /* HEADER */
        .mdm-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .mdm-title-group h1 {
            font-size: 24px;
            font-weight: 700;
            margin: 0 0 4px 0;
            color: var(--text-main);
        }

        .mdm-title-group p {
            font-size: 14px;
            color: var(--text-muted);
            margin: 0;
        }

        .mdm-header-actions {
            display: flex;
            gap: 12px;
        }

        .mdm-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            background: white;
            border: 1px solid var(--border-color);
            color: var(--text-main);
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s;
        }

        .mdm-btn:hover {
            background: var(--hover-bg);
            border-color: #D1D5DB;
            color: var(--text-main);
        }

        .mdm-btn-primary {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .mdm-btn-primary:hover {
            background: var(--primary-hover);
            color: white;
            border-color: var(--primary-hover);
        }

        /* SUMMARY CARDS */
        .mdm-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: var(--spacing);
        }

        .mdm-card {
            background: var(--card-bg);
            border-radius: var(--radius);
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            display: flex;
            flex-direction: column;
        }

        .mdm-card-title {
            font-size: 13px;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 8px;
        }

        .mdm-card-value {
            font-size: 28px;
            font-weight: 700;
            color: var(--text-main);
        }

        /* TOOLBAR */
        .mdm-toolbar {
            background: var(--card-bg);
            border-radius: var(--radius);
            padding: 16px 24px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        .mdm-search-form {
            display: flex;
            flex: 1;
            min-width: 300px;
            gap: 12px;
        }

        .mdm-search-input {
            position: relative;
            flex: 1;
        }

        .mdm-search-input i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #9CA3AF;
        }

        .mdm-search-input input {
            width: 100%;
            padding: 10px 16px 10px 38px;
            border-radius: 8px;
            border: 1px solid var(--border-color);
            font-size: 14px;
            outline: none;
            transition: all 0.2s;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }

        .mdm-search-input input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37,99,235,0.1);
        }

        /* GRID */
        .mdm-grid-container {
            background: var(--card-bg);
            border-radius: var(--radius);
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        .mdm-grid-scroll {
            overflow-x: auto;
            max-height: calc(100vh - 450px);
            min-height: 400px;
        }

        .mdm-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            text-align: left;
        }

        .mdm-grid th {
            position: sticky;
            top: 0;
            background: #F9FAFB;
            padding: 14px 24px;
            font-size: 13px;
            font-weight: 600;
            color: #374151;
            border-bottom: 1px solid var(--border-color);
            z-index: 10;
            white-space: nowrap;
        }

        .mdm-grid td {
            padding: 12px 24px;
            font-size: 14px;
            border-bottom: 1px solid #F3F4F6;
            vertical-align: middle;
            color: var(--text-main);
        }

        .mdm-grid tr {
            transition: background-color 0.2s;
        }

        .mdm-grid tr:hover {
            background-color: var(--hover-bg);
        }

        .mdm-grid tr:last-child td {
            border-bottom: none;
        }

        /* INLINE EDITING */
        .mdm-inline-input {
            border: 1px solid transparent;
            background: transparent;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 14px;
            width: 100%;
            color: inherit;
            font-family: 'Inter', sans-serif;
            transition: all 0.2s;
            box-sizing: border-box;
        }

        .mdm-inline-input:hover:not([readonly]) {
            background: #F3F4F6;
            border-color: #D1D5DB;
        }

        .mdm-inline-input:focus:not([readonly]) {
            border-color: var(--primary);
            background: white;
            outline: none;
            box-shadow: 0 0 0 3px rgba(37,99,235,0.1);
        }

        .mdm-inline-input[readonly] {
            pointer-events: none;
            color: var(--text-muted);
            padding-left: 0;
        }

        /* STATUS BADGE */
        .mdm-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 600;
        }

        .mdm-badge-active {
            background: var(--success-bg);
            color: var(--success-text);
        }

        /* ACTIONS */
        .mdm-row-actions {
            display: flex;
            gap: 8px;
            opacity: 0;
            visibility: hidden;
            transition: all 0.2s;
        }

        .mdm-grid tr.is-modified .mdm-row-actions {
            opacity: 1;
            visibility: visible;
        }

        .mdm-btn-sm {
            padding: 6px 12px;
            font-size: 13px;
        }
        
        .mdm-btn-success {
            background: #10B981;
            color: white;
            border: none;
        }
        .mdm-btn-success:hover {
            background: #059669;
        }

        /* PAGINATION */
        .mdm-pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 24px;
            border-top: 1px solid var(--border-color);
            background: white;
        }

        .mdm-page-info {
            font-size: 14px;
            color: var(--text-muted);
        }

        .mdm-page-controls {
            display: flex;
            gap: 4px;
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .mdm-page-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 32px;
            height: 32px;
            border-radius: 6px;
            border: 1px solid var(--border-color);
            background: white;
            color: var(--text-main);
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s;
        }

        .mdm-page-btn:hover:not(.disabled) {
            background: var(--hover-bg);
            border-color: #D1D5DB;
            color: var(--text-main);
        }

        .mdm-page-btn.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .mdm-page-btn.disabled {
            opacity: 0.5;
            cursor: not-allowed;
            pointer-events: none;
        }

        /* FLASH MESSAGE */
        .mdm-alert {
            padding: 16px;
            border-radius: 8px;
            margin-bottom: var(--spacing);
            font-size: 14px;
            font-weight: 500;
        }
        .mdm-alert-success { background: #DEF7EC; color: #03543F; border: 1px solid #9AE6B4; }
        .mdm-alert-danger { background: #FDE8E8; color: #9B1C1C; border: 1px solid #F8B4B4; }

        @media (max-width: 768px) {
            .mdm-header { flex-direction: column; gap: 16px; }
            .mdm-toolbar { flex-direction: column; align-items: stretch; }
            .mdm-pagination { flex-direction: column; gap: 16px; }
            .mdm-page-info { text-align: center; }
        }
    </style>
</head>
<body>
    <div class="mdm-layout">
        
        <?php if (isset($_SESSION['message'])): ?>
            <div class="mdm-alert mdm-alert-<?php echo $_SESSION['alert_type'] === 'danger' ? 'danger' : 'success'; ?>" id="flashMessage">
                <?php echo $_SESSION['message']; ?>
            </div>
            <?php unset($_SESSION['message'], $_SESSION['alert_type']); ?>
        <?php endif; ?>

        <!-- HEADER -->
        <div class="mdm-header">
            <div class="mdm-title-group">
                <h1>Master List Management</h1>
                <p>Manage lookup values for inventory assets across all companies.</p>
            </div>
            <div class="mdm-header-actions">
                <button class="mdm-btn" onclick="window.location.reload()"><i class="fa fa-sync-alt"></i> Refresh</button>
                <button class="mdm-btn"><i class="fa fa-file-export"></i> Export</button>
                <?php if ($action !== 'entry'): ?>
                    <a href="?company=<?php echo urlencode($company_code); ?>&action=entry&category=<?php echo urlencode($category); ?>" class="mdm-btn mdm-btn-primary">
                        <i class="fa fa-plus"></i> Add Item
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($action == 'entry'): ?>
            <!-- ENTRY FORM -->
            <div class="mdm-grid-container" style="padding: 32px;">
                <form action="list.php?action=entry&company=<?php echo urlencode($company_code); ?>&category=<?php echo urlencode($category); ?>" method="POST">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 24px;">
                        <div>
                            <label style="display: block; font-size: 13px; font-weight: 600; color: var(--text-muted); margin-bottom: 8px;">Item Name</label>
                            <input type="text" class="mdm-inline-input" style="border: 1px solid var(--border-color); background: white;" name="item_name" required>
                        </div>
                        <div>
                            <label style="display: block; font-size: 13px; font-weight: 600; color: var(--text-muted); margin-bottom: 8px;">Short Name</label>
                            <input type="text" class="mdm-inline-input" style="border: 1px solid var(--border-color); background: white;" name="short_name" required>
                        </div>
                    </div>
                    <div style="display: flex; gap: 12px;">
                        <a href="item.php?company=<?php echo urlencode($short_code); ?>&action=edit" class="mdm-btn" target="_parent">Cancel</a>
                        <button type="submit" class="mdm-btn mdm-btn-primary">Save Item</button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

            <?php
            // Logic for calculating pagination metrics if in view/edit mode
            // Ensure variables exist
            if (!isset($total_items)) {
                $table_name_safe = strtolower($category);
                $ti_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM $table_name_safe");
                $ti_stmt->execute();
                $total_items = $ti_stmt->fetch()['total'];
            }
            ?>

            <!-- SUMMARY CARDS -->
            <div class="mdm-cards">
                <div class="mdm-card">
                    <span class="mdm-card-title">Total Items</span>
                    <span class="mdm-card-value"><?php echo isset($total_items) ? $total_items : '0'; ?></span>
                </div>
                <div class="mdm-card">
                    <span class="mdm-card-title">Category</span>
                    <span class="mdm-card-value" style="font-size: 20px; line-height: 32px;"><?php echo htmlspecialchars($category); ?></span>
                </div>
                <div class="mdm-card">
                    <span class="mdm-card-title">Last Updated</span>
                    <span class="mdm-card-value" style="font-size: 20px; line-height: 32px;">Today</span>
                </div>
                <div class="mdm-card">
                    <span class="mdm-card-title">Active Records</span>
                    <span class="mdm-card-value"><?php echo isset($total_items) ? $total_items : '0'; ?></span>
                </div>
            </div>

            <!-- TOOLBAR -->
            <div class="mdm-toolbar">
                <form class="mdm-search-form" action="list.php" method="GET">
                    <div class="mdm-search-input">
                        <i class="fa fa-search"></i>
                        <input type="text" placeholder="Search items..." name="search" value="<?php echo htmlspecialchars($search ?? ''); ?>">
                    </div>
                    <input type="hidden" name="action" value="<?php echo htmlspecialchars($action); ?>">
                    <input type="hidden" name="company" value="<?php echo htmlspecialchars($company_code); ?>">
                    <input type="hidden" name="category" value="<?php echo htmlspecialchars($category); ?>">
                    <button type="submit" class="mdm-btn mdm-btn-primary">Search</button>
                    <?php if(!empty($search)): ?>
                        <a href="list.php?action=<?php echo htmlspecialchars($action); ?>&company=<?php echo urlencode($company_code); ?>&category=<?php echo urlencode($category); ?>" class="mdm-btn">Reset</a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- GRID -->
            <div class="mdm-grid-container">
                <div class="mdm-grid-scroll">
                    <table class="mdm-grid">
                        <thead>
                            <tr>
                                <th>Item Name</th>
                                <th>Short Name</th>
                                <th>Last Modified</th>
                                <th>Status</th>
                                <?php if($action == 'edit'): ?>
                                    <th style="width: 120px;">Actions</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (isset($items) && is_array($items)): foreach ($items as $item): ?>
                                <tr class="mdm-row">
                                    <?php if ($action == 'edit'): ?>
                                    <form action="list.php?action=edit&company=<?php echo urlencode($company_code); ?>&category=<?php echo urlencode($category); ?>" method="POST">
                                        <td>
                                            <input type="text" class="mdm-inline-input" name="item_name" value="<?php echo htmlspecialchars($item['item_name']); ?>" readonly>
                                        </td>
                                        <td>
                                            <input type="text" class="mdm-inline-input js-watch-input" name="short_name" value="<?php echo htmlspecialchars($item['short_name']); ?>" data-original="<?php echo htmlspecialchars($item['short_name']); ?>" required>
                                        </td>
                                        <td>
                                            <span style="color: var(--text-muted); font-size: 13px;"><?php echo isset($item["updated_at"]) ? date("d M Y, h:i A", strtotime($item["updated_at"])) : "N/A"; ?></span>
                                        </td>
                                        <td>
                                            <span class="mdm-badge mdm-badge-active">Active</span>
                                        </td>
                                        <td>
                                            <div class="mdm-row-actions">
                                                <button type="button" class="mdm-btn mdm-btn-sm js-cancel-btn">Cancel</button>
                                                <button type="submit" class="mdm-btn mdm-btn-primary mdm-btn-sm mdm-btn-success">Save</button>
                                            </div>
                                        </td>
                                    </form>
                                    <?php else: ?>
                                        <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                        <td><?php echo htmlspecialchars($item['short_name']); ?></td>
                                        <td><span style="color: var(--text-muted); font-size: 13px;"><?php echo isset($item["updated_at"]) ? date("d M Y, h:i A", strtotime($item["updated_at"])) : "N/A"; ?></span></td>
                                        <td><span class="mdm-badge mdm-badge-active">Active</span></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- PAGINATION -->
                <?php if(isset($total_pages) && $total_pages > 1): ?>
                <div class="mdm-pagination">
                    <div class="mdm-page-info">
                        <?php 
                        $start_idx = ($page - 1) * $records_per_page + 1;
                        $end_idx = min($page * $records_per_page, $total_items);
                        ?>
                        Showing <?php echo $start_idx; ?>–<?php echo $end_idx; ?> of <?php echo $total_items; ?> records
                    </div>
                    <ul class="mdm-page-controls">
                        <li>
                            <a class="mdm-page-btn <?php echo ($page <= 1) ? 'disabled' : ''; ?>" href="?action=<?php echo $action; ?>&page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&company=<?php echo urlencode($company_code); ?>&category=<?php echo urlencode($category); ?>">Previous</a>
                        </li>
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li>
                                <a class="mdm-page-btn <?php echo ($i == $page) ? 'active' : ''; ?>" href="?action=<?php echo $action; ?>&page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&company=<?php echo urlencode($company_code); ?>&category=<?php echo urlencode($category); ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li>
                            <a class="mdm-page-btn <?php echo ($page >= $total_pages) ? 'disabled' : ''; ?>" href="?action=<?php echo $action; ?>&page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&company=<?php echo urlencode($company_code); ?>&category=<?php echo urlencode($category); ?>">Next</a>
                        </li>
                    </ul>
                </div>
                <?php endif; ?>
            </div>
    </div>

    <script>
        document.addEventListener("DOMContentLoaded", () => {
            const flashMessage = document.getElementById("flashMessage");
            if (flashMessage) {
                setTimeout(() => {
                    flashMessage.style.opacity = '0';
                    setTimeout(() => flashMessage.style.display = 'none', 300);
                }, 3000);
            }

            // Inline editing script
            document.querySelectorAll('.mdm-row').forEach(row => {
                const inputs = row.querySelectorAll('.js-watch-input');
                const cancelBtn = row.querySelector('.js-cancel-btn');
                
                if(!inputs.length) return;

                const checkChanges = () => {
                    let isModified = false;
                    inputs.forEach(input => {
                        if(input.value !== input.getAttribute('data-original')) {
                            isModified = true;
                        }
                    });
                    if(isModified) {
                        row.classList.add('is-modified');
                    } else {
                        row.classList.remove('is-modified');
                    }
                };

                inputs.forEach(input => {
                    input.addEventListener('input', checkChanges);
                });

                if(cancelBtn) {
                    cancelBtn.addEventListener('click', () => {
                        inputs.forEach(input => {
                            input.value = input.getAttribute('data-original');
                        });
                        row.classList.remove('is-modified');
                    });
                }
            });
        });
    </script>
</body>
</html>



