<?php
// Include the database connection
include('config.php');
include('custom_columns_helper.php');

session_start();
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");
if (!isset($_SESSION['emp_id'])) {
  header("Location: login.php");
  exit();
}
$emp_id = $_SESSION['emp_id'];

$factory_names = get_factory_names();

// Get the company code from the request
$company_code = isset($_GET['company']) ? $_GET['company'] : '';
//$company = $_GET['company']; // 'HO' in this case
$short_code = $company_code;

// Get the full company name dynamically
$company_name = isset($factory_names[$company_code]) ? $factory_names[$company_code] : 'Unknown Company';

$message = "";
$alert_type = "";
$serialNo = 01; // Default starting serial number


// Retrieve the action parameter from the URL
$action = isset($_GET['action']) ? htmlspecialchars($_GET['action']) : 'entry'; // Default to 'entry' if no action is passed

$category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
$table_name = strtolower($category);

$short_names = [];
if ($category) {
  try {
    $stmt = $pdo->prepare("SELECT short_name FROM list WHERE item_name = :category");
    $stmt->bindParam(':category', $category);
    $stmt->execute();
    $short_names = $stmt->fetchAll(PDO::FETCH_COLUMN);
  } catch (Exception $e) {
    $message = "Error fetching short names: " . $e->getMessage();
    $alert_type = "danger";
  }
}

$departments_list = [];
try {
  $dept_stmt = $pdo->query("SELECT DISTINCT department FROM employee_info WHERE department IS NOT NULL AND department != '' ORDER BY department ASC");
  $departments_list = $dept_stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
  // Ignore/Fallback
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cc_action'])) {
    if ($_POST['cc_action'] === 'add_column') {
        $res = add_custom_column($pdo, 'printer', $_POST['cc_label'] ?? '', $_POST['cc_type'] ?? 'text');
        $_SESSION['message'] = $res[1];
        $_SESSION['alert_type'] = $res[0] ? 'success' : 'danger';
        header("Location: printer.php?company=" . urlencode($company_code) . "&action=entry&category=" . urlencode($category));
        exit();
    }
    if ($_POST['cc_action'] === 'drop_column') {
        $res = drop_custom_column($pdo, 'printer', $_POST['cc_column'] ?? '');
        $_SESSION['message'] = $res[1];
        $_SESSION['alert_type'] = $res[0] ? 'success' : 'danger';
        header("Location: printer.php?company=" . urlencode($company_code) . "&action=edit&category=" . urlencode($category));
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
    $prd_serial_number = $_POST['prd_serial_number'];
    $assignment_type = empty($_POST['assignment_type']) ? 'employee' : $_POST['assignment_type'];
    if ($assignment_type === 'department') {
        $existing_user_id = null;
        $existing_user = null;
        $user_designation = null;
        $existing_dept = null;
        $assigned_department = empty($_POST['assigned_department']) ? null : $_POST['assigned_department'];
    } else {
        $existing_user_id = empty($_POST['existing_user_id']) ? null : $_POST['existing_user_id'];
        $existing_user = empty($_POST['existing_user']) ? null : $_POST['existing_user'];
        $user_designation = empty($_POST['user_designation']) ? null : $_POST['user_designation'];
        $existing_dept = empty($_POST['existing_dept']) ? null : $_POST['existing_dept'];
        $assigned_department = null;
    }
    $type = $_POST['type'];
    $color_bw = $_POST['color_bw'];
    $toner_cartiage = $_POST['toner_cartiage'];
    $purchase_from = $_POST['purchase_from'];
    $purchase_date = empty($_POST['purchase_date']) ? '0000-00-00' : $_POST['purchase_date'];
    $warranty_period = $_POST['warranty_period'];
    $present_condition = $_POST['present_condition'];
    $installed_location = $_POST['installed_location'];
    $comments = $_POST['comments'];
    $emp_id = $_SESSION['emp_id'];

    // Step 1: Query the database to get the last serial number
    $stmt = $pdo->prepare("SELECT MAX(serial_no) AS last_serial_no FROM printer");
    $stmt->execute();
    $result = $stmt->fetch();

    // If there is no existing record, start from 1001
    if ($result['last_serial_no']) {
      $serialNo = $result['last_serial_no'] + 1;
    }

    // Step 2: Generate the Purbani Serial Number
    $purbani_serial_number = $company_code . '-' . $unique_code . '-' . $serialNo;

    // Step 3: Prepare SQL to insert data into the database
    $custom_data = collect_custom_post($pdo, 'printer');
    $extra_cols = '';
    $extra_placeholders = '';
    $extra_binds = [];
    foreach ($custom_data as $ccol => $cval) {
        $extra_cols .= ", `$ccol`";
        $extra_placeholders .= ", :$ccol";
        $extra_binds[":$ccol"] = $cval;
    }

    $sql = "INSERT INTO printer (company_code, unique_code, purbani_serial_number, item_name, 
                                 brand_model, specification, prd_serial_number, existing_user, user_designation, assignment_type, existing_user_id, assigned_department, 
                                 existing_dept, type, color_bw, toner_cartiage, purchase_from, purchase_date, 
                                 warranty_period, present_condition, installed_location, comments, serial_no, emp_id, date_and_time$extra_cols) 
            VALUES (:company_code, :unique_code, :purbani_serial_number, :item_name, 
                    :brand_model, :specification, :prd_serial_number, :existing_user, :user_designation, :assignment_type, :existing_user_id, :assigned_department, 
                    :existing_dept, :type, :color_bw, :toner_cartiage, :purchase_from, :purchase_date, 
                    :warranty_period, :present_condition, :installed_location, :comments, :serial_no, :emp_id, NOW()$extra_placeholders)";

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':company_code', $company_code);
    $stmt->bindParam(':unique_code', $unique_code);
    $stmt->bindParam(':purbani_serial_number', $purbani_serial_number);
    $stmt->bindParam(':item_name', $item_name);
    $stmt->bindParam(':brand_model', $brand_model);
    $stmt->bindParam(':specification', $specification);
    $stmt->bindParam(':prd_serial_number', $prd_serial_number);
    $stmt->bindParam(':existing_user', $existing_user);
    $stmt->bindParam(':user_designation', $user_designation);
    $stmt->bindParam(':assignment_type', $assignment_type);
    $stmt->bindParam(':existing_user_id', $existing_user_id);
    $stmt->bindParam(':assigned_department', $assigned_department);
    $stmt->bindParam(':existing_dept', $existing_dept);
    $stmt->bindParam(':type', $type);
    $stmt->bindParam(':color_bw', $color_bw);
    $stmt->bindParam(':toner_cartiage', $toner_cartiage);
    $stmt->bindParam(':purchase_from', $purchase_from);
    $stmt->bindParam(':purchase_date', $purchase_date);
    $stmt->bindParam(':warranty_period', $warranty_period);
    $stmt->bindParam(':present_condition', $present_condition);
    $stmt->bindParam(':installed_location', $installed_location);
    $stmt->bindParam(':comments', $comments);
    $stmt->bindParam(':serial_no', $serialNo);
    $stmt->bindParam(':emp_id', $emp_id);

    // Bind custom column values
    foreach ($extra_binds as $ph => $bv) {
        $stmt->bindValue($ph, $bv);
    }

    if ($stmt->execute()) {
      $_SESSION['message'] = "New Record created successfully!";
      $_SESSION['alert_type'] = "success";

      // Auto Stock Out & Deduct Stock if item was assigned from Stock In
      handle_asset_assignment_stock_out($pdo, $category, $company_code, $_POST);

      if (!empty($purbani_serial_number)) {
          try {
              $pdo->prepare("UPDATE printer SET present_condition = 'Assigned' WHERE purbani_serial_number = ? AND (present_condition = 'In Stock' OR present_condition IS NULL OR present_condition = '')")
                  ->execute([$purbani_serial_number]);
          } catch (Exception $ex) {}
      }
    } else {
      $_SESSION['message'] = "Error: " . $stmt->errorInfo()[2];
      $_SESSION['alert_type'] = "danger";
    }
  }
} elseif (in_array($action, ['edit', 'transfer'])) {
  if (isset($_GET['delete'])) {
    try {
      $purbani_serial_number = $_GET['purbani_serial_number'];
      $company_code = $_GET['company'];
      $category = $_GET['category'];
      $table_name = strtolower($category);

      // Step 1: Select the item from the original table using purbani_serial_number
      $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE purbani_serial_number = :purbani_serial_number");
      $stmt->execute([':purbani_serial_number' => $purbani_serial_number]);
      $item = $stmt->fetch(PDO::FETCH_ASSOC);

      if ($item) {
        // Step 2: Insert the selected data into the recycle_bin table (without delete_flag, transfer_flag, location, scrap_flag)
        insert_binned_or_scrapped_record($pdo, 'recycle_bin', $item);

        // Step 3: Update delete_flag = 1 in the main table using purbani_serial_number
        $update_query = "UPDATE $table_name SET delete_flag = 1 WHERE purbani_serial_number = :purbani_serial_number";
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
    $redirect_url = "printer.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category);
    header("Location: $redirect_url");
    exit;
  } elseif (isset($_GET['delete_all']) && $_GET['delete_all'] === 'true') {
    try {
      $company_code = $_GET['company'];
      $category = $_GET['category'];
      $table_name = strtolower($category);

      // Select all visible items for this company in this category
      $stmt = $pdo->prepare("SELECT * FROM $table_name 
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
          $update_query = "UPDATE $table_name SET delete_flag = 1 WHERE purbani_serial_number = :purbani_serial_number";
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
    $redirect_url = "printer.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category);
    header("Location: $redirect_url");
    exit;
  } elseif (isset($_POST['transfer']) && $_POST['transfer'] == 'true') {
    $purbani_serial_number = $_POST['purbani_serial_number'];
    $new_company_code = $_POST['new_location'];
    $table_name = $_GET['category'];
    $emp_id = $_SESSION['emp_id'];

    try {
      // 1. Fetch existing item
      $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE purbani_serial_number = :purbani_serial_number");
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
      $check = $pdo->prepare("SELECT COUNT(*) FROM $table_name WHERE purbani_serial_number = :psn");
      $exists = true;
      while ($exists) {
          $check->execute([':psn' => "$new_company_code-$unique_code-$serial_no"]);
          if ($check->fetchColumn() > 0) {
              $max_stmt = $pdo->prepare("SELECT MAX(serial_no) AS max_sn FROM $table_name");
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
            UPDATE $table_name SET 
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
      $table_name = strtolower($category);

      // Step 1: Select the item from the original table (using purbani_serial_number)
      $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE purbani_serial_number = :purbani_serial_number");
      $stmt->execute([':purbani_serial_number' => $purbani_serial_number]);
      $item = $stmt->fetch(PDO::FETCH_ASSOC);

      if ($item) {
        // Unset unnecessary fields before inserting into scrap table
        unset($item['delete_flag'], $item['transfer_flag'], $item['scrap_flag']);

        // Step 2: Handle the location column. If location is NULL, set it to the company code
        if (empty($item['location'])) {
          $item['location'] = $company_code;  // Set location to company_code if location is empty
        }

        // Step 3: Insert the selected data into the scrap table
        $columns = array_keys($item);
        $placeholders = array_map(fn($col) => ":$col", $columns);
        $values = array_combine($placeholders, $item);

        // Prepare the INSERT statement for scrap table
        insert_binned_or_scrapped_record($pdo, 'scrap', $item, false);

        // Step 4: Update scrap_flag to 1 in the original table
        $update_query = "UPDATE $table_name SET scrap_flag = 1 WHERE purbani_serial_number = :purbani_serial_number";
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
    $redirect_url = "printer.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category);
    header("Location: $redirect_url");
    exit;
  } elseif (isset($_GET['delete_all']) && $_GET['delete_all'] === 'true') {
    try {
      $company_code = $_GET['company'];
      $category = $_GET['category'];
      $table_name = strtolower($category);

      // Select all visible items for this company in this category
      $stmt = $pdo->prepare("SELECT * FROM $table_name 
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
          $update_query = "UPDATE $table_name SET delete_flag = 1 WHERE purbani_serial_number = :purbani_serial_number";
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
    $redirect_url = "printer.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category);
    header("Location: $redirect_url");
    exit;
  } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {

      // Extract serial_no from POST data
      $purbani_serial_number = $_POST['purbani_serial_number'];

      // Fetch old record for edit history
      $old_stmt = $pdo->prepare("SELECT * FROM $table_name WHERE purbani_serial_number = :psn");
      $old_stmt->execute([':psn' => $purbani_serial_number]);
      $old_record = $old_stmt->fetch(PDO::FETCH_ASSOC);

      $purchase_date = empty($_POST['purchase_date']) ? '0000-00-00' : $_POST['purchase_date'];
      $assignment_type = empty($_POST['assignment_type']) ? 'employee' : $_POST['assignment_type'];
      if ($assignment_type === 'department') {
          $existing_user_id = null;
          $existing_user = null;
          $user_designation = null;
          $existing_dept = null;
          $assigned_department = empty($_POST['assigned_department']) ? null : $_POST['assigned_department'];
      } else {
          $existing_user_id = empty($_POST['existing_user_id']) ? null : $_POST['existing_user_id'];
          $existing_user = empty($_POST['existing_user']) ? null : $_POST['existing_user'];
          $user_designation = empty($_POST['user_designation']) ? null : $_POST['user_designation'];
          $existing_dept = empty($_POST['existing_dept']) ? null : $_POST['existing_dept'];
          $assigned_department = null;
      }

      // Update the record
      $custom_data = collect_custom_post($pdo, 'printer');
      $extra_set = '';
      $extra_binds_u = [];
      foreach ($custom_data as $ccol => $cval) {
        $extra_set .= ", `$ccol` = :$ccol";
        $extra_binds_u[":$ccol"] = $cval;
      }

      $sql = "UPDATE $table_name SET 
company_code = :company_code,
unique_code = :unique_code,
purbani_serial_number = :purbani_serial_number,
item_name = :item_name,
brand_model = :brand_model,
specification = :specification,
prd_serial_number = :prd_serial_number,
existing_user = :existing_user,
user_designation = :user_designation,
assignment_type = :assignment_type,
existing_user_id = :existing_user_id,
assigned_department = :assigned_department,
existing_dept = :existing_dept,
type = :type,
color_bw = :color_bw,
toner_cartiage = :toner_cartiage,
purchase_from = :purchase_from,
purchase_date = :purchase_date,
warranty_period = :warranty_period,
present_condition = :present_condition,
installed_location = :installed_location,
comments = :comments$extra_set
WHERE purbani_serial_number = :purbani_serial_number";

      // Prepare the statement
      $stmt = $pdo->prepare($sql);

      // Bind the values from the POST request
      $stmt->bindParam(':company_code', $_POST['company_code']);
      $stmt->bindParam(':unique_code', $_POST['unique_code']);
      $stmt->bindParam(':item_name', $_POST['item_name']);
      $stmt->bindParam(':brand_model', $_POST['brand_model']);
      $stmt->bindParam(':specification', $_POST['specification']);
      $stmt->bindParam(':prd_serial_number', $_POST['prd_serial_number']);
      $stmt->bindParam(':existing_user', $existing_user);
      $stmt->bindParam(':user_designation', $user_designation);
      $stmt->bindParam(':assignment_type', $assignment_type);
      $stmt->bindParam(':existing_user_id', $existing_user_id);
      $stmt->bindParam(':assigned_department', $assigned_department);
      $stmt->bindParam(':existing_dept', $existing_dept);
      $stmt->bindParam(':type', $_POST['type']);
      $stmt->bindParam(':color_bw', $_POST['color_bw']);
      $stmt->bindParam(':toner_cartiage', $_POST['toner_cartiage']);
      $stmt->bindParam(':purchase_from', $_POST['purchase_from']);
      $stmt->bindParam(':purchase_date', $purchase_date);
      $stmt->bindParam(':warranty_period', $_POST['warranty_period']);
      $stmt->bindParam(':present_condition', $_POST['present_condition']);
      $stmt->bindParam(':installed_location', $_POST['installed_location']);
      $stmt->bindParam(':comments', $_POST['comments']);
      $stmt->bindParam(':serial_no', $_POST['serial_no']); // The serial_no to update
      $stmt->bindParam(':purbani_serial_number', $purbani_serial_number);

      // Bind custom column values
      foreach ($extra_binds_u as $ph => $bv) {
        $stmt->bindValue($ph, $bv);
      }
      // Execute the query
      if ($stmt->execute()) {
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

      $stmt = $pdo->prepare("SELECT * FROM $table_name 
            WHERE (purbani_serial_number = :exact_search
                OR prd_serial_number = :exact_search
                OR existing_user = :exact_search
                OR CAST(existing_user_id AS CHAR) = :exact_search
                OR assigned_department = :exact_search
                OR existing_dept = :exact_search)
            AND delete_flag = 0 AND (transfer_flag = 0 OR location = :company_code)");

      $stmt->bindValue(':exact_search', $clean_search, PDO::PARAM_STR);
      $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
    } else {
      $stmt = $pdo->prepare("SELECT * FROM $table_name 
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
        display: flex !important;
        flex-direction: column !important;
        overflow: visible !important;
        height: auto !important;
        max-height: 68vh !important;
        width: 100% !important;
        max-width: 100% !important;
        min-width: 0 !important;
        box-sizing: border-box !important;
      }

    /* All direct children don't grow/shrink by default */
    body > div > h2,
    body > div > .search-container,
    body > div > .search-container-modern,
    body > div > nav,
    body > div > .alert,
    body > div > .flash-message-container,
    body > div > .item-entry-form-container {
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
      max-height: 68vh !important;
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
  
/* Unified Table Header Styling - sticky + brand colour */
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
  max-height: 68vh !important;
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
  <link rel="stylesheet" href="css/view_modern.css">
  <script>
    document.addEventListener("DOMContentLoaded", function() {
        const assignmentType = document.getElementById("assignment_type");
        if (!assignmentType) return;

        function toggleAssignmentFields() {
            const type = assignmentType.value;
            const empIdInput = document.getElementById("existing_user_id");
            const empNameInput = document.getElementById("existing_user");
            const desigInput = document.getElementById("user_designation");
            const sectionInput = document.getElementById("existing_section");
            const deptInput = document.getElementById("existing_dept");
            const companyInput = document.getElementById("existing_company");
            const assignedDeptInput = document.getElementById("assigned_department");

            // Locate wrapper divs / field groups
            const empIdGroup = empIdInput ? empIdInput.closest('.col-md-4') : null;
            const empNameGroup = empNameInput ? empNameInput.closest('.col-md-4') : null;
            const desigGroup = desigInput ? desigInput.closest('.col-md-4') : null;
            const sectionGroup = sectionInput ? sectionInput.closest('.col-md-4') : null;
            const deptGroup = deptInput ? deptInput.closest('.col-md-4') : null;
            const companyGroup = companyInput ? companyInput.closest('.col-md-4') : null;
            const assignedDeptGroup = assignedDeptInput ? assignedDeptInput.closest('.col-md-4') : null;

            if (type === 'employee') {
                if (empIdGroup) empIdGroup.style.display = '';
                if (empNameGroup) empNameGroup.style.display = '';
                if (desigGroup) desigGroup.style.display = '';
                if (sectionGroup) sectionGroup.style.display = '';
                if (deptGroup) deptGroup.style.display = '';
                if (companyGroup) companyGroup.style.display = '';
                if (assignedDeptGroup) assignedDeptGroup.style.display = 'none';

                if (empNameInput) empNameInput.required = true;
                if (assignedDeptInput) assignedDeptInput.required = false;
            } else {
                if (empIdGroup) empIdGroup.style.display = 'none';
                if (empNameGroup) empNameGroup.style.display = 'none';
                if (desigGroup) desigGroup.style.display = 'none';
                if (sectionGroup) sectionGroup.style.display = 'none';
                if (deptGroup) deptGroup.style.display = 'none';
                if (companyGroup) companyGroup.style.display = 'none';
                if (assignedDeptGroup) assignedDeptGroup.style.display = '';

                if (empIdInput) {
                    empIdInput.required = false;
                    empIdInput.value = '';
                }
                if (empNameInput) empNameInput.value = '';
                if (desigInput) desigInput.value = '';
                if (deptInput) deptInput.value = '';
                
                if (assignedDeptInput) assignedDeptInput.required = true;
            }
        }

        assignmentType.addEventListener("change", toggleAssignmentFields);
        toggleAssignmentFields();
        setTimeout(toggleAssignmentFields, 100);

        // Edit row field toggling
        function setupRowToggling(row) {
            const typeSelect = row.querySelector('.edit-assignment-type');
            if (!typeSelect) return;

            const empIdInput = row.querySelector('.edit-existing-user-id');
            const empNameInput = row.querySelector('.edit-existing-user');
            const desigInput = row.querySelector('.edit-user-designation');
            const deptInput = row.querySelector('.edit-existing-dept');
            const assignedDeptInput = row.querySelector('.edit-assigned-department');

            function toggleRowFields() {
                const type = typeSelect.value;
                const isEmp = (type === 'employee');

                if (empIdInput) empIdInput.disabled = !isEmp;
                if (empNameInput) empNameInput.disabled = !isEmp;
                if (desigInput) desigInput.disabled = !isEmp;
                if (deptInput) deptInput.disabled = !isEmp;
                if (assignedDeptInput) assignedDeptInput.disabled = isEmp;
            }

            typeSelect.addEventListener("change", toggleRowFields);
            toggleRowFields();
        }

        const editRows = document.querySelectorAll(".edit-table tbody tr");
        editRows.forEach(setupRowToggling);
    });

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

        const deleteUrl = `printer.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}&purbani_serial_number=${encodeURIComponent(purbaniSerialNo)}&delete=true`;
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

        const deleteUrl = `printer.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}&delete_all=true`;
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

        const scrapUrl = `printer.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}&purbani_serial_number=${encodeURIComponent(purbaniSerialNo)}&scrap=true`;

        window.location.href = scrapUrl;
      }
    }

    function openTransferModal(itemJson, company, category) {
      const item = JSON.parse(itemJson);
      document.getElementById('transferPurbaniSerialNo').value = item.purbani_serial_number;
      document.getElementById('transferCurrentLocation').value = item.installed_location;

      const form = document.getElementById('transferForm');
      form.action = `printer.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}`;

      const transferInput = document.createElement('input');
      transferInput.type = 'hidden';
      transferInput.name = 'transfer';
      transferInput.value = 'true';
      form.appendChild(transferInput);
    }
  </script>

</head>

<body>
  <div class="container py-2">
    <?php include 'toast.php'; ?>

    <!-- Form Heading -->
    <h2 class="text-center mb-3"><?= $company_name ?> - <?= $category ?> - <?= ucfirst($action) ?> Report</h2>

    <?php if ($action == 'entry'): ?>
      <div class="text-center mb-3">
        <button type="button" class="btn btn-outline-success" onclick="document.getElementById('ccAddModal').style.display='flex';">
          <i class="fa fa-plus"></i> Add Column
        </button>
      </div>

      <!-- Add Custom Column Modal -->
      <div id="ccAddModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9999; align-items:center; justify-content:center;">
        <div style="background:#fff; border-radius:10px; padding:24px; width:min(420px, 92vw); box-shadow:0 10px 30px rgba(0,0,0,.2);">
          <h5 style="margin-bottom:16px;">Add New Column</h5>
          <form method="POST" action="printer.php">
            <input type="hidden" name="cc_action" value="add_column">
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
        <form action="printer.php?action=entry&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" method="POST">
            <div class="entry-form-grid">
              <?php include 'stock_in_autofill_card.php'; ?>
              <div class="col-md-4">
                <div class="form-floating">
                  <select class="form-select" id="company_code" name="company_code" required>
                    <option value="" disabled selected></option>
                    <option value="<?= htmlspecialchars($company_code) ?>"><?= htmlspecialchars($company_code) ?></option>
                  </select>
                  <label for="company_code">Company Code <span class="text-danger">*</span></label>
                </div>
              </div>

              <div class="col-md-4">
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
                <input type="text" class="form-control mt-2 d-none" id="unique_code_input" name="unique_code_input" placeholder="Enter custom unique code">
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="brand_model" name="brand_model" placeholder="Brand / Model">
                  <label for="brand_model">Brand / Model</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="specification" name="specification" placeholder="Specification">
                  <label for="specification">Specification</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="prd_serial_number" name="prd_serial_number" placeholder="PRD Serial Number" required>
                  <label for="prd_serial_number">PRD Serial Number <span class="text-danger">*</span></label>
                </div>
              </div>

              <!-- Assignment Type -->
              <div class="col-md-4">
                <div class="form-floating">
                  <select class="form-select" id="assignment_type" name="assignment_type" required>
                    <option value="employee" selected>Employee Assignment</option>
                    <option value="department">Department Assignment</option>
                  </select>
                  <label for="assignment_type">Assignment Type <span class="text-danger">*</span></label>
                </div>
              </div>

              <!-- Assigned Department -->
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="assigned_department" name="assigned_department" placeholder="Assigned Department">
                  <label for="assigned_department">Assigned Department</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="existing_user" name="existing_user" placeholder="Existing User">
                  <label for="existing_user">Existing User</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="number" class="form-control" id="existing_user_id" name="existing_user_id" placeholder="Existing User ID">
                  <label for="existing_user_id">Existing User ID</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="user_designation" name="user_designation" placeholder="Existing User Designation">
                  <label for="user_designation">Existing User Designation</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="existing_section" name="existing_section" placeholder="Existing User's Section" readonly>
                  <label for="existing_section">Existing User's Section</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="existing_dept" name="existing_dept" placeholder="Existing User's Dept.">
                  <label for="existing_dept">Existing User's Dept.</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="existing_company" name="existing_company" placeholder="Existing User's Company">
                  <label for="existing_company">Existing User's Company</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="type" name="type" placeholder="Type">
                  <label for="type">Type</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="color_bw" name="color_bw" placeholder="Color / B&W">
                  <label for="color_bw">Color / B&W</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="toner_cartiage" name="toner_cartiage" placeholder="Toner / Cartridge">
                  <label for="toner_cartiage">Toner / Cartridge</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="purchase_from" name="purchase_from" placeholder="Purchase From">
                  <label for="purchase_from">Purchase From</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="date" class="form-control" id="purchase_date" name="purchase_date" placeholder="Purchase Date" required>
                  <label for="purchase_date">Purchase Date <span style="color: red;">*</span></label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="warranty_period" name="warranty_period" placeholder="Warranty Period">
                  <label for="warranty_period">Warranty Period</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="present_condition" name="present_condition" placeholder="Present Condition">
                  <label for="present_condition">Present Condition</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="installed_location" name="installed_location" placeholder="Installed Location">
                  <label for="installed_location">Installed Location</label>
                </div>
              </div>

              <?php
              $cc_entry_fields = render_custom_entry_fields($pdo, 'printer');
              if ($cc_entry_fields !== '') {
                echo '<div class="col-span-3 cc-custom-heading"><hr><h6 style="color:#0f766e;">Custom Fields</h6></div>';
                echo $cc_entry_fields;
              }
              ?>

              <div class="col-span-3">
                <div class="form-floating">
                  <textarea class="form-control" id="comments" name="comments" rows="4" placeholder="Comments"></textarea>
                  <label for="comments">Comments</label>
                </div>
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
      $table_name = strtolower($category);

      if (empty($company_code)) {
        die("Error: Company code is required.");
      }

      // Number of records per page
      $records_per_page = 20;
      $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
      $offset = ($page - 1) * $records_per_page;

      $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total 
FROM $table_name 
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
      $query = "SELECT * FROM $table_name 
WHERE ((company_code = :company_code  
AND delete_flag = 0 
AND transfer_flag = 0 AND scrap_flag = 0) 
OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))";

      $params = [':company_code' => $company_code];

      // Prepare query dynamically
      if (!empty($search)) {
          $clean_search = trim($search);

          $stmt = $pdo->prepare("SELECT * FROM $table_name 
              WHERE (purbani_serial_number = :exact_search
                  OR prd_serial_number = :exact_search
                  OR existing_user = :exact_search
                  OR CAST(existing_user_id AS CHAR) = :exact_search
                  OR assigned_department = :exact_search
                  OR existing_dept = :exact_search)
              AND delete_flag = 0 AND (transfer_flag = 0 OR location = :company_code)");

          $stmt->bindValue(':exact_search', $clean_search, PDO::PARAM_STR);
          $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
          $stmt->execute();
          $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
          $total_items = count($items);
          $total_pages = 1;
      } else {
          $query = "SELECT * FROM $table_name 
              WHERE ((company_code = :company_code  
              AND delete_flag = 0 
              AND transfer_flag = 0 AND scrap_flag = 0) 
              OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))
              ORDER BY serial_no LIMIT :offset, :limit";

          $stmt = $pdo->prepare($query);
          $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
          $stmt->bindValue(':offset', (int) $offset, PDO::PARAM_INT);
          $stmt->bindValue(':limit', (int) $records_per_page, PDO::PARAM_INT);
          $stmt->execute();
          $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
      }
  ?>

      <!-- Your HTML code remains the same, below is where the company code is printed in the page -->
      <div class="search-container search-container-modern">
        <form class="search-form" action="printer.php" method="GET">
          <input type="text" placeholder="Search" name="search" value="<?= htmlspecialchars($search) ?>" required>
          <input type="hidden" name="action" value="view">
          <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
          <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
          <button type="submit"><i class="fa fa-search"></i> Search</button>
        </form>
        <!-- Total Servers Count -->
        <h3 style="color: green;">Total <?= htmlspecialchars($category) ?> for Company <?= htmlspecialchars($company_code) ?>: <?= $total_items ?></h3>
        <?php if ($total_items > 0): ?>
          <button type="button" class="btn btn-danger btn-sm ms-2" onclick="confirmDeleteAll()"><i class="fa fa-trash-alt"></i> Delete All</button>
        <?php endif; ?>
        <!-- Save as CSV Button -->
        <button type="button" class="btn btn-secondary" onclick="downloadCSV()">
          <i class="fa fa-file-csv"></i> Save as CSV
        </button>
      </div>

      <!-- Table Section -->
      <div class="table-container">
        <table class="table" id="data-table">
          <thead>
            <tr>
              <th>Company Code</th>
              <th>Unique Code</th>
              <th>Serial No</th>
              <th>Purbani Serial No</th>
              <th>Item Name</th>
              <th>Brand Model</th>
              <th class="specification-column">Specification</th>
              <th>PRD Serial No</th>
              <th>Assignment Type</th>
              <th>Assigned To</th>
              <th>User Designation</th>
              <th>Existing Dept</th>
              <th>Type</th>
              <th>Color BW</th>
              <th>Toner Cartiage</th>
              <th>Purchase From</th>
              <th>Purchase Date</th>
              <th>Warranty Period</th>
              <th>Present Condition</th>
              <th>Installed Location</th>
              <th>Comments</th>
              <?= render_custom_view_th($pdo, 'printer') ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <tr>
                <td><?= isset($item['company_code']) ? htmlspecialchars($item['company_code']) : '' ?></td>
                <td><?= isset($item['unique_code']) ? htmlspecialchars($item['unique_code']) : '' ?></td>
                <td><?= isset($item['serial_no']) ? htmlspecialchars($item['serial_no']) : '' ?></td>
                <td><?= isset($item['purbani_serial_number']) ? htmlspecialchars($item['purbani_serial_number']) : '' ?></td>
                <td><?= isset($item['item_name']) ? htmlspecialchars($item['item_name']) : '' ?></td>
                <td><?= isset($item['brand_model']) ? htmlspecialchars($item['brand_model']) : '' ?></td>
                <td class="specification-column"><?= isset($item['specification']) ? htmlspecialchars($item['specification']) : '' ?></td>
                <td><?= isset($item['prd_serial_number']) ? htmlspecialchars($item['prd_serial_number']) : '' ?></td>
                <td><?= ucfirst(htmlspecialchars($item['assignment_type'] ?? 'employee')) ?></td>
                <td><?= (isset($item['assignment_type']) && $item['assignment_type'] === 'department') ? htmlspecialchars($item['assigned_department'] ?? '') : (htmlspecialchars($item['existing_user'] ?? '') . (!empty($item['existing_user_id']) ? " (" . htmlspecialchars($item['existing_user_id']) . ")" : "")) ?></td>
                <td><?= isset($item['user_designation']) ? htmlspecialchars($item['user_designation']) : '' ?></td>
                <td><?= isset($item['existing_dept']) ? htmlspecialchars($item['existing_dept']) : '' ?></td>
                <td><?= isset($item['type']) ? htmlspecialchars($item['type']) : '' ?></td>
                <td><?= isset($item['color_bw']) ? htmlspecialchars($item['color_bw']) : '' ?></td>
                <td><?= isset($item['toner_cartiage']) ? htmlspecialchars($item['toner_cartiage']) : '' ?></td>
                <td><?= isset($item['purchase_from']) ? htmlspecialchars($item['purchase_from']) : '' ?></td>
                <td><?= isset($item['purchase_date']) ? htmlspecialchars($item['purchase_date']) : '' ?></td>
                <td><?= isset($item['warranty_period']) ? htmlspecialchars($item['warranty_period']) : '' ?></td>
                <td><?= isset($item['present_condition']) ? htmlspecialchars($item['present_condition']) : '' ?></td>
                <td><?= isset($item['installed_location']) ? htmlspecialchars($item['installed_location']) : '' ?></td>
                <td><?= isset($item['comments']) ? htmlspecialchars($item['comments']) : '' ?></td>
                <?= render_custom_view_td($pdo, 'printer', $item) ?>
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
      $table_name = strtolower($category);

      if (empty($company_code)) {
        die("Error: Company code is required.");
      }

      // Number of records per page
      $records_per_page = 20;
      $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
      $offset = ($page - 1) * $records_per_page;

      // Fetch total items count with company_code filter
      $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total 
          FROM $table_name 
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
      $query = "SELECT * FROM $table_name 
      WHERE ((company_code = :company_code  
      AND delete_flag = 0 
      AND transfer_flag = 0 AND scrap_flag = 0) 
      OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))";

      $params = [':company_code' => $company_code];

      // Prepare query dynamically
      if (!empty($search)) {
          $clean_search = trim($search);

          $stmt = $pdo->prepare("SELECT * FROM $table_name 
              WHERE (purbani_serial_number = :exact_search
                  OR prd_serial_number = :exact_search
                  OR existing_user = :exact_search
                  OR CAST(existing_user_id AS CHAR) = :exact_search
                  OR assigned_department = :exact_search
                  OR existing_dept = :exact_search)
              AND delete_flag = 0 AND (transfer_flag = 0 OR location = :company_code)");

          $stmt->bindValue(':exact_search', $clean_search, PDO::PARAM_STR);
          $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
          $stmt->execute();
          $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
          $total_items = count($items);
          $total_pages = 1;
      } else {
          $query = "SELECT * FROM $table_name 
              WHERE ((company_code = :company_code  
              AND delete_flag = 0 
              AND transfer_flag = 0 AND scrap_flag = 0) 
              OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))
              ORDER BY serial_no LIMIT :offset, :limit";

          $stmt = $pdo->prepare($query);
          $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
          $stmt->bindValue(':offset', (int) $offset, PDO::PARAM_INT);
          $stmt->bindValue(':limit', (int) $records_per_page, PDO::PARAM_INT);
          $stmt->execute();
          $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
      }
  ?>

      <!-- Your HTML code remains the same, below is where the company code is printed in the page -->
      <div class="search-container search-container-modern">
        <form class="search-form" action="printer.php" method="GET">
          <input type="text" placeholder="Search" name="search" value="<?= htmlspecialchars($search) ?>" required>
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
          <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
          <button type="submit"><i class="fa fa-search"></i> Search</button>
        </form>
        <!-- Total Servers Count -->
        <h3 style="color: green;">Total <?= htmlspecialchars($category) ?> for Company <?= htmlspecialchars($company_code) ?>: <?= $total_items ?></h3>
        <?php if ($total_items > 0): ?>
          <button type="button" class="btn btn-danger btn-sm ms-2" onclick="confirmDeleteAll()"><i class="fa fa-trash-alt"></i> Delete All</button>
        <?php endif; ?>
        <?php
        $cc_for_edit = get_custom_columns($pdo, 'printer');
        if (!empty($cc_for_edit)):
        ?>
          <button type="button" class="btn btn-outline-warning btn-sm ms-2" onclick="document.getElementById('ccDropModal').style.display='flex';">
            <i class="fa fa-minus"></i> Delete Column
          </button>
        <?php endif; ?>
        <!-- Save as CSV Button -->
      </div>

      <!-- Delete Custom Column Modal -->
      <?php if (!empty($cc_for_edit)): ?>
      <div id="ccDropModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:9999; align-items:center; justify-content:center;">
        <div style="background:#fff; border-radius:10px; padding:24px; width:min(420px, 92vw); box-shadow:0 10px 30px rgba(0,0,0,.2);">
          <h5 style="margin-bottom:16px; color:#b45309;">Delete Custom Column</h5>
          <p style="color:#6b7280; font-size:0.9rem;">Select a column to permanently remove it (data will be lost).</p>
          <form method="POST" action="printer.php" onsubmit="return confirm('Are you sure you want to delete this column permanently?');">
            <input type="hidden" name="cc_action" value="drop_column">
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

      <!-- Table Section -->
      <div class="edit-table-container">
        <table class="edit-table">
          <thead>
            <tr>
              <th>Company Code</th>
              <th>Unique Code</th>
              <th>Serial No</th>
              <th>Purbani Serial No</th>
              <th>Item Name</th>
              <th>Brand Model</th>
              <th>Specification</th>
              <th>PRD Serial No</th>
              <th>Assignment Type</th>
              <th>Employee ID</th>
              <th>Existing User</th>
              <th>User Designation</th>
              <th>Assigned Department</th>
              <th>Existing Dept</th>
              <th>Type</th>
              <th>Color BW</th>
              <th>Toner Cartiage</th>
              <th>Purchase From</th>
              <th>Purchase Date</th>
              <th>Warranty Period</th>
              <th>Present Condition</th>
              <th>Installed Location</th>
              <th>Comments</th>
              <?= render_custom_edit_th($pdo, 'printer') ?>
              <th class="actions-column">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <tr>
                <form action="printer.php?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" method="POST">
                  <td><input type="text" name="company_code" value="<?= htmlspecialchars($item['company_code'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="unique_code" value="<?= htmlspecialchars($item['unique_code'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="serial_no" value="<?= htmlspecialchars($item['serial_no'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="purbani_serial_number" value="<?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="item_name" value="<?= htmlspecialchars($item['item_name'] ?? '') ?>"></td>
                  <td><input type="text" name="brand_model" value="<?= htmlspecialchars($item['brand_model'] ?? '') ?>"></td>
                  <td><input type="text" name="specification" value="<?= htmlspecialchars($item['specification'] ?? '') ?>"></td>
                  <td><input type="text" name="prd_serial_number" value="<?= htmlspecialchars($item['prd_serial_number'] ?? '') ?>" readonly></td>
                  <td>
                    <select name="assignment_type" class="edit-assignment-type">
                      <option value="employee" <?= ($item['assignment_type'] ?? 'employee') === 'employee' ? 'selected' : '' ?>>Employee</option>
                      <option value="department" <?= ($item['assignment_type'] ?? '') === 'department' ? 'selected' : '' ?>>Department</option>
                    </select>
                  </td>
                  <td><input type="text" name="existing_user_id" class="edit-existing-user-id" value="<?= htmlspecialchars($item['existing_user_id'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_user" class="edit-existing-user" value="<?= htmlspecialchars($item['existing_user'] ?? '') ?>"></td>
                  <td><input type="text" name="user_designation" class="edit-user-designation" value="<?= htmlspecialchars($item['user_designation'] ?? '') ?>"></td>
                  <td><input type="text" name="assigned_department" class="edit-assigned-department" value="<?= htmlspecialchars($item['assigned_department'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_dept" class="edit-existing-dept" value="<?= htmlspecialchars($item['existing_dept'] ?? '') ?>"></td>
                  <td><input type="text" name="type" value="<?= htmlspecialchars($item['type'] ?? '') ?>"></td>
                  <td><input type="text" name="color_bw" value="<?= htmlspecialchars($item['color_bw'] ?? '') ?>"></td>
                  <td><input type="text" name="toner_cartiage" value="<?= htmlspecialchars($item['toner_cartiage'] ?? '') ?>"></td>
                  <td><input type="text" name="purchase_from" value="<?= htmlspecialchars($item['purchase_from'] ?? '') ?>"></td>
                  <td><input type="date" name="purchase_date" value="<?= !empty($item['purchase_date']) ? date('Y-m-d', strtotime($item['purchase_date'])) : '' ?>"></td>
                  <td><input type="text" name="warranty_period" value="<?= htmlspecialchars($item['warranty_period'] ?? '') ?>"></td>
                  <td><input type="text" name="present_condition" value="<?= htmlspecialchars($item['present_condition'] ?? '') ?>"></td>
                  <td><input type="text" name="installed_location" value="<?= htmlspecialchars($item['installed_location'] ?? '') ?>"></td>
                  <td><input type="text" name="comments" value="<?= htmlspecialchars($item['comments'] ?? '') ?>"></td>
                  <?= render_custom_edit_td($pdo, 'printer', $item) ?>
                  <td class="actions-column">
                    <div class="button-group">
                      <button type="submit" class="btn btn-success btn-sm">Save</button>
                      <button type="button" class="btn btn-danger btn-sm" onclick="confirmDelete('<?= $item['purbani_serial_number'] ?>')">Delete</button>
                      <!-- Trigger button -->
                      <button type="button" class="btn btn-primary btn-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#transferModal"
                        onclick="openTransferModal('<?= htmlspecialchars(json_encode($item)) ?>', '<?= urlencode($company_code) ?>', '<?= urlencode($category) ?>')">
                        Transfer
                      </button>
                      <button type="button" class="btn btn-warning btn-sm" onclick="confirmScrap('<?= $item['purbani_serial_number'] ?>')">Scrap</button>
                    </div>
                  </td>
                </form>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Transfer Modal -->
      <div class="modal fade" id="transferModal" tabindex="-1" aria-labelledby="transferModalLabel" aria-hidden="true">
        <div class="modal-dialog">
          <div class="modal-content">
            <div class="modal-header">
              <h5 class="modal-title" id="transferModalLabel">Transfer Item</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="transferForm" method="POST">
              <div class="modal-body">
                <input type="hidden" name="purbani_serial_number" id="transferPurbaniSerialNo">
                <input type="hidden" name="current_location" id="transferCurrentLocation">
                <div class="mb-3">
                  <label for="transferLocation" class="form-label">Select New Location</label>
                  <select class="form-control" id="transferLocation" name="new_location" required>
                    <?php
                    // Define factory names
                    $factory_names = get_factory_names();

                    // Dynamically exclude the current factory
                    $current_factory = $short_code; // This should hold the current factory short code dynamically

                    foreach ($factory_names as $short_code => $full_name) {
                      if ($short_code !== $current_factory) {
                        echo "<option value='{$short_code}'>{$full_name} ({$short_code})</option>";
                      }
                    }
                    ?>
                  </select>
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Transfer</button>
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
<script src="js/employee_autofill.js"></script>
<script src="js/stock_in_autofill.js"></script>

<?php if ($action !== 'entry') { include('bulk_import.php'); } ?>
</body>

</html>







