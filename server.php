<?php
// Include the database connection
include('config.php');
include('custom_columns_helper.php');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}
$emp_id = $_SESSION['emp_id'];

// Ensure the logged-in user exists in the employee_info table to satisfy foreign key constraints
$check_emp = $pdo->prepare("SELECT COUNT(*) FROM employee_info WHERE emp_id = ?");
$check_emp->execute([$emp_id]);
if ($check_emp->fetchColumn() == 0) {
    $name = 'System User';
    $designation = 'Staff';
    $department = 'General';
    $company = 'HO';

    // Try to get info from admin table
    $get_admin = $pdo->prepare("SELECT name FROM admin WHERE emp_id = ?");
    $get_admin->execute([$emp_id]);
    $admin_row = $get_admin->fetch(PDO::FETCH_ASSOC);
    if ($admin_row) {
        $name = $admin_row['name'];
        $designation = 'Admin';
        $department = 'IT';
    } else {
        // Try to get info from users table
        $get_user = $pdo->prepare("SELECT name, department, factory_name FROM users WHERE emp_id = ?");
        $get_user->execute([$emp_id]);
        $user_row = $get_user->fetch(PDO::FETCH_ASSOC);
        if ($user_row) {
            $name = $user_row['name'];
            $department = $user_row['department'] ?: 'General';
            $company = $user_row['factory_name'] ?: 'HO';
        }
    }

    $insert_emp = $pdo->prepare("INSERT INTO employee_info (emp_id, name, designation, department, company) VALUES (?, ?, ?, ?, ?)");
    $insert_emp->execute([$emp_id, $name, $designation, $department, $company]);
}

$factory_names = get_factory_names();
$is_super_admin = is_super_admin();
$user_factory = get_user_company();

// Get the company code from the request
$company_code = isset($_POST['company']) ? trim($_POST['company']) : (isset($_POST['company_code']) ? trim($_POST['company_code']) : (isset($_GET['company']) ? trim($_GET['company']) : ''));

if (!$is_super_admin) {
    if (empty($company_code) || strcasecmp($company_code, $user_factory) !== 0) {
        $company_code = !empty($user_factory) ? $user_factory : 'STML';
    }
    $_GET['company'] = $company_code;
} elseif (empty($company_code)) {
    $company_code = 'HO';
}
$short_code = $company_code;

// Get the full company name dynamically
$company_name = isset($factory_names[$company_code]) ? $factory_names[$company_code] : 'Unknown Company';

$message = "";
$alert_type = "";
$serialNo = 1000; // Default starting serial number


// Retrieve the action parameter from the URL
$action = isset($_GET['action']) ? htmlspecialchars($_GET['action']) : 'entry';

$category = isset($_POST['category']) ? htmlspecialchars(trim($_POST['category'])) : (isset($_GET['category']) ? htmlspecialchars(trim($_GET['category'])) : 'server');
$table_name = get_table_for_category($pdo, $category);

$short_names = [];
if ($category) {
  try {
    $stmt = $pdo->prepare("SELECT short_name FROM categories WHERE slug = ? OR LOWER(REPLACE(REPLACE(name,' ','_'),'-','_')) = LOWER(?) LIMIT 1");
    $stmt->execute([$category, $category]);
    $sn = $stmt->fetchColumn();
    if ($sn) $short_names = [$sn];
  } catch (Exception $e) {
    $message = "Error fetching short names: " . $e->getMessage();
    $alert_type = "danger";
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cc_action'])) {
    $target_comp = !empty($_POST['company']) ? trim($_POST['company']) : $company_code;
    $target_cat = !empty($_POST['category']) ? trim($_POST['category']) : $category;
    $target_table = strtolower($target_cat);
    if ($_POST['cc_action'] === 'add_column') {
        $res = add_custom_column($pdo, $target_table, $_POST['cc_label'] ?? '', $_POST['cc_type'] ?? 'text', $target_comp, $_POST['cc_after'] ?? '');
        $_SESSION['message'] = $res[1];
        $_SESSION['alert_type'] = $res[0] ? 'success' : 'danger';
        header("Location: server.php?company=" . urlencode($target_comp) . "&action=entry&category=" . urlencode($target_cat));
        exit();
    }
    if ($_POST['cc_action'] === 'drop_column') {
        $res = drop_custom_column($pdo, $target_table, $_POST['cc_column'] ?? '', $target_comp);
        $_SESSION['message'] = $res[1];
        $_SESSION['alert_type'] = $res[0] ? 'success' : 'danger';
        $ret_action = (!empty($_POST['return_action']) && $_POST['return_action'] === 'entry') ? 'entry' : 'edit';
        $redirect_page = basename($_SERVER['PHP_SELF']);
        header("Location: {$redirect_page}?company=" . urlencode($target_comp) . "&action=" . urlencode($ret_action) . "&category=" . urlencode($target_cat));
        exit();
    }
}

if ($action == 'entry') {
  if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get form data and process it
    $company_code = $_POST['company_code'];
    $unique_code = $_POST['unique_code'];
    $category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
    $item_name = ucfirst(strtolower($category));
    $brand_model = $_POST['brand_model'];
    $specification = $_POST['specification'];
    $used_for = $_POST['used_for'];
    $installed_location = $_POST['installed_location'];
    $prd_serial_number = $_POST['prd_serial_number'];
    $purchase_from = $_POST['purchase_from'];
    $purchase_date = $_POST['purchase_date'];
    $warranty_period = $_POST['warranty_period'];
    $present_condition = $_POST['present_condition'];
    $comments = $_POST['comments'];
    $emp_id = $_SESSION['emp_id'];

    // Step 1: Query the database to get the last serial number
    $serialNo = function_exists('get_next_category_serial_no')
        ? get_next_category_serial_no($pdo, 'server', $company_code)
        : 1;

    // Step 2: Generate the Purbani Serial Number
    $purbani_serial_number = $company_code . '-' . $unique_code . '-' . $serialNo;

    // Step 3: Prepare SQL to insert data into the database
    $custom_data = collect_custom_post($pdo, 'server', $company_code);
    $extra_cols = '';
    $extra_placeholders = '';
    $extra_binds = [];
    foreach ($custom_data as $ccol => $cval) {
        $extra_cols .= ", `$ccol`";
        $extra_placeholders .= ", :$ccol";
        $extra_binds[":$ccol"] = $cval;
    }

    $sql = "INSERT INTO server (company_code, unique_code, purbani_serial_number, item_name, brand_model, 
                                    specification, used_for, installed_location, prd_serial_number, 
                                    purchase_from, purchase_date, warranty_period, present_condition, comments, serial_no, emp_id, date_and_time$extra_cols) 
              VALUES (:company_code, :unique_code, :purbani_serial_number, :item_name, :brand_model, 
                      :specification, :used_for, :installed_location, :prd_serial_number, 
                      :purchase_from, :purchase_date, :warranty_period, :present_condition, :comments, :serial_no, :emp_id, NOW()$extra_placeholders)";

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':company_code', $company_code);
    $stmt->bindParam(':unique_code', $unique_code);
    $stmt->bindParam(':purbani_serial_number', $purbani_serial_number);
    $stmt->bindParam(':item_name', $item_name);
    $stmt->bindParam(':brand_model', $brand_model);
    $stmt->bindParam(':specification', $specification);
    $stmt->bindParam(':used_for', $used_for);
    $stmt->bindParam(':installed_location', $installed_location);
    $stmt->bindParam(':prd_serial_number', $prd_serial_number);
    $stmt->bindParam(':purchase_from', $purchase_from);
    $stmt->bindParam(':purchase_date', $purchase_date);
    $stmt->bindParam(':warranty_period', $warranty_period);
    $stmt->bindParam(':present_condition', $present_condition);
    $stmt->bindParam(':comments', $comments);
    $stmt->bindParam(':serial_no', $serialNo);
    $stmt->bindParam(':emp_id', $emp_id);

    // Bind custom column values
    foreach ($extra_binds as $ph => $bv) {
        $stmt->bindValue($ph, $bv);
    }

    try {
      if ($stmt->execute()) {
        $_SESSION['message'] = "New Record created successfully!";
        $_SESSION['alert_type'] = "success";

        // Auto Stock Out & Deduct Stock if item was assigned from Stock In
        handle_asset_assignment_stock_out($pdo, $category, $company_code, $_POST);

        if (!empty($purbani_serial_number)) {
            try {
                $pdo->prepare("UPDATE server SET present_condition = 'Assigned' WHERE purbani_serial_number = ? AND (present_condition = 'In Stock' OR present_condition IS NULL OR present_condition = '')")
                    ->execute([$purbani_serial_number]);
            } catch (Exception $ex) {}
        }
      } else {
        $_SESSION['message'] = "Error: " . $stmt->errorInfo()[2];
        $_SESSION['alert_type'] = "danger";
      }
    } catch (PDOException $e) {
      $_SESSION['message'] = "Database Error: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }
  }
} elseif (in_array($action, ['edit', 'transfer'])) {
  if (isset($_GET['delete'])) {
    try {
      $purbani_serial_number = $_GET['purbani_serial_number'];
      $company_code = $_GET['company'];
      $category = $_GET['category'];
      $table_name = get_table_for_category($pdo, $category);

      // Step 1: Select the item using purbani_serial_number
      $stmt = $pdo->prepare("SELECT * FROM `$table_name` WHERE purbani_serial_number = :purbani_serial_number");
      $stmt->execute([':purbani_serial_number' => $purbani_serial_number]);
      $item = $stmt->fetch(PDO::FETCH_ASSOC);

      if ($item) {
        // Step 2: Prepare for recycle_bin
        insert_binned_or_scrapped_record($pdo, 'recycle_bin', $item);

        // Step 3: Update main table to set delete_flag = 1
        $update_query = "UPDATE `$table_name` SET delete_flag = 1 WHERE purbani_serial_number = :purbani_serial_number";
        $update_stmt = $pdo->prepare($update_query);
        $update_stmt->execute([':purbani_serial_number' => $purbani_serial_number]);

        $_SESSION['message'] = "Record moved to Recycle Bin and marked as deleted in the main table!";
        $_SESSION['alert_type'] = "success";
      } else {
        $_SESSION['message'] = "Record not found!";
        $_SESSION['alert_type'] = "warning";
      }
    } catch (Exception $e) {
      $_SESSION['message'] = "Error deleting record: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }

    // Redirect to the edit page
    $redirect_url = "server.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category);
    header("Location: $redirect_url");
    exit;
  } elseif (isset($_GET['delete_all']) && $_GET['delete_all'] === 'true') {
    try {
      $company_code = $_GET['company'];
      $category = $_GET['category'];
      $table_name = get_table_for_category($pdo, $category);

      // Select all visible items for this company in this category
      $stmt = $pdo->prepare("SELECT * FROM `$table_name` 
          WHERE ((company_code = :company_code AND delete_flag = 0 AND transfer_flag = 0 AND scrap_flag = 0) 
          OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))");
      $stmt->execute([':company_code' => $company_code]);
      $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

      if (!empty($items)) {
        $pdo->beginTransaction();
        
        foreach ($items as $item) {
          $purbani_serial_number = $item['purbani_serial_number'];
          
          // Prepare the item for insertion into recycle_bin (remove unwanted flags)
          insert_binned_or_scrapped_record($pdo, 'recycle_bin', $item);

          // Update delete_flag = 1 in original table
          $update_query = "UPDATE `$table_name` SET delete_flag = 1 WHERE purbani_serial_number = :purbani_serial_number";
          $update_stmt = $pdo->prepare($update_query);
          $update_stmt->execute([':purbani_serial_number' => $purbani_serial_number]);
        }
        
        $pdo->commit();
        $_SESSION['message'] = "All records for this company moved to Recycle Bin successfully!";
        $_SESSION['alert_type'] = "success";
      } else {
        $_SESSION['message'] = "No records found to delete!";
        $_SESSION['alert_type'] = "warning";
      }
    } catch (Exception $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      $_SESSION['message'] = "Error deleting records: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }

    // Redirect to the edit page
    $redirect_url = "server.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category);
    header("Location: $redirect_url");
    exit;
  }
  if (isset($_POST['transfer']) && $_POST['transfer'] == 'true') {
    $purbani_serial_number = $_POST['purbani_serial_number'];
    $new_company_code = $_POST['new_location'];
    $table_name = get_table_for_category($pdo, $_GET['category'] ?? $category);
    $emp_id = $_SESSION['emp_id'];

    try {
      // 1. Fetch existing item
      $stmt = $pdo->prepare("SELECT * FROM `$table_name` WHERE purbani_serial_number = :purbani_serial_number");
      $stmt->execute([':purbani_serial_number' => $purbani_serial_number]);
      $item = $stmt->fetch(PDO::FETCH_ASSOC);

      if (!$item) {
        throw new Exception("Item not found.");
      }

      $old_company_code = $item['company_code'];
      $unique_code = $item['unique_code'];
      $serial_no = $item['serial_no'];
      $old_purbani_serial = $item['purbani_serial_number'];

      // 2. Generate new purbani_serial_number (keeping old serial_no)
      // Check if new purbani_serial_number already exists, and dynamically find an available serial_no
      $check = $pdo->prepare("SELECT COUNT(*) FROM `$table_name` WHERE purbani_serial_number = :psn");
      $exists = true;
      while ($exists) {
          $check->execute([':psn' => "$new_company_code-$unique_code-$serial_no"]);
          if ($check->fetchColumn() > 0) {
              $max_stmt = $pdo->prepare("SELECT MAX(serial_no) AS max_sn FROM `$table_name`");
              $max_stmt->execute();
              $max_result = $max_stmt->fetch();
              $max_sn = (int)($max_result['max_sn'] ?? 0);
              if ($max_sn >= $serial_no) {
                  $serial_no = $max_sn + 1;
              } else {
                  $serial_no++;
              }
          } else {
              $exists = false;
          }
      }
      $new_purbani_serial = "$new_company_code-$unique_code-$serial_no";

      // 3. Update item
      $update = $pdo->prepare("
            UPDATE `$table_name` SET 
                company_code = :new_company,
                purbani_serial_number = :new_purbani,
                location = :new_company,
                transfer_flag = 1
            WHERE purbani_serial_number = :old_purbani
        ");
      $update->execute([
        ':new_company' => $new_company_code,
        ':new_purbani' => $new_purbani_serial,
        ':old_purbani' => $old_purbani_serial
      ]);

      // 4. Insert transfer history
      $insert = $pdo->prepare("
            INSERT INTO transfer_history (
                transfer_date, from_company_code, to_location, category,
                purbani_serial_number, serial_no, emp_id
            ) VALUES (
                NOW(), :from_code, :to_code, :category,
                :old_purbani, :serial_no, :emp_id
            )
        ");
      $insert->execute([
        ':from_code' => $old_company_code,
        ':to_code' => $new_company_code,
        ':category' => $table_name,
        ':old_purbani' => $old_purbani_serial,
        ':serial_no' => $serial_no,
        ':emp_id' => $emp_id
      ]);

      // Redirect
      $_SESSION['message'] = "Asset transferred successfully to " . $new_company_code . ".";
      $_SESSION['alert_type'] = "success";
      $redir_query = $_GET;
      unset($redir_query['scrap']);
      unset($redir_query['delete']);
      header("Location: " . $_SERVER['PHP_SELF'] . "?" . http_build_query($redir_query));
      exit;
    } catch (Exception $e) {
      $_SESSION['message'] = "Transfer failed: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
      header("Location: " . $_SERVER['PHP_SELF'] . "?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category));
      exit;
    }
  } elseif (isset($_GET['scrap'])) {
    try {
      $purbani_serial_number = $_GET['purbani_serial_number'];
      $company_code = $_GET['company'];
      $category = $_GET['category'];
      $table_name = get_table_for_category($pdo, $category);

      // Step 1: Select the item from the original table (using only serial_no)
      $stmt = $pdo->prepare("SELECT * FROM `$table_name` WHERE purbani_serial_number = :purbani_serial_number");
      $stmt->execute([':purbani_serial_number' => $purbani_serial_number]);
      $item = $stmt->fetch(PDO::FETCH_ASSOC);

      if ($item) {
        // Remove unnecessary flags
        insert_binned_or_scrapped_record($pdo, 'scrap', $item, false);

        // Update scrap_flag in original table
        $update_query = "UPDATE `$table_name` SET scrap_flag = 1 WHERE purbani_serial_number = :purbani_serial_number";
        $update_stmt = $pdo->prepare($update_query);
        $update_stmt->execute([':purbani_serial_number' => $purbani_serial_number]);

        // Set success message in session
        $_SESSION['message'] = "Record moved to Scrap successfully!";
        $_SESSION['alert_type'] = "success";
      }
    } catch (Exception $e) {
      $_SESSION['message'] = "Error scrapping item: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }
    // Redirect to the edit page
    $redirect_url = "server.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category);
    header("Location: $redirect_url");
    exit;
  } elseif (isset($_GET['delete_all']) && $_GET['delete_all'] === 'true') {
    try {
      $company_code = $_GET['company'];
      $category = $_GET['category'];
      $table_name = get_table_for_category($pdo, $category);

      // Select all visible items for this company in this category
      $stmt = $pdo->prepare("SELECT * FROM `$table_name` 
          WHERE ((company_code = :company_code AND delete_flag = 0 AND transfer_flag = 0 AND scrap_flag = 0) 
          OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))");
      $stmt->execute([':company_code' => $company_code]);
      $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

      if (!empty($items)) {
        $pdo->beginTransaction();
        
        foreach ($items as $item) {
          $purbani_serial_number = $item['purbani_serial_number'];
          
          // Prepare the item for insertion into recycle_bin (remove unwanted flags)
          insert_binned_or_scrapped_record($pdo, 'recycle_bin', $item);

          // Update delete_flag = 1 in original table
          $update_query = "UPDATE `$table_name` SET delete_flag = 1 WHERE purbani_serial_number = :purbani_serial_number";
          $update_stmt = $pdo->prepare($update_query);
          $update_stmt->execute([':purbani_serial_number' => $purbani_serial_number]);
        }
        
        $pdo->commit();
        $_SESSION['message'] = "All records for this company moved to Recycle Bin successfully!";
        $_SESSION['alert_type'] = "success";
      } else {
        $_SESSION['message'] = "No records found to delete!";
        $_SESSION['alert_type'] = "warning";
      }
    } catch (Exception $e) {
      if ($pdo->inTransaction()) {
        $pdo->rollBack();
      }
      $_SESSION['message'] = "Error deleting records: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }

    // Redirect to the edit page
    $redirect_url = "server.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category);
    header("Location: $redirect_url");
    exit;
  } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {

      // Extract purbani_serial_number from POST data
      $purbani_serial_number = $_POST['purbani_serial_number'];

      // Fetch old record for edit history
      $old_stmt = $pdo->prepare("SELECT * FROM `$table_name` WHERE purbani_serial_number = :psn");
      $old_stmt->execute([':psn' => $purbani_serial_number]);
      $old_record = $old_stmt->fetch(PDO::FETCH_ASSOC);

      // Prepare the update statement
      $custom_data = collect_custom_post($pdo, 'server', $company_code);
      $extra_set = '';
      $extra_binds_u = [];
      foreach ($custom_data as $ccol => $cval) {
        $extra_set .= ", `$ccol` = :$ccol";
        $extra_binds_u[":$ccol"] = $cval;
      }

      $stmt = $pdo->prepare("UPDATE `$table_name` SET 
        company_code = :company_code,
        unique_code = :unique_code,
        item_name = :item_name,
        brand_model = :brand_model,
        specification = :specification,
        used_for = :used_for,
        installed_location = :installed_location,
        prd_serial_number = :prd_serial_number,
        purchase_from = :purchase_from,
        purchase_date = :purchase_date,
        warranty_period = :warranty_period,
        present_condition = :present_condition,
        comments = :comments$extra_set
        WHERE purbani_serial_number = :purbani_serial_number");

      // Bind custom column values
      foreach ($extra_binds_u as $ph => $bv) {
        $stmt->bindValue($ph, $bv);
      }

      // Execute the update
      $stmt->execute([
        ':company_code' => $_POST['company_code'],
        ':unique_code' => $_POST['unique_code'],
        ':item_name' => $_POST['item_name'],
        ':brand_model' => $_POST['brand_model'],
        ':specification' => $_POST['specification'],
        ':used_for' => $_POST['used_for'],
        ':installed_location' => $_POST['installed_location'],
        ':prd_serial_number' => $_POST['prd_serial_number'],
        ':purchase_from' => $_POST['purchase_from'],
        ':purchase_date' => $_POST['purchase_date'],
        ':warranty_period' => $_POST['warranty_period'],
        ':present_condition' => $_POST['present_condition'],
        ':comments' => $_POST['comments'],
        ':purbani_serial_number' => $purbani_serial_number
      ]);

      // Success message
      $_SESSION['message'] = "Record updated successfully!";
      $_SESSION['alert_type'] = "success";
      // Log edit history
      if ($old_record) {
        $changed_fields = [];
        foreach ($_POST as $key => $val) {
          if (in_array($key, ['existing_hw_history','editable_hw_entry','h_w_replace_history','last_entry_date','transfer','new_location','current_location'])) continue;
          if (isset($old_record[$key]) && (string)$old_record[$key] !== (string)$val) {
            $changed_fields[] = $key;
          }
        }
        if (!empty($changed_fields)) {
          $hist = $pdo->prepare("INSERT INTO edit_history (table_name, purbani_serial_number, company_code, old_data, new_data, changed_fields, edited_by) VALUES (:t, :p, :c, :old, :new, :ch, :e)");
          $hist->execute([':t' => $table_name, ':p' => $purbani_serial_number, ':c' => $old_record['company_code'] ?? '', ':old' => json_encode($old_record), ':new' => json_encode($_POST), ':ch' => implode(', ', $changed_fields), ':e' => $emp_id]);
        }
      }
    } catch (Exception $e) {
      // Error message
      $_SESSION['message'] = "Error updating record: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }
    header("Location: " . $_SERVER['PHP_SELF'] . "?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category));
    exit;
  }

  // Fetch records again after updating (for display purposes)
  try {
    // Check if a search term is provided
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';

    // Prepare query dynamically
    if (!empty($search)) {
        $clean_search = trim($search);
        
        $stmt = $pdo->prepare("SELECT * FROM `$table_name` 
            WHERE (purbani_serial_number = :exact_search
                OR prd_serial_number = :exact_search
                OR used_for = :exact_search)
            AND delete_flag = 0 AND (transfer_flag = 0 OR location = :company_code)");
            
        $stmt->bindValue(':exact_search', $clean_search, PDO::PARAM_STR);
        $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
    } else {
      $stmt = $pdo->prepare("SELECT * FROM `$table_name` 
            WHERE ((company_code = :company_code AND delete_flag = 0 AND transfer_flag = 0 AND scrap_flag = 0) 
            OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0)) ORDER BY serial_no");
      $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
    }

    // Execute the query
    $stmt->execute();
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC); // Fetch all records

  } catch (Exception $e) {
    $message = "Error fetching items: " . $e->getMessage();
    $alert_type = "danger";
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Item Entry Form</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg==" crossorigin="anonymous" referrerpolicy="no-referrer" />
  <link rel="stylesheet" href="css/all.css">
  <style>
    body {
        overflow-x: hidden !important;
        overflow-y: hidden !important;
        height: 100vh !important;
        min-height: 100vh !important;
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
      }

    /* Flex layout: container fills iframe, table grows to fill remaining space */
    body > div {
      height: 100% !important;
      width: 100% !important;
      max-width: 100% !important;
      min-width: 0 !important;
      display: flex !important;
      flex-direction: column !important;
      box-sizing: border-box !important;
      overflow: auto !important;
    }

    /* All direct children don't grow/shrink by default */
    body > div > * {
      flex-shrink: 0 !important;
    }

    .search-container-modern, .search-container {
      background: white !important;
      padding: 0.5rem 1rem !important;
      border-radius: 10px !important;
      margin-bottom: 0.25rem !important;
      box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05) !important;
      display: flex !important;
      justify-content: space-between !important;
      align-items: center !important;
      flex-wrap: nowrap !important;
      gap: 1rem !important;
    }
.view-table-container,
.table-container,
.edit-table-container,
.editable-container {
  min-height: 0 !important;
  max-height: 78vh !important;
  width: 100% !important;
  display: block !important;
  overflow-x: auto !important;
  overflow-y: auto !important;
  margin-bottom: 2.5rem !important;
  border: 1px solid #e5e7eb !important;
  border-radius: 8px !important;
  box-shadow: none !important;
  -webkit-overflow-scrolling: touch !important;
  box-sizing: border-box !important;
}

    .view-table,
    .table,
    .edit-table,
    .editable-table {
      width: 100% !important;
      min-width: max-content !important;
      border-collapse: separate !important;
      border-spacing: 0 !important;
    }

    .view-table th, .view-table td,
    .table th, .table td,
    .edit-table th, .edit-table td,
    .editable-table th, .editable-table td {
      white-space: normal !important;
      padding: 6px 10px !important; /* Made compact */
      font-size: 13px !important;
    }

/* Unified Table Header Styling — sticky + brand colour */
.view-table thead th, .table thead th, .edit-table thead th, table thead th {
    position: sticky !important;
    top: 0 !important;
    z-index: 100 !important;
    background-color: #0f172a !important;
    background: #0f172a !important;
    color: #ffffff !important;
    border-bottom: none !important;
    box-shadow: 0 2px 3px rgba(0,0,0,0.3) !important;
}

    .pagination {
      position: relative !important;
      z-index: 50 !important;
      margin-top: 0.25rem !important;
      margin-bottom: 0.25rem !important;
      display: flex;
      justify-content: center;
      flex-wrap: wrap;
      gap: 5px;
    }

    .text-center.mb-3 {
      margin-bottom: 0.25rem !important;
      font-size: 1.5rem !important;
    }

    .container, .container-fluid {
      padding-top: 0.5rem !important;
      padding-bottom: 0.25rem !important;
      max-width: 98% !important;
      width: 98% !important;
    }

/* Unified Global Scrollbar */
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

</style>
  <link rel="stylesheet" href="css/view_modern.css">

  <script>
    function handleOtherOption() {
      const dropdown = document.getElementById("unique_code");
      const inputField = document.getElementById("unique_code_input");

      if (dropdown.value === "Other") {
        dropdown.classList.add("d-none"); // Hide the dropdown
        inputField.classList.remove("d-none"); // Show the input field
        inputField.required = true; // Make input field required
        dropdown.removeAttribute("name"); // Remove the name to avoid sending dropdown value
        inputField.setAttribute("name", "unique_code"); // Set name to input field
      } else {
        inputField.classList.add("d-none"); // Hide the input field
        dropdown.classList.remove("d-none"); // Show the dropdown
        inputField.removeAttribute("required"); // Remove required attribute
        inputField.removeAttribute("name"); // Remove the name from input field
        dropdown.setAttribute("name", "unique_code"); // Restore name to dropdown
      }
    }
    document.addEventListener("DOMContentLoaded", () => {
      const flashMessage = document.getElementById("flashMessage");
      if (flashMessage) {
        setTimeout(() => {
          flashMessage.style.display = "none";
          var action = "<?php echo $action; ?>";
          const companyCode = "<?php echo $short_code; ?>";
          
        }, 3000);
      }
    });

    function downloadCSV() {
      const category = "<?= htmlspecialchars($category) ?>";
      const shortCode = "<?= htmlspecialchars($short_code) ?>";
      const searchQuery = "<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>";

      let url = `download_csv.php?category=${category}&short_code=${shortCode}`;
      if (searchQuery) {
        url += `&search=${encodeURIComponent(searchQuery)}`;
      }

      window.location.href = url; // Redirect to download the CSV file
    }

    function confirmDelete(purbaniSerialNo) {
      if (confirm('Are you sure you want to delete this item?')) {
        const urlParams = new URLSearchParams(window.location.search);
        const company = urlParams.get('company');
        const category = urlParams.get('category');

        if (!company || !category) {
          alert("Error: Company or category is missing!");
          return;
        }

        const deleteUrl = `server.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}&purbani_serial_number=${encodeURIComponent(purbaniSerialNo)}&delete=true`;
        window.location.href = deleteUrl;
      }
    }

    function confirmDeleteAll() {
      if (confirm('WARNING: Are you sure you want to delete ALL items currently visible for this company? They will be moved to the Recycle Bin.')) {
        const urlParams = new URLSearchParams(window.location.search);
        const company = urlParams.get('company');
        const category = urlParams.get('category');

        if (!company || !category) {
          alert("Error: Company or category is missing!");
          return;
        }

        const deleteUrl = `server.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}&delete_all=true`;
        window.location.href = deleteUrl;
      }
    }

    function confirmScrap(purbaniSerialNo) {
      if (confirm('Are you sure you want to Scrap this item?')) {
        const urlParams = new URLSearchParams(window.location.search);
        const company = urlParams.get('company');
        const category = urlParams.get('category');

        if (!company || !category) {
          alert("Error: Company or category is missing!");
          return;
        }

        const scrapUrl = `server.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}&purbani_serial_number=${encodeURIComponent(purbaniSerialNo)}&scrap=true`;

        window.location.href = scrapUrl;
      }
    }

    function openEditModal(item) {
      const map = {
        edit_company_code: 'company_code',
        edit_unique_code: 'unique_code',
        edit_serial_no: 'serial_no',
        edit_purbani_serial_number: 'purbani_serial_number',
        edit_prd_serial_number: 'prd_serial_number',
        edit_item_name: 'item_name',
        edit_brand_model: 'brand_model',
        edit_specification: 'specification',
        edit_used_for: 'used_for',
        edit_installed_location: 'installed_location',
        edit_purchase_from: 'purchase_from',
        edit_purchase_date: 'purchase_date',
        edit_warranty_period: 'warranty_period',
        edit_present_condition: 'present_condition',
        edit_comments: 'comments'
      };
      for (const [elId, key] of Object.entries(map)) {
        const el = document.getElementById(elId);
        if (el) el.value = (item[key] ?? '');
      }
      // Custom columns (prefixed with edit_custom_)
      document.querySelectorAll('[id^="edit_custom_"]').forEach(function (el) {
        const col = el.id.replace('edit_custom_', '');
        el.value = (item[col] ?? '');
      });
      const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('editItemModal'));
      modal.show();
    }
  </script>
</head>

<body>
  <?php $container_class = 'container py-2'; ?>
  <div class="<?= $container_class ?>">
    <?php include 'toast.php'; ?>




    <?php if ($action == 'entry'): ?>

      <!-- Add Custom Column Modal -->
      <div id="ccAddModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9999; align-items:center; justify-content:center;">
        <div style="background:#fff; border-radius:10px; padding:24px; width:min(420px, 92vw); box-shadow:0 10px 30px rgba(0,0,0,.2);">
          <h5 style="margin-bottom:16px;">Add New Column</h5>
          <form method="POST" action="server.php?company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&action=entry">
            <input type="hidden" name="cc_action" value="add_column">
            <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
            <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
            <div class="mb-3">
              <label class="form-label">Column Label</label>
              <input type="text" name="cc_label" class="form-control" placeholder="e.g. Warranty Expiry" required>
            </div>
            <div class="mb-3">
              <label class="form-label">Data Type</label>
              <select name="cc_type" class="form-select">
                <option value="text">Text</option>
                <option value="number">Number</option>
                <option value="date">Date</option>
              </select>
            </div>
            <div class="d-flex justify-content-end gap-2">
              <button type="button" class="btn btn-secondary" onclick="document.getElementById('ccAddModal').style.display='none';">Cancel</button>
              <button type="submit" class="btn btn-success">Add Column</button>
            </div>
          </form>
        </div>
      </div>

      <div class="item-entry-form-container">
        <form action="server.php?action=entry&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" method="POST">
            <div class="entry-form-grid">
              <?php include 'stock_in_autofill_card.php'; ?>
              <div class="form-floating">
                <select class="form-select" id="company_code" name="company_code" required>
                  <option value="" disabled selected></option>
                  <option value="<?= htmlspecialchars($company_code) ?>"><?= htmlspecialchars($company_code) ?></option>
                </select>
                <label for="company_code">Company Code <span class="text-danger">*</span></label>
              </div>

              <div class="form-floating">
                <select id="unique_code" name="unique_code" class="form-select" onchange="handleOtherOption()" required>
                  <option value="" selected disabled></option>
                  <?php foreach ($short_names as $short_name): ?>
                    <option value="<?= htmlspecialchars($short_name) ?>"><?= htmlspecialchars($short_name) ?></option>
                  <?php endforeach; ?>
                  <option value="Other">Other</option>
                </select>
                <label for="unique_code">Unique Code <span class="text-danger">*</span></label>
              </div>

              <div class="form-floating">
                <input type="text" class="form-control" id="brand_model" name="brand_model" placeholder="Brand/Model">
                <label for="brand_model">Brand/Model</label>
              </div>

              <div class="form-floating">
                <input type="text" class="form-control" id="specification" name="specification" placeholder="Specification">
                <label for="specification">Specification</label>
              </div>

              <div class="form-floating">
                <input type="text" class="form-control" id="used_for" name="used_for" placeholder="Used For">
                <label for="used_for">Used For</label>
              </div>

              <div class="form-floating">
                <input type="text" class="form-control" id="installed_location" name="installed_location" placeholder="Installed Location">
                <label for="installed_location">Installed Location</label>
              </div>

              <div class="form-floating">
                <input type="text" class="form-control" id="prd_serial_number" name="prd_serial_number" placeholder="PRD Serial Number" required>
                <label for="prd_serial_number">PRD Serial Number <span class="text-danger">*</span></label>
              </div>

              <div class="form-floating">
                <input type="text" class="form-control" id="purchase_from" name="purchase_from" placeholder="Purchase From">
                <label for="purchase_from">Purchase From</label>
              </div>

              <div class="form-floating">
                <input type="date" class="form-control" id="purchase_date" name="purchase_date" placeholder="Purchase Date" required>
                <label for="purchase_date">Purchase Date <span class="text-danger">*</span></label>
              </div>

              <div class="form-floating">
                <input type="text" class="form-control" id="warranty_period" name="warranty_period" placeholder="Warranty Period">
                <label for="warranty_period">Warranty Period</label>
              </div>

              <div class="form-floating">
                <input type="text" class="form-control" id="present_condition" name="present_condition" placeholder="Present Condition">
                <label for="present_condition">Present Condition</label>
              </div>

              <?php
              // Custom dynamic columns (entry form) — rendered BEFORE Comments
              $cc_entry_fields = render_custom_entry_fields($pdo, $table_name, $company_code);
              if ($cc_entry_fields !== '') {
                echo $cc_entry_fields;
              }
              ?>

              <div class="form-floating col-span-3">
                <textarea class="form-control" id="comments" name="comments" rows="4" placeholder="Comments"></textarea>
                <label for="comments">Comments</label>
              </div>
            </div>
          </form>
      </div>
      <?php include('bulk_import.php'); ?>

    <?php elseif ($action == 'view'): ?>

      <?php
      // Ensure company is set
      $company_code = isset($_GET['company']) ? trim($_GET['company']) : '';
      $category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
      $table_name = get_table_for_category($pdo, $category);

      if (empty($company_code)) {
        die("Error: Company code is required.");
      }

      // Number of records per page
      $records_per_page = 20;
      $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
      $offset = ($page - 1) * $records_per_page;

      $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total 
    FROM `$table_name` 
    WHERE ((company_code = :company_code  
    AND delete_flag = 0 
    AND transfer_flag = 0 AND scrap_flag = 0) 
    OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))");
      $total_items_stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
      $total_items_stmt->execute();
      $total_items = $total_items_stmt->fetchColumn();

      $total_pages = ceil($total_items / $records_per_page);

      // Search filter
      $search = isset($_GET['search']) ? trim($_GET['search']) : '';

      // Base query with proper parentheses to ensure correct filtering
      $query = "SELECT * FROM `$table_name` 
    WHERE ((company_code = :company_code  
    AND delete_flag = 0 
    AND transfer_flag = 0 AND scrap_flag = 0) 
    OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))";

      $params = [':company_code' => $company_code];

    if (!empty($search)) {
        $clean_search = trim($search);
        
        $stmt = $pdo->prepare("SELECT * FROM `$table_name` 
            WHERE (purbani_serial_number = :exact_search
                OR prd_serial_number = :exact_search
                OR used_for = :exact_search)
            AND delete_flag = 0 AND (transfer_flag = 0 OR location = :company_code)");
            
        $stmt->bindValue(':exact_search', $clean_search, PDO::PARAM_STR);
        $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $total_items = count($items);
        $total_pages = 1;
    } else {
      $query .= " ORDER BY serial_no LIMIT :offset, :limit";

      // Prepare statement
      $stmt = $pdo->prepare($query);
      $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
      $stmt->bindValue(':offset', (int) $offset, PDO::PARAM_INT);
      $stmt->bindValue(':limit', (int) $records_per_page, PDO::PARAM_INT);
      $stmt->execute();
      $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
      ?>

      <!-- Your HTML code remains the same, below is where the company code is printed in the page -->
      <div class="search-container search-container-modern" style="padding: 5px 15px !important; margin-bottom: 10px !important;">
        <form class="search-form d-flex align-items-center" action="server.php" method="GET" style="margin-bottom: 0;">
          <input type="text" class="form-control form-control-sm me-2" placeholder="Search" name="search" value="<?= htmlspecialchars($search) ?>" required style="height: 30px; font-size: 13px;">
          <input type="hidden" name="action" value="view">
          <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
          <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
          <button type="submit" class="btn btn-sm btn-secondary d-flex align-items-center" style="height: 30px; padding: 0 10px; font-size: 13px;"><i class="fa fa-search me-1"></i> Search</button>
        </form>
        <!-- Total Servers Count -->
        <span class="badge bg-success" style="font-size: 13px; padding: 6px 12px; font-weight: 500;">Total <?= htmlspecialchars($category) ?>: <?= $total_items ?></span>
        <?php if ($total_items > 0): ?>
          <button type="button" class="btn btn-danger btn-sm ms-2" onclick="confirmDeleteAll()" style="height: 30px; font-size: 13px;"><i class="fa fa-trash-alt"></i> Delete All</button>
        <?php endif; ?>
        <!-- Save as CSV Button -->
        <button type="button" class="btn btn-sm btn-secondary d-flex align-items-center" onclick="downloadCSV()" style="height: 30px; padding: 0 12px; font-size: 13px;">
          <i class="fa fa-file-csv me-1"></i> Save CSV
        </button>
      </div>

      <!-- Table Section -->
      <div class="table-container view-table-container">
        <table class="table table-sm table-hover table-bordered" id="data-table" style="font-size: 13px;">
          <thead>
            <tr>
              <th>Company Code</th>
              <th>Unique Code</th>
              <th>Serial No</th>
              <th>Purbani Serial No</th>
              <th>Item Name</th>
              <th>Brand Model</th>
              <th class="specification-column">Specification</th>
              <th>Used For</th>
              <th>Installed Location</th>
              <th>PRD Serial Number</th>
              <th>Purchase From</th>
              <th>Purchase Date</th>
              <th>Warranty Period</th>
              <th>Present Condition</th>
              <th>Comments</th>
              <?= render_custom_view_th($pdo, 'server', $company_code) ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <tr class="<?= $item['transfer_flag'] == 1 ? 'transferred-row' : '' ?>">
                <td><?= isset($item['company_code']) ? htmlspecialchars($item['company_code']) : '' ?></td>
                <td><?= isset($item['unique_code']) ? htmlspecialchars($item['unique_code']) : '' ?></td>
                <td><?= isset($item['serial_no']) ? htmlspecialchars($item['serial_no']) : '' ?></td>
                <td><?= isset($item['purbani_serial_number']) ? htmlspecialchars($item['purbani_serial_number']) : '' ?></td>
                <td><?= isset($item['item_name']) ? htmlspecialchars($item['item_name']) : '' ?></td>
                <td><?= isset($item['brand_model']) ? htmlspecialchars($item['brand_model']) : '' ?></td>
                <td class="specification-column"><?= isset($item['specification']) ? htmlspecialchars($item['specification']) : '' ?></td>
                <td><?= isset($item['used_for']) ? htmlspecialchars($item['used_for']) : '' ?></td>
                <td><?= isset($item['installed_location']) ? htmlspecialchars($item['installed_location']) : '' ?></td>
                <td><?= isset($item['prd_serial_number']) ? htmlspecialchars($item['prd_serial_number']) : '' ?></td>
                <td><?= isset($item['purchase_from']) ? htmlspecialchars($item['purchase_from']) : '' ?></td>
                <td><?= isset($item['purchase_date']) ? htmlspecialchars(fmt_date($item['purchase_date'])) : '' ?></td>
                <td><?= isset($item['warranty_period']) ? htmlspecialchars($item['warranty_period']) : '' ?></td>
                <td><?= isset($item['present_condition']) ? htmlspecialchars($item['present_condition']) : '' ?></td>
                <td><?= isset($item['comments']) ? htmlspecialchars($item['comments']) : '' ?></td>
                <?= render_custom_view_td($pdo, 'server', $item, $company_code) ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Pagination Controls -->
      <nav aria-label="Page navigation">
        <ul class="pagination justify-content-center">
          <!-- Previous Page Button -->
          <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
            <a class="page-link" href="?action=view&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>" aria-label="Previous">
              <span aria-hidden="true">&laquo;</span>
            </a>
          </li>

          <?php
          $visible_pages = 3;
          $start = max(1, $page - 1);
          $end = min($total_pages, $start + $visible_pages - 1);

          if ($start > 1) {
            echo '<li class="page-item"><a class="page-link" href="?action=view&company=' . urlencode($company_code) . '&category=' . urlencode($category) . '&page=1&search=' . urlencode($search) . '">1</a></li>';
            if ($start > 2) {
              echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
            }
          }

          for ($i = $start; $i <= $end; $i++): ?>
            <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
              <a class="page-link" href="?action=view&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $i ?>&search=<?= urlencode($search) ?>"><?= $i ?></a>
            </li>
          <?php endfor;

          if ($end < $total_pages) {
            if ($end < $total_pages - 1) {
              echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
            }
            echo '<li class="page-item"><a class="page-link" href="?action=view&company=' . urlencode($company_code) . '&category=' . urlencode($category) . '&page=' . $total_pages . '&search=' . urlencode($search) . '">' . $total_pages . '</a></li>';
          }
          ?>

          <!-- Next Page Button -->
          <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
            <a class="page-link" href="?action=view&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>" aria-label="Next">
              <span aria-hidden="true">&raquo;</span>
            </a>
          </li>
        </ul>
      </nav>

    <?php elseif (in_array($action, ['edit', 'transfer'])): ?>
      <?php
      // Ensure company is set
      $company_code = isset($_GET['company']) ? trim($_GET['company']) : '';
      $category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
      $table_name = get_table_for_category($pdo, $category);

      if (empty($company_code)) {
        die("Error: Company code is required.");
      }

      // Number of records per page
      $records_per_page = 20;
      $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
      $offset = ($page - 1) * $records_per_page;

      // Fetch total items count with company_code filter
      $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total 
          FROM `$table_name` 
          WHERE ((company_code = :company_code  
          AND delete_flag = 0 
          AND transfer_flag = 0 AND scrap_flag = 0) 
          OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))");

      $total_items_stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
      $total_items_stmt->execute();
      $total_items = $total_items_stmt->fetchColumn();

      $total_pages = ceil($total_items / $records_per_page);

      // Search filter
      $search = isset($_GET['search']) ? trim($_GET['search']) : '';

      // Base query for fetching data
      $query = "SELECT * FROM `$table_name` 
      WHERE ((company_code = :company_code  
      AND delete_flag = 0 
      AND transfer_flag = 0 AND scrap_flag = 0) 
      OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))";

      $params = [':company_code' => $company_code];

    if (!empty($search)) {
        $clean_search = trim($search);
        
        $stmt = $pdo->prepare("SELECT * FROM `$table_name` 
            WHERE (purbani_serial_number = :exact_search
                OR prd_serial_number = :exact_search
                OR used_for = :exact_search)
            AND delete_flag = 0 AND (transfer_flag = 0 OR location = :company_code)");
            
        $stmt->bindValue(':exact_search', $clean_search, PDO::PARAM_STR);
        $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $total_items = count($items);
        $total_pages = 1;
    } else {
      $query .= " ORDER BY serial_no LIMIT :offset, :limit";

      // Prepare statement
      $stmt = $pdo->prepare($query);
      $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
      $stmt->bindValue(':offset', (int) $offset, PDO::PARAM_INT);
      $stmt->bindValue(':limit', (int) $records_per_page, PDO::PARAM_INT);
      $stmt->execute();
      $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
      ?>

      <?php $EDIT_PREMIUM=true; include __DIR__.'/partials/edit_workspace_header.php'; ?>
      <!-- Search / Toolbar -->
      <div class="search-container search-container-modern">
        <form class="search-form d-flex align-items-center" action="server.php" method="GET" style="margin-bottom: 0;">
          <i class="fa fa-search search-prefix" aria-hidden="true"></i>
          <input type="text" class="form-control form-control-sm me-2" placeholder="Search by Purbani / PRD Serial / Used for..." name="search" value="<?= htmlspecialchars($search) ?>" required>
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
          <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
          <button type="submit" class="btn btn-sm btn-primary d-flex align-items-center"><i class="fa fa-search me-1"></i> Search</button>
        </form>
        <?php if (!empty($search)): ?>
          <a href="?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" class="btn btn-sm btn-outline-secondary clear-search">
            <i class="fa fa-times"></i> Clear
          </a>
        <?php endif; ?>
        <!-- Total Count Pill -->
        <span class="total-pill"><?= htmlspecialchars($category) ?>: <?= $total_items ?></span>
        <?php if ($total_items > 0): ?>
          <button type="button" class="btn btn-sm btn-danger" onclick="confirmDeleteAll()"><i class="fa fa-trash-alt"></i> Delete All</button>
        <?php endif; ?>
        <?php
        $cc_for_edit = get_custom_columns($pdo, 'server', $company_code);
        if (!empty($cc_for_edit)):
        ?>
          <button type="button" class="btn btn-sm btn-outline-warning" onclick="document.getElementById('ccDropModal').style.display='flex';">
            <i class="fa fa-minus"></i> Delete Column
          </button>
        <?php endif; ?>
      </div>

      <!-- Delete Custom Column Modal -->
      <?php if (!empty($cc_for_edit)): ?>
      <div id="ccDropModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9999; align-items:center; justify-content:center;">
        <div style="background:#fff; border-radius:10px; padding:24px; width:min(420px, 92vw); box-shadow:0 10px 30px rgba(0,0,0,.2);">
          <h5 style="margin-bottom:16px; color:#b45309;">Delete Custom Column</h5>
          <p style="color:#6b7280; font-size:0.9rem;">Select a column to permanently remove it (data will be lost).</p>
          <form method="POST" action="server.php?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" onsubmit="return confirm('Are you sure you want to delete this column permanently?');">
            <input type="hidden" name="cc_action" value="drop_column">
            <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
            <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
            <div class="mb-3">
              <label class="form-label">Column</label>
              <select name="cc_column" class="form-select" required>
                <?php foreach ($cc_for_edit as $cce): ?>
                  <option value="<?= htmlspecialchars($cce['column_name']) ?>"><?= htmlspecialchars($cce['label']) ?> (<?= htmlspecialchars($cce['column_name']) ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="d-flex justify-content-end gap-2">
              <button type="button" class="btn btn-secondary" onclick="document.getElementById('ccDropModal').style.display='none';">Cancel</button>
              <button type="submit" class="btn btn-warning">Delete Column</button>
            </div>
          </form>
        </div>
      </div>
      <?php endif; ?>

      <!-- Table Card Section -->
      <div class="edit-table-container view-table-container">
        <table class="edit-table table table-hover" id="serverEditTable">
          <thead>
            <tr>
              <th class="actions-column">Action</th>
              <th>Company</th>
              <th>Unique Code</th>
              <th>Serial No</th>
              <th>Purbani Serial</th>
              <th>Item Name</th>
              <th>Brand Model</th>
              <th>Specification</th>
              <th>Used For</th>
              <th>Location</th>
              <th>PRD Serial No</th>
              <th>Purchased From</th>
              <th>Purchase Date</th>
              <th>Warranty</th>
              <th>Condition</th>
              <th>Comments</th>
              <?= render_custom_view_th($pdo, 'server', $company_code) ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <tr>
                <td class="actions-column">
                  <div class="button-group">
                    <button type="button" class="btn btn-outline-primary btn-sm pill-btn" title="Edit" onclick='openEditModal(<?= json_encode($item) ?>)'><i class="fa fa-edit"></i> <span>Edit</span></button>
                    <button type="button" class="btn btn-outline-danger btn-sm icon-btn" title="Delete" onclick="confirmDelete('<?= $item['purbani_serial_number'] ?>')"><i class="fa fa-trash-alt"></i></button>
                    <button type="button" class="btn btn-outline-warning btn-sm icon-btn" title="Scrap" onclick="confirmScrap('<?= $item['purbani_serial_number'] ?>')"><i class="fa fa-ban"></i></button>
                  </div>
                </td>
                <td><?= htmlspecialchars($item['company_code'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['unique_code'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['serial_no'] ?? '') ?></td>
                <td><span class="badge-serial"><?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?></span></td>
                <td><?= htmlspecialchars($item['item_name'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['brand_model'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['specification'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['used_for'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['installed_location'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['prd_serial_number'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['purchase_from'] ?? '') ?></td>
                <td><?= fmt_date($item['purchase_date'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['warranty_period'] ?? '') ?></td>
                <td><span class="condition-badge"><?= htmlspecialchars($item['present_condition'] ?? '') ?></span></td>
                <td class="comments-cell"><?= htmlspecialchars($item['comments'] ?? '') ?></td>
                <?= render_custom_view_td($pdo, 'server', $item, $company_code) ?>

              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Edit Item Modal -->
      <div class="modal fade" id="editItemModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
          <div class="modal-content">
            <div class="modal-header edit-modal-header">
              <h5 class="modal-title"><i class="fa fa-edit me-1"></i> Edit Server Asset</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="editItemForm" action="server.php?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" method="POST" enctype="multipart/form-data">
              <input type="hidden" name="company_code" id="edit_company_code">
              <input type="hidden" name="unique_code" id="edit_unique_code">
              <input type="hidden" name="serial_no" id="edit_serial_no">
              <input type="hidden" name="purbani_serial_number" id="edit_purbani_serial_number">
              <input type="hidden" name="prd_serial_number" id="edit_prd_serial_number">
              <div class="modal-body">
                <h6 class="section-label"><i class="fa-regular fa-file-lines me-2"></i>General Information</h6>
                <div class="row g-3 mb-2">
                  <div class="col-md-4">
                    <label class="form-label">Item Name</label>
                    <input type="text" class="form-control" name="item_name" id="edit_item_name">
                  </div>
                  <div class="col-md-4">
                    <label class="form-label">Brand / Model</label>
                    <input type="text" class="form-control" name="brand_model" id="edit_brand_model">
                  </div>
                  <div class="col-md-4">
                    <label class="form-label">Specification</label>
                    <input type="text" class="form-control" name="specification" id="edit_specification">
                  </div>
                </div>
                <h6 class="section-label mt-3"><i class="bi bi-geo-alt me-2"></i>Usage & Location</h6>
                <div class="row g-3 mb-2">
                  <div class="col-md-6">
                    <label class="form-label">Used For</label>
                    <input type="text" class="form-control" name="used_for" id="edit_used_for">
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Installed Location</label>
                    <input type="text" class="form-control" name="installed_location" id="edit_installed_location">
                  </div>
                </div>
                <h6 class="section-title mt-3"><i class="bi bi-cart3 me-2"></i>Purchase Details</h6>
                <div class="row g-3 mb-2">
                  <div class="col-md-6">
                    <label class="form-label">Purchased From</label>
                    <input type="text" class="form-control" name="purchase_from" id="edit_purchase_from">
                  </div>
                  <div class="col-md-3">
                    <label class="form-label">Purchase Date</label>
                    <input type="date" class="form-control" name="purchase_date" id="edit_purchase_date">
                  </div>
                  <div class="col-md-3">
                    <label class="form-label">Warranty Period</label>
                    <input type="text" class="form-control" name="warranty_period" id="edit_warranty_period">
                  </div>
                </div>
                <div class="row g-3 mb-2">
                  <div class="col-md-6">
                    <label class="form-label">Present Condition</label>
                    <input type="text" class="form-control" name="present_condition" id="edit_present_condition">
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Comments</label>
                    <textarea class="form-control" name="comments" id="edit_comments" rows="2"></textarea>
                  </div>
                </div>

                <?php
                $custom_cols_edit = get_custom_columns($pdo, 'server', $company_code);
                if (!empty($custom_cols_edit)):
                ?>
                <h6 class="section-title mt-3"><i class="bi bi-diagram-3 me-2"></i>Custom Fields</h6>
                <div class="row g-3 mb-2">
                  <?php foreach ($custom_cols_edit as $cc_field):
                    $fcol = $cc_field['column_name'];
                    $f_type = $cc_field['data_type'];
                    $f_input = ($f_type === 'date')
                      ? '<input type="date" class="form-control" name="' . htmlspecialchars($fcol) . '" id="edit_custom_' . htmlspecialchars($fcol) . '">'
                      : (($f_type === 'number')
                        ? '<input type="number" class="form-control" name="' . htmlspecialchars($fcol) . '" id="edit_custom_' . htmlspecialchars($fcol) . '">'
                        : '<input type="text" class="form-control" name="' . htmlspecialchars($fcol) . '" id="edit_custom_' . htmlspecialchars($fcol) . '">');
                  ?>
                    <div class="col-md-4">
                      <label class="form-label"><?= htmlspecialchars($cc_field['label']) ?></label>
                      <?= $f_input ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                <?php endif; ?>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-1"></i> Save Changes</button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <!-- Pagination Controls -->
      <nav aria-label="Page navigation">
        <ul class="pagination justify-content-center">
          <!-- Previous Page Button -->
          <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
            <a class="page-link" href="?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>" aria-label="Previous">
              <span aria-hidden="true">&laquo;</span>
            </a>
          </li>

          <?php
          $visible_pages = 3;
          $start = max(1, $page - 1);
          $end = min($total_pages, $start + $visible_pages - 1);

          if ($start > 1) {
            echo '<li class="page-item"><a class="page-link" href="?action=edit&company=' . urlencode($company_code) . '&category=' . urlencode($category) . '&page=1&search=' . urlencode($search) . '">1</a></li>';
            if ($start > 2) {
              echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
            }
          }

          for ($i = $start; $i <= $end; $i++): ?>
            <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
              <a class="page-link" href="?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $i ?>&search=<?= urlencode($search) ?>"><?= $i ?></a>
            </li>
          <?php endfor;

          if ($end < $total_pages) {
            if ($end < $total_pages - 1) {
              echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
            }
            echo '<li class="page-item"><a class="page-link" href="?action=edit&company=' . urlencode($company_code) . '&category=' . urlencode($category) . '&page=' . $total_pages . '&search=' . urlencode($search) . '">' . $total_pages . '</a></li>';
          }
          ?>

          <!-- Next Page Button -->
          <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : '' ?>">
            <a class="page-link" href="?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>" aria-label="Next">
              <span aria-hidden="true">&raquo;</span>
            </a>
          </li>
        </ul>
      </nav>
    <?php endif; ?>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/employee_autofill.js?v=<?= filemtime(__DIR__ . '/js/employee_autofill.js') ?>"></script>
<script src="js/stock_in_autofill.js"></script>

<?php if ($action !== 'entry') { include('bulk_import.php'); } ?>
<?php include 'asset_profiles_view.php'; ?>
</body>

</html>







