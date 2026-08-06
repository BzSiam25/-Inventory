<?php
// Include the database connection
include('config.php');
include('custom_columns_helper.php');

// Set session cookie parameters for modern browser compatibility
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => false, // Set to true if using HTTPS
    'httponly' => true,
    'samesite' => 'Lax'
]);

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
$serialNo = 2000; // Default starting serial number


// Retrieve the action parameter from the URL
$action = isset($_GET['action']) ? htmlspecialchars($_GET['action']) : 'entry'; // Default to 'entry' if no action is passed

$category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : 'laptop';
$table_name = strtolower($category);

$short_names = [];
if ($category) {
  try {
    // Standardize category name for list lookup (e.g., 'laptop' or 'Laptop')
    $list_category = ($category === 'laptop') ? 'Laptop' : ucfirst(strtolower($category));
    $stmt = $pdo->prepare("SELECT short_name FROM list WHERE item_name = :category");
    $stmt->bindParam(':category', $list_category);
    $stmt->execute();
    $short_names = $stmt->fetchAll(PDO::FETCH_COLUMN);
  } catch (Exception $e) {
    $message = "Error fetching short names: " . $e->getMessage();
    $alert_type = "danger";
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cc_action'])) {
    if ($_POST['cc_action'] === 'add_column') {
        $res = add_custom_column($pdo, 'laptop', $_POST['cc_label'] ?? '', $_POST['cc_type'] ?? 'text');
        $_SESSION['message'] = $res[1];
        $_SESSION['alert_type'] = $res[0] ? 'success' : 'danger';
        header("Location: laptop.php?company=" . urlencode($company_code) . "&action=entry&category=laptop");
        exit();
    }
    if ($_POST['cc_action'] === 'drop_column') {
        $res = drop_custom_column($pdo, 'laptop', $_POST['cc_column'] ?? '');
        $_SESSION['message'] = $res[1];
        $_SESSION['alert_type'] = $res[0] ? 'success' : 'danger';
        header("Location: laptop.php?company=" . urlencode($company_code) . "&action=edit&category=laptop");
        exit();
    }
}

if ($action == 'entry') {
  if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get form data and process it
    $company_code = $_POST['company_code'];
    $unique_code = $_POST['unique_code']; // Selected short_name used as unique_code
    $category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
    $item_name = ucfirst(strtolower($category));
    $prd_serial_number = $_POST['prd_serial_number']; // User input for Serial Number
    $brand_model = $_POST['brand_model'];
    $processor = $_POST['processor'];
    $ram = $_POST['ram'];
    $nv = $_POST['nv'];
    $ssd = $_POST['ssd'];
    $hdd = $_POST['hdd'];
    $display_size = floatval($_POST['display_size']); 
    $display_size = number_format($display_size, 2, '.', '');
    $existing_user = $_POST['existing_user'];
    $existing_user_id = empty($_POST['existing_user_id']) ? null : $_POST['existing_user_id'];
    $existing_user_designation = $_POST['existing_user_designation'];
    $existing_section = $_POST['existing_section'];
    $existing_dept = $_POST['existing_dept'];
    $existing_company = $_POST['existing_company'];
    $purchased_for_user = $_POST['purchased_for_user'];
    $purchased_for_user_id = empty($_POST['purchased_for_user_id']) ? null : $_POST['purchased_for_user_id'];
    $purchased_for_user_section = $_POST['purchased_for_user_section'];
    $purchased_for_user_company = $_POST['purchased_for_user_company'];
    $purchased_for_dept = $_POST['purchased_for_dept'];
    $purchase_date = empty($_POST['purchase_date']) ? '0000-00-00' : $_POST['purchase_date'];
    $replacement_warranty = $_POST['replacement_warranty'];
    $service_warranty = $_POST['service_warranty'];
    $purchase_from_vendor = $_POST['purchase_from_vendor'];
    $present_condition = $_POST['present_condition'];
    $servicing_date = empty($_POST['servicing_date']) ? '0000-00-00' : $_POST['servicing_date'];
    $comments = $_POST['comments'];
    $emp_id = $_SESSION['emp_id'];

    // Query the database to get the last serial number
    $stmt = $pdo->prepare("SELECT MAX(serial_no) AS last_serial_no FROM laptop");
    $stmt->execute();
    $result = $stmt->fetch();

    // If there is no existing record, start from 1001
    $serialNo = ($result['last_serial_no']) ? $result['last_serial_no'] + 1 : 1;

    // Generate the Purbani Serial Number
    $purbani_serial_number = $company_code . '-' . $unique_code . '-' . $serialNo;

    // Prepare SQL to insert data into the database
    $custom_data = collect_custom_post($pdo, 'laptop');
    $extra_cols = '';
    $extra_placeholders = '';
    $extra_binds = [];
    foreach ($custom_data as $ccol => $cval) {
        $extra_cols .= ", `$ccol`";
        $extra_placeholders .= ", :$ccol";
        $extra_binds[":$ccol"] = $cval;
    }

    $sql = "INSERT INTO laptop (company_code, unique_code, purbani_serial_number, item_name, prd_serial_number, 
                                     brand_model, processor, ram, nv, ssd, hdd, display_size, existing_user, existing_user_id, 
                                     existing_user_designation, existing_section, existing_dept, existing_company, purchased_for_user, 
                                     purchased_for_user_id, purchased_for_user_section, purchased_for_user_company, purchased_for_dept, purchase_date, replacement_warranty, service_warranty, 
                                  purchase_from_vendor, present_condition, servicing_date, comments, serial_no, emp_id, date_and_time$extra_cols) 
              VALUES (:company_code, :unique_code, :purbani_serial_number, :item_name, :prd_serial_number, 
                      :brand_model, :processor, :ram, :nv, :ssd, :hdd, :display_size, :existing_user, :existing_user_id, 
                      :existing_user_designation, :existing_section, :existing_dept, :existing_company, :purchased_for_user, 
                      :purchased_for_user_id, :purchased_for_user_section, :purchased_for_user_company, :purchased_for_dept, :purchase_date, :replacement_warranty, :service_warranty, 
                      :purchase_from_vendor,:present_condition,
                      :servicing_date, :comments, :serial_no, :emp_id, NOW()$extra_placeholders)";

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':company_code', $company_code);
    $stmt->bindParam(':unique_code', $unique_code);
    $stmt->bindParam(':purbani_serial_number', $purbani_serial_number);
    $stmt->bindParam(':item_name', $item_name);
    $stmt->bindParam(':prd_serial_number', $prd_serial_number);
    $stmt->bindParam(':brand_model', $brand_model);
    $stmt->bindParam(':processor', $processor);
    $stmt->bindParam(':ram', $ram);
    $stmt->bindParam(':nv', $nv);
    $stmt->bindParam(':ssd', $ssd);
    $stmt->bindParam(':hdd', $hdd);
    $stmt->bindParam(':display_size', $display_size);
    $stmt->bindParam(':existing_user', $existing_user);
    $stmt->bindParam(':existing_user_id', $existing_user_id);
    $stmt->bindParam(':existing_user_designation', $existing_user_designation);
    $stmt->bindParam(':existing_section', $existing_section);
    $stmt->bindParam(':existing_dept', $existing_dept);
    $stmt->bindParam(':existing_company', $existing_company);
    $stmt->bindParam(':purchased_for_user', $purchased_for_user);
    $stmt->bindParam(':purchased_for_user_id', $purchased_for_user_id);
    $stmt->bindParam(':purchased_for_user_section', $purchased_for_user_section);
    $stmt->bindParam(':purchased_for_user_company', $purchased_for_user_company);
    $stmt->bindParam(':purchased_for_dept', $purchased_for_dept);
    $stmt->bindParam(':purchase_date', $purchase_date);
    $stmt->bindParam(':replacement_warranty', $replacement_warranty);
    $stmt->bindParam(':service_warranty', $service_warranty);
    $stmt->bindParam(':purchase_from_vendor', $purchase_from_vendor);
    $stmt->bindParam(':present_condition', $present_condition);
    $stmt->bindParam(':servicing_date', $servicing_date);
    $stmt->bindParam(':comments', $comments);
    $stmt->bindParam(':serial_no', $serialNo);
    $stmt->bindParam(':emp_id', $emp_id);

    // Bind custom column values
    foreach ($extra_binds as $ph => $bv) {
        $stmt->bindValue($ph, $bv);
    }

    try {
      if ($stmt->execute()) {
        $_SESSION['message'] = "New record created successfully.";
        $_SESSION['alert_type'] = "success";

        // Auto Stock Out & Deduct Stock if item was assigned from Stock In
        handle_asset_assignment_stock_out($pdo, $category, $company_code, $_POST);

        // If purbani_serial_number existed as In Stock, mark it as Assigned
        if (!empty($purbani_serial_number)) {
            try {
                $pdo->prepare("UPDATE laptop SET present_condition = 'Assigned' WHERE purbani_serial_number = ? AND (present_condition = 'In Stock' OR present_condition IS NULL OR present_condition = '')")
                    ->execute([$purbani_serial_number]);
            } catch (Exception $ex) {}
        }
      }
    } catch (PDOException $e) {
      if ($e->getCode() == 23000) {
        $_SESSION['message'] = "Error: A laptop with this PRD Serial Number already exists.";
        $_SESSION['alert_type'] = "danger";
      } else {
        $_SESSION['message'] = "Database Error: " . $e->getMessage();
        $_SESSION['alert_type'] = "danger";
      }
    }
  }
} elseif (in_array($action, ['edit', 'transfer'])) {
  if (isset($_GET['delete'])) {
    try {
      $purbani_serial_number = $_GET['purbani_serial_number'];
      $company_code = $_GET['company'];
      $category = $_GET['category'];
      $table_name = strtolower($category);

      $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE purbani_serial_number = :purbani_serial_number");
      $stmt->execute([':purbani_serial_number' => $purbani_serial_number]);
      $item = $stmt->fetch(PDO::FETCH_ASSOC);

      if ($item) {
        insert_binned_or_scrapped_record($pdo, 'recycle_bin', $item);

        // Step 3: Update delete_flag = 1 in original table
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
    $redirect_url = "laptop.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category);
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
    $redirect_url = "laptop.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category);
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
        // Step 2: Handle the location column. If location is NULL, set it to the company code
        if (empty($item['location'])) {
          $item['location'] = $company_code;
        }

        // Step 3: Insert the selected data into the scrap table
        insert_binned_or_scrapped_record($pdo, 'scrap', $item, false);

        // Step 4: Update scrap_flag to 1 in the original table using purbani_serial_number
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
    $redirect_url = "laptop.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category);
    header("Location: $redirect_url");
    exit;
  } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
      // Extract purbani_serial_number from POST data
      $purbani_serial_number = $_POST['purbani_serial_number'];

      // Fetch old record for edit history
      $old_stmt = $pdo->prepare("SELECT * FROM $table_name WHERE purbani_serial_number = :psn");
      $old_stmt->execute([':psn' => $purbani_serial_number]);
      $old_record = $old_stmt->fetch(PDO::FETCH_ASSOC);

      // Get the existing history from the database
      $existing_history = $_POST['existing_hw_history'] ?? '';
      $existing_history = str_replace('\n', "\n", $existing_history);


      $editable_line = trim($_POST['editable_hw_entry'] ?? '');
      preg_match('/^(\d{2}-\d{2}-\d{4}) - (.*)$/', $editable_line, $match);
      $last_entry_date = $match[1] ?? '';
      $last_editable = $match[2] ?? '';
      $reconstructed_last_entry = '';
      if (!empty($last_entry_date)) {
        $reconstructed_last_entry = $last_entry_date . ' - ' . $last_editable;
      }

      // Get the older entries (all except the last one)
      $lines = preg_split("/\r\n|\n|\r/", $existing_history);
      array_pop($lines); // Remove the last line (we're replacing it with the reconstructed one)

      // Start building the final history
      $final_hw_history = implode(' ', $lines); // space instead of newline

      // Add the reconstructed last entry if it exists
      if (!empty($reconstructed_last_entry)) {
        if (!empty($final_hw_history)) {
          $final_hw_history .= ' ' . $reconstructed_last_entry;
        } else {
          $final_hw_history = $reconstructed_last_entry;
        }
      }

      // Handle new entry
      $new_change = trim($_POST['h_w_replace_history'] ?? '');
      if (!empty($new_change)) {
        $new_entry = date('d-m-Y') . ' - ' . $new_change;
        if (!empty($final_hw_history)) {
          $final_hw_history .= ' ' . $new_entry;
        } else {
          $final_hw_history = $new_entry;
        }
      }

      $purchase_date = empty($_POST['purchase_date']) ? '0000-00-00' : $_POST['purchase_date'];
      $servicing_date = empty($_POST['servicing_date']) ? '0000-00-00' : $_POST['servicing_date'];
      $existing_user_id = empty($_POST['existing_user_id']) ? null : $_POST['existing_user_id'];
      $purchased_for_user_id = empty($_POST['purchased_for_user_id']) ? null : $_POST['purchased_for_user_id'];
      $display_size = floatval($_POST['display_size']); 
      $display_size = number_format($display_size, 2, '.', '');

      // Update the record
      $custom_data = collect_custom_post($pdo, 'laptop');
      $extra_set = '';
      $extra_binds_u = [];
      foreach ($custom_data as $ccol => $cval) {
        $extra_set .= ", `$ccol` = :$ccol";
        $extra_binds_u[":$ccol"] = $cval;
      }

      $sql = "UPDATE $table_name SET company_code = :company_code,unique_code = :unique_code,
      purbani_serial_number = :purbani_serial_number,item_name = :item_name,prd_serial_number = :prd_serial_number,
      brand_model = :brand_model,processor = :processor,ram = :ram,nv = :nv,ssd = :ssd,hdd = :hdd,display_size = :display_size,
      existing_user = :existing_user,existing_user_id = :existing_user_id,existing_user_designation = :existing_user_designation,
      existing_section = :existing_section,existing_dept = :existing_dept,existing_company = :existing_company,purchased_for_user = :purchased_for_user,
      purchased_for_user_id = :purchased_for_user_id,purchased_for_user_section = :purchased_for_user_section,purchased_for_user_company = :purchased_for_user_company,purchased_for_dept = :purchased_for_dept, purchase_date = :purchase_date,replacement_warranty = :replacement_warranty,
      service_warranty = :service_warranty,purchase_from_vendor = :purchase_from_vendor,
      present_condition = :present_condition,servicing_date = :servicing_date,comments = :comments,
      h_w_replace_history = :final_hw_history$extra_set

        WHERE purbani_serial_number = :purbani_serial_number";

      // Prepare the statement
      $stmt = $pdo->prepare($sql);

      // Bind the values from the POST request
      $stmt->bindParam(':company_code', $_POST['company_code']);
      $stmt->bindParam(':unique_code', $_POST['unique_code']);
      $stmt->bindParam(':item_name', $_POST['item_name']);
      $stmt->bindParam(':prd_serial_number', $_POST['prd_serial_number']);
      $stmt->bindParam(':brand_model', $_POST['brand_model']);
      $stmt->bindParam(':processor', $_POST['processor']);
      $stmt->bindParam(':ram', $_POST['ram']);
      $stmt->bindParam(':nv', $_POST['nv']);
      $stmt->bindParam(':ssd', $_POST['ssd']);
      $stmt->bindParam(':hdd', $_POST['hdd']);
      $stmt->bindParam(':display_size', $display_size);
      $stmt->bindParam(':existing_user', $_POST['existing_user']);
      $stmt->bindParam(':existing_user_id', $existing_user_id);
      $stmt->bindParam(':existing_user_designation', $_POST['existing_user_designation']);
      $stmt->bindParam(':existing_section', $_POST['existing_section']);
      $stmt->bindParam(':existing_dept', $_POST['existing_dept']);
      $stmt->bindParam(':existing_company', $_POST['existing_company']);
      $stmt->bindParam(':purchased_for_user', $_POST['purchased_for_user']);
      $stmt->bindParam(':purchased_for_user_id', $purchased_for_user_id);
      $stmt->bindParam(':purchased_for_user_section', $_POST['purchased_for_user_section']);
      $stmt->bindParam(':purchased_for_user_company', $_POST['purchased_for_user_company']);
      $stmt->bindParam(':purchased_for_dept', $_POST['purchased_for_dept']);
      $stmt->bindParam(':purchase_date', $purchase_date);
      $stmt->bindParam(':replacement_warranty', $_POST['replacement_warranty']);
      $stmt->bindParam(':service_warranty', $_POST['service_warranty']);
      $stmt->bindParam(':purchase_from_vendor', $_POST['purchase_from_vendor']);
      $stmt->bindParam(':present_condition', $_POST['present_condition']);
      $stmt->bindParam(':servicing_date', $servicing_date);
      $stmt->bindParam(':comments', $_POST['comments']);
      $stmt->bindParam(':final_hw_history', $final_hw_history);
      $stmt->bindParam(':purbani_serial_number', $purbani_serial_number);

      // Bind custom column values
      foreach ($extra_binds_u as $ph => $bv) {
        $stmt->bindValue($ph, $bv);
      }

      // Execute the query
      if ($stmt->execute()) {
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
      if (is_numeric($search)) {
        $stmt = $pdo->prepare("SELECT * FROM $table_name 
              WHERE ((serial_no = :search OR purbani_serial_number = :search OR prd_serial_number = :search OR existing_user_id = :search OR purchased_for_user_id = :search) 
              AND delete_flag = 0 AND (transfer_flag = 0 OR location = :company_code))");
        $stmt->bindValue(':search', $search);
      } else {
        $stmt = $pdo->prepare("SELECT * FROM $table_name 
              WHERE ((purbani_serial_number = :search OR prd_serial_number = :search OR brand_model LIKE :search_like OR existing_user LIKE :search_like OR purchased_for_user LIKE :search_like) 
              AND delete_flag = 0 AND (transfer_flag = 0 OR location = :company_code))");
        $stmt->bindValue(':search', $search);
        $stmt->bindValue(':search_like', "%$search%");
      }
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
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg==" crossorigin="anonymous" referrerpolicy="no-referrer" />
  <link rel="stylesheet" href="css/all.css">

  <style>
    body {
        overflow-x: hidden !important;
        overflow-y: auto !important;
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
    // Refresh the page after 3 seconds if a message is displayed
    document.addEventListener("DOMContentLoaded", () => {
      const flashMessage = document.getElementById("flashMessage");
      if (flashMessage) {
        setTimeout(() => {
          flashMessage.style.display = "none"; // Hide the flash message after 3 seconds
          var action = "<?php echo $action; ?>";
          const companyCode = "<?php echo $short_code; ?>";
          
        }, 3000);
      }
    });

    /* modal */
    document.addEventListener('DOMContentLoaded', function() {
      const historyModal = document.getElementById('historyModal');

      // Check if the modal exists on the page
      if (historyModal) {
        const modalHistoryContent = document.getElementById('modalHistoryContent');

        // Add event listener to the modal
        historyModal.addEventListener('show.bs.modal', function(event) {
          const button = event.relatedTarget; // Button that triggered the modal
          const history = button.getAttribute('data-history'); // Extract history data

          // Check if there is history content
          if (!history || history.trim() === '') {
            modalHistoryContent.innerHTML = 'No changed yet'; // Show message if no history
          } else {
            modalHistoryContent.innerHTML = history.replace(/\n/g, '<br>'); // Update modal content
          }
        });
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

        const deleteUrl = `laptop.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}&purbani_serial_number=${encodeURIComponent(purbaniSerialNo)}&delete=true`;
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

        const deleteUrl = `laptop.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}&delete_all=true`;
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

        const scrapUrl = `laptop.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}&purbani_serial_number=${encodeURIComponent(purbaniSerialNo)}&scrap=true`;

        window.location.href = scrapUrl;
      }
    }

    function openTransferModal(itemJson, company, category) {
      const item = JSON.parse(itemJson);
      document.getElementById('transferPurbaniSerialNo').value = item.purbani_serial_number;
      document.getElementById('transferCurrentLocation').value = item.installed_location;

      const form = document.getElementById('transferForm');
      form.action = `laptop.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}`;

      const transferInput = document.createElement('input');
      transferInput.type = 'hidden';
      transferInput.name = 'transfer';
      transferInput.value = 'true';
      form.appendChild(transferInput);
    }
  </script>
</head>

<body>
  <?php $container_class = 'container py-2'; ?>
  <div class="<?= $container_class ?>">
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
          <form method="POST" action="laptop.php">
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
        <form action="laptop.php?action=entry&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" method="POST">
            <div class="entry-form-grid">
              <?php include 'stock_in_autofill_card.php'; ?>
              <!-- Company Code and Unique Code -->
              <div class="col-md-4">
                <div class="form-floating">
                  <select class="form-select" id="company_code" name="company_code" required>
                    <option value="" disabled <?= empty($company_code) ? 'selected' : '' ?>></option>
                    <?php foreach ($factory_names as $code => $name): ?>
                      <option value="<?= htmlspecialchars($code) ?>" <?= ($company_code == $code) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($code) ?> (<?= htmlspecialchars($name) ?>)
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <label for="company_code">Company Code <span class="text-danger">*</span></label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <select id="unique_code" name="unique_code" class="form-select" onchange="handleOtherOption()" aria-label="Select or type Unique Code" required>
                    <option value="" selected></option>
                    <?php foreach ($short_names as $short_name): ?>
                      <option value="<?php echo htmlspecialchars($short_name); ?>"><?php echo htmlspecialchars($short_name); ?></option>
                    <?php endforeach; ?>
                    <option value="Other">Other</option>
                  </select>
                  <label for="unique_code">Unique Code <span class="text-danger">*</span></label>
                </div>
                <input type="text" class="form-control d-none" id="unique_code_input" name="unique_code_input" placeholder="Enter custom unique code" required />
              </div>

              <!-- Serial Number -->
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="prd_serial_number" name="prd_serial_number" placeholder="Item Serial" required>
                  <label for="prd_serial_number">PRD Serial Number <span class="text-danger">*</span></label>
                </div>
              </div>

              <!-- Brand Model and Processor -->
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="brand_model" name="brand_model" placeholder="Enter Brand / Model">
                  <label for="brand_model">Brand/Model</label>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="processor" name="processor" placeholder="Processor">
                  <label for="processor">Processor</label>
                </div>
              </div>

              <!-- RAM and Display Size -->
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="ram" name="ram" placeholder="Ram">
                  <label for="ram">RAM (GB)</label>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="number" class="form-control" id="display_size" name="display_size" step="any" placeholder="Display Size">
                  <label for="display_size">Display Size (inch)</label>
                </div>
              </div>

              <!-- NV, SSD, HDD -->
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="nv" name="nv" placeholder="NVMe">
                  <label for="nv">NVMe</label>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="ssd" name="ssd" placeholder="SSD">
                  <label for="ssd">SSD</label>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="hdd" name="hdd" placeholder="HDD">
                  <label for="hdd">HDD</label>
                </div>
              </div>

              <!-- Existing User Details -->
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

              <!-- Remaining User and Purchase Info -->
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="existing_user_designation" name="existing_user_designation" placeholder="Existing User Designation">
                  <label for="existing_user_designation">Existing User Designation</label>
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
                  <input type="text" class="form-control" id="existing_company" name="existing_company" placeholder="Existing User's Company" readonly>
                  <label for="existing_company">Existing User's Company</label>
                </div>
              </div>

              <!-- Purchased For User Details -->
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="purchased_for_user" name="purchased_for_user" placeholder="Purchased for User">
                  <label for="purchased_for_user">Purchased for User</label>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="number" class="form-control" id="purchased_for_user_id" name="purchased_for_user_id" placeholder="Purchased for User ID">
                  <label for="purchased_for_user_id">Purchased for User ID</label>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="purchased_for_user_designation" name="purchased_for_user_designation" placeholder="Purchased for User Designation" readonly>
                  <label for="purchased_for_user_designation">Purchased for User Designation</label>
                </div>
              </div>

              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="purchased_for_user_section" name="purchased_for_user_section" placeholder="Purchased for User's Section" readonly>
                  <label for="purchased_for_user_section">Purchased for User's Section</label>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="purchased_for_dept" name="purchased_for_dept" placeholder="Purchased for User Dept">
                  <label for="purchased_for_dept">Purchased for User Dept</label>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="purchased_for_user_company" name="purchased_for_user_company" placeholder="Purchased for User Company" readonly>
                  <label for="purchased_for_user_company">Purchased for User Company</label>
                </div>
              </div>

              <!-- Purchase Date and Warranty Period -->
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="date" class="form-control" id="purchase_date" name="purchase_date" placeholder="Purchase Date" required>
                  <label for="purchase_date">Purchase Date <span style="color: red;">*</span></label>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="replacement_warranty" name="replacement_warranty" placeholder="Replacement Warranty">
                  <label for="replacement_warranty">Replacement Warranty</label>
                </div>
              </div>
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="service_warranty" name="service_warranty" placeholder="Service Warranty">
                  <label for="service_warranty">Service Warranty</label>
                </div>
              </div>

              <!-- Vendor and Condition -->
              <div class="col-md-4">
                <div class="form-floating">
                  <input type="text" class="form-control" id="purchase_from_vendor" name="purchase_from_vendor" placeholder="Purchased from Vendor">
                  <label for="purchase_from_vendor">Purchased from Vendor</label>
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
                  <input type="date" class="form-control" id="servicing_date" name="servicing_date" placeholder="Servicing Date">
                  <label for="servicing_date">Servicing Date</label>
                </div>
              </div>

              <?php
              // Custom dynamic columns (entry form) — rendered BEFORE Comments
              $cc_entry_fields = render_custom_entry_fields($pdo, 'laptop');
              if ($cc_entry_fields !== '') {
                echo '<div class="col-span-3 cc-custom-heading"><hr><h6 style="color:#0f766e;">Custom Fields</h6></div>';
                echo $cc_entry_fields;
              }
              ?>

              <!-- Comments -->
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

      // Get the current page number from the URL, default is 1
      $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
      $offset = ($page - 1) * $records_per_page;

      // Search filter
      $search = isset($_GET['search']) ? trim($_GET['search']) : '';

      // Base query for counting and fetching
      $where_clause = " WHERE ((company_code = :company_code  
    AND delete_flag = 0 
    AND transfer_flag = 0 AND scrap_flag = 0) 
    OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))";

      $params = [':company_code' => $company_code];

      // Prepare query dynamically
      if (!empty($search)) {
        if (is_numeric($search)) {
          $search_condition = " AND (serial_no = :search OR purbani_serial_number = :search OR prd_serial_number = :search OR existing_user_id = :search OR purchased_for_user_id = :search)";
        } else {
          $search_condition = " AND (purbani_serial_number = :search OR prd_serial_number = :search OR brand_model LIKE :search_like OR existing_user LIKE :search_like OR purchased_for_user LIKE :search_like)";
        }

        // 1. Get total items for this specific search
        $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM $table_name $where_clause $search_condition");
        $total_items_stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
        $total_items_stmt->bindValue(':search', $search, PDO::PARAM_STR);
        if (!is_numeric($search)) {
          $total_items_stmt->bindValue(':search_like', "%$search%", PDO::PARAM_STR);
        }
        $total_items_stmt->execute();
        $total_items = $total_items_stmt->fetchColumn();
        $total_pages = ceil($total_items / $records_per_page);

        // 2. Fetch the paginated items
        $query = "SELECT * FROM $table_name $where_clause $search_condition ORDER BY serial_no LIMIT :offset, :limit";
        $stmt = $pdo->prepare($query);
        $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
        $stmt->bindValue(':search', $search, PDO::PARAM_STR);
        if (!is_numeric($search)) {
          $stmt->bindValue(':search_like', "%$search%", PDO::PARAM_STR);
        }
        $stmt->bindValue(':offset', (int) $offset, PDO::PARAM_INT);
        $stmt->bindValue(':limit', (int) $records_per_page, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
      } else {
        // 1. Get total items for this specific filter
        $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM $table_name $where_clause");
        $total_items_stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
        $total_items_stmt->execute();
        $total_items = $total_items_stmt->fetchColumn();

        $total_pages = ceil($total_items / $records_per_page);

        // 2. Fetch the paginated items
        $query = "SELECT * FROM $table_name $where_clause ORDER BY serial_no LIMIT :offset, :limit";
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
        <form class="search-form" action="laptop.php" method="GET">
          <input type="text" placeholder="Search" name="search" value="<?= htmlspecialchars($search) ?>" required>
          <input type="hidden" name="action" value="view">
          <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
          <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
          <button type="submit"><i class="fa fa-search"></i> Search</button>
        </form>
        <!-- Total Servers Count -->
        <h3 style="color: green;">Total <?= htmlspecialchars($category) ?> for Company <?= htmlspecialchars($company_code) ?>: <?= $total_items ?></h3>
        <?php if ($total_items > 0): ?>
          <button type="button" class="btn btn-danger btn-sm ms-2" onclick="confirmDeleteAll()">
            <i class="fa fa-trash-alt"></i> Delete All
          </button>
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
              <th>PRD Serial Number</th>
              <th>Brand Model</th>
              <th>Processor</th>
              <th>Ram (GB)</th>
              <th>NVMe</th>
              <th>SSD</th>
              <th>HDD</th>
              <th>Display Size (Inch)</th>
              <th>Existing User</th>
              <th>Existing User ID</th>
              <th>Existing User Designation</th>
              <th>Existing Section</th>
              <th>Existing Dept</th>
              <th>Existing Company</th>
              <th>Purchased For User</th>
              <th>Purchased For User ID</th>
              <th>Purchased For User Section</th>
              <th>Purchased For User Company</th>
              <th>Purchased For Dept</th>
              <th>Purchase Date</th>
              <th>Replacement Warranty</th>
              <th>Service Warranty</th>
              <th>Purchased From Vendor</th>
              <th>Present Condition</th>
              <th>Servicing Date</th>
              <th>H/W Replace History</th>
              <th>Comments</th>
              <?= render_custom_view_th($pdo, 'laptop') ?>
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
                <td><?= isset($item['prd_serial_number']) ? htmlspecialchars($item['prd_serial_number']) : '' ?></td>
                <td><?= isset($item['brand_model']) ? htmlspecialchars($item['brand_model']) : '' ?></td>
                <td><?= isset($item['processor']) ? htmlspecialchars($item['processor']) : '' ?></td>
                <td><?= isset($item['ram']) ? htmlspecialchars($item['ram']) : '' ?></td>
                <td><?= isset($item['nv']) ? htmlspecialchars($item['nv']) : '' ?></td>
                <td><?= isset($item['ssd']) ? htmlspecialchars($item['ssd']) : '' ?></td>
                <td><?= isset($item['hdd']) ? htmlspecialchars($item['hdd']) : '' ?></td>
                <td><?= isset($item['display_size']) ? htmlspecialchars($item['display_size']) : '' ?></td>
                <td><?= isset($item['existing_user']) ? htmlspecialchars($item['existing_user']) : '' ?></td>
                <td><?= isset($item['existing_user_id']) ? htmlspecialchars($item['existing_user_id']) : '' ?></td>
                <td><?= isset($item['existing_user_designation']) ? htmlspecialchars($item['existing_user_designation']) : '' ?></td>
                <td><?= isset($item['existing_section']) ? htmlspecialchars($item['existing_section']) : '' ?></td>
                <td><?= isset($item['existing_dept']) ? htmlspecialchars($item['existing_dept']) : '' ?></td>
                <td><?= isset($item['existing_company']) ? htmlspecialchars($item['existing_company']) : '' ?></td>
                <td><?= isset($item['purchased_for_user']) ? htmlspecialchars($item['purchased_for_user']) : '' ?></td>
                <td><?= isset($item['purchased_for_user_id']) ? htmlspecialchars($item['purchased_for_user_id']) : '' ?></td>
                <td><?= isset($item['purchased_for_user_section']) ? htmlspecialchars($item['purchased_for_user_section']) : '' ?></td>
                <td><?= isset($item['purchased_for_user_company']) ? htmlspecialchars($item['purchased_for_user_company']) : '' ?></td>
                <td><?= isset($item['purchased_for_dept']) ? htmlspecialchars($item['purchased_for_dept']) : '' ?></td>
                <td><?= isset($item['purchase_date']) ? htmlspecialchars($item['purchase_date']) : '' ?></td>
                <td><?= isset($item['replacement_warranty']) ? htmlspecialchars($item['replacement_warranty']) : '' ?></td>
                <td><?= isset($item['service_warranty']) ? htmlspecialchars($item['service_warranty']) : '' ?></td>
                <td><?= isset($item['purchase_from_vendor']) ? htmlspecialchars($item['purchase_from_vendor']) : '' ?></td>
                <td><?= isset($item['present_condition']) ? htmlspecialchars($item['present_condition']) : '' ?></td>
                <td><?= isset($item['servicing_date']) ? htmlspecialchars($item['servicing_date']) : '' ?></td>
                <td>
                  <button class="btn btn-link" data-bs-toggle="modal" data-bs-target="#historyModal" data-history="<?= !empty($item['h_w_replace_history']) ? str_replace("\n", '<br>', htmlspecialchars($item['h_w_replace_history'])) : '' ?>">
                    View History
                  </button>
                </td>
                <td><?= isset($item['comments']) ? htmlspecialchars($item['comments']) : '' ?></td>
                <?= render_custom_view_td($pdo, 'laptop', $item) ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Modal -->
      <div class="modal fade" id="historyModal" tabindex="-1" aria-labelledby="historyModalLabel" aria-hidden="true">
        <div class="modal-dialog">
          <div class="modal-content">
            <div class="modal-header">
              <h5 class="modal-title" id="historyModalLabel">Hardware Replace History</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="modalHistoryContent">
              <!-- History will be dynamically loaded here -->
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
          </div>
        </div>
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
      $where_clause = " WHERE ((company_code = :company_code  
      AND delete_flag = 0 
      AND transfer_flag = 0 AND scrap_flag = 0) 
      OR (location = :company_code AND delete_flag = 0 AND scrap_flag = 0))";

      $params = [':company_code' => $company_code];

      // Prepare query dynamically
      if (!empty($search)) {
        if (is_numeric($search)) {
          $search_condition = " AND (serial_no = :search OR purbani_serial_number = :search OR prd_serial_number = :search OR existing_user_id = :search OR purchased_for_user_id = :search)";
        } else {
          $search_condition = " AND (purbani_serial_number = :search OR prd_serial_number = :search OR brand_model LIKE :search_like OR existing_user LIKE :search_like OR purchased_for_user LIKE :search_like)";
        }

        // 1. Get total items for this specific search
        $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM $table_name $where_clause $search_condition");
        $total_items_stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
        $total_items_stmt->bindValue(':search', $search, PDO::PARAM_STR);
        if (!is_numeric($search)) {
          $total_items_stmt->bindValue(':search_like', "%$search%", PDO::PARAM_STR);
        }
        $total_items_stmt->execute();
        $total_items = $total_items_stmt->fetchColumn();
        $total_pages = ceil($total_items / $records_per_page);

        // 2. Fetch the paginated items
        $query = "SELECT * FROM $table_name $where_clause $search_condition ORDER BY serial_no LIMIT :offset, :limit";
        $stmt = $pdo->prepare($query);
        $stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
        $stmt->bindValue(':search', $search, PDO::PARAM_STR);
        if (!is_numeric($search)) {
          $stmt->bindValue(':search_like', "%$search%", PDO::PARAM_STR);
        }
        $stmt->bindValue(':offset', (int) $offset, PDO::PARAM_INT);
        $stmt->bindValue(':limit', (int) $records_per_page, PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
      } else {
        // 1. Get total items for this specific filter
        $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM $table_name $where_clause");
        $total_items_stmt->bindValue(':company_code', $company_code, PDO::PARAM_STR);
        $total_items_stmt->execute();
        $total_items = $total_items_stmt->fetchColumn();

        $total_pages = ceil($total_items / $records_per_page);

        // 2. Fetch the paginated items
        $query = "SELECT * FROM $table_name $where_clause ORDER BY serial_no LIMIT :offset, :limit";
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
        <form class="search-form" action="laptop.php" method="GET">
          <input type="text" placeholder="Search" name="search" value="<?= htmlspecialchars($search) ?>" required>
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="company" value="<?= htmlspecialchars($company_code) ?>">
          <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
          <button type="submit"><i class="fa fa-search"></i> Search</button>
        </form>
        <!-- Total Servers Count -->
        <h3 style="color: green;">Total <?= htmlspecialchars($category) ?> for Company <?= htmlspecialchars($company_code) ?>: <?= $total_items ?></h3>
        <?php if ($total_items > 0): ?>
          <button type="button" class="btn btn-danger btn-sm ms-2" onclick="confirmDeleteAll()">
            <i class="fa fa-trash-alt"></i> Delete All
          </button>
        <?php endif; ?>
        <?php
        $cc_for_edit = get_custom_columns($pdo, 'laptop');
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
          <form method="POST" action="laptop.php" onsubmit="return confirm('Are you sure you want to delete this column permanently?');">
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
              <th>PRD Serial Number</th>
              <th>Brand Model</th>
              <th>Processor</th>
              <th>Ram(GB)</th>
              <th>NVMe</th>
              <th>SSD</th>
              <th>HDD</th>
              <th>Display Size(Inch)</th>
              <th>Existing User</th>
              <th>Existing user ID</th>
              <th>Existing user Designation</th>
              <th>Existing user Section</th>
              <th>Existing user Department</th>
              <th>Existing user Company</th>
              <th>Purchased For User</th>
              <th>Purchased For User ID</th>
              <th>Purchased For User Section</th>
              <th>Purchased For User Company</th>
              <th>Purchased For User Dept</th>
              <th>Purchase Date</th>
              <th>Replacement Warranty</th>
              <th>Service Warranty</th>
              <th>Purchased From vendor</th>
              <th>Present Condition</th>
              <th>Servicing Date</th>
              <th> H_W_Replace_History</th>
              <th>Comments</th>
              <?= render_custom_edit_th($pdo, 'laptop') ?>
              <th class="actions-column">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item):

              $item['h_w_replace_history'] = str_replace(["\n", "\r"], ' ', $item['h_w_replace_history'] ?? '');
              $encoded_item = htmlspecialchars(json_encode($item, JSON_HEX_QUOT | JSON_HEX_APOS | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
            ?>
              <tr>
                <form action="laptop.php?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" method="POST">
                  <td><input type="text" name="company_code" value="<?= htmlspecialchars($item['company_code'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="unique_code" value="<?= htmlspecialchars($item['unique_code'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="serial_no" value="<?= htmlspecialchars($item['serial_no'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="purbani_serial_number" value="<?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="item_name" value="<?= htmlspecialchars($item['item_name'] ?? '') ?>"></td>
                  <td><input type="text" name="prd_serial_number" value="<?= htmlspecialchars($item['prd_serial_number'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="brand_model" value="<?= htmlspecialchars($item['brand_model'] ?? '') ?>"></td>
                  <td><input type="text" name="processor" value="<?= htmlspecialchars($item['processor'] ?? '') ?>"></td>
                  <td><input type="text" name="ram" value="<?= htmlspecialchars($item['ram'] ?? '') ?>"></td>
                  <td><input type="text" name="nv" value="<?= htmlspecialchars($item['nv'] ?? '') ?>"></td>
                  <td><input type="text" name="ssd" value="<?= htmlspecialchars($item['ssd'] ?? '') ?>"></td>
                  <td><input type="text" name="hdd" value="<?= htmlspecialchars($item['hdd'] ?? '') ?>"></td>
                  <td><input type="text" name="display_size" value="<?= htmlspecialchars($item['display_size'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_user" value="<?= htmlspecialchars($item['existing_user'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_user_id" value="<?= htmlspecialchars($item['existing_user_id'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_user_designation" value="<?= htmlspecialchars($item['existing_user_designation'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_section" value="<?= htmlspecialchars($item['existing_section'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_dept" value="<?= htmlspecialchars($item['existing_dept'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_company" value="<?= htmlspecialchars($item['existing_company'] ?? '') ?>"></td>
                  <td><input type="text" name="purchased_for_user" value="<?= htmlspecialchars($item['purchased_for_user'] ?? '') ?>"></td>
                  <td><input type="text" name="purchased_for_user_id" value="<?= htmlspecialchars($item['purchased_for_user_id'] ?? '') ?>"></td>
                  <td><input type="text" name="purchased_for_user_section" value="<?= htmlspecialchars($item['purchased_for_user_section'] ?? '') ?>"></td>
                  <td><input type="text" name="purchased_for_user_company" value="<?= htmlspecialchars($item['purchased_for_user_company'] ?? '') ?>"></td>
                  <td><input type="text" name="purchased_for_dept" value="<?= htmlspecialchars($item['purchased_for_dept'] ?? '') ?>"></td>
                  <td><input type="date" name="purchase_date" value="<?php $pd = $item['purchase_date'] ?? ''; echo (!empty($pd) && $pd !== '0000-00-00') ? date('Y-m-d', strtotime($pd)) : ''; ?>"></td>
                  <td><input type="text" name="replacement_warranty" value="<?= htmlspecialchars($item['replacement_warranty'] ?? '') ?>"></td>
                  <td><input type="text" name="service_warranty" value="<?= htmlspecialchars($item['service_warranty'] ?? '') ?>"></td>
                  <td><input type="text" name="purchase_from_vendor" value="<?= htmlspecialchars($item['purchase_from_vendor'] ?? '') ?>"></td>
                  <td><input type="text" name="present_condition" value="<?= htmlspecialchars($item['present_condition'] ?? '') ?>"></td>
                  <td><input type="date" name="servicing_date" value="<?php $sd = $item['servicing_date'] ?? ''; echo (!empty($sd) && $sd !== '0000-00-00') ? date('Y-m-d', strtotime($sd)) : ''; ?>"></td>
                  <td>
                    <!-- Hidden fields for old + date -->
                    <input type="hidden" name="existing_hw_history" value="<?= htmlspecialchars($item['h_w_replace_history'] ?? '') ?>">
                    <?php
                    $lines = preg_split("/\r\n|\n|\r/", $item['h_w_replace_history'] ?? '');
                    $last_line = end($lines);
                    preg_match('/^(\d{2}-\d{2}-\d{4}) - (.*)$/', $last_line, $matches);

                    $textarea_disabled = ''; // default: enabled
                    $textarea_value = '';    // default: empty
                    $last_date = '';         // no hidden field by default

                    if ($matches) {
                      $last_date = $matches[1];
                      $last_editable = $matches[2];
                      $textarea_value = $last_date . ' - ' . $last_editable;
                      array_pop($lines); // Remove last line to isolate older lines
                    } else {
                      // Invalid format (like "No change yet"), disable textarea and leave empty
                      $textarea_disabled = 'disabled';
                    }

                    $older_lines = implode("\n", $lines);
                    ?>

                    <?php if (!empty($last_date)): ?>
                      <input type="hidden" name="last_entry_date" value="<?= htmlspecialchars($last_date) ?>">
                    <?php endif; ?>

                    <!-- Editable last entry -->
                    <textarea name="editable_hw_entry" rows="1" style="width: 180px; font-size: 12px; overflow-y: scroll;" title="Edit last H/W entry" <?= $textarea_disabled ?>><?= htmlspecialchars($textarea_value) ?></textarea>

                    <!-- New entry box -->
                    <input type="text" name="h_w_replace_history" placeholder="Add new H/W note..." style="width: 180px; font-size: 12px;" title="Append new entry with today's date">
                  </td>


                  <td><input type="text" name="comments" value="<?= htmlspecialchars($item['comments'] ?? '') ?>"></td>
                  <?= render_custom_edit_td($pdo, 'laptop', $item) ?>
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

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>



<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/employee_autofill.js"></script>
<script src="js/stock_in_autofill.js"></script>
</body>

</html>









