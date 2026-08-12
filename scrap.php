<?php
// Include the database connection
include('config.php');

session_start();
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
$serialNo = 1000; // Default starting serial number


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
// Initialize variables for the form fields to avoid undefined variable warnings
$company_code = $unique_code = $item_name = $brand_model = $specification = $prd_serial_number = $reason_for_recycled = $comments = "";

if ($action == 'edit') {
  if (isset($_GET['delete'])) {
    try {
      // Get parameters from the URL
      $purbani_serial_number = $_GET['purbani_serial_number'];
      $unique_code = $_GET['unique_code'];

      // Table mapping
      $table_mapping = [
        'SVR' => 'server',
        'LP'  => 'laptop',
        'DC'  => 'desktop_pc',
        'PRNT' => 'printer',
        'SCN' => 'scanner',
        'RT'  => 'router_and_ap',
        'SW'  => 'switch',
        'PHTR' => 'photocopier',
        'DVR' => 'dvr_nvr',
        'NVR' => 'dvr_nvr',
        'CCTV' => 'cctv',
        'PRJ' => 'projector',
        'PBX' => 'pabx',
        'ATT' => 'attendance_device',
        'OTH' => 'accessories_and_others'
      ];

      // Ensure valid unique_code
      if (!isset($table_mapping[$unique_code])) {
        throw new Exception("Unknown type code: $unique_code");
      }

      $mapped_table = $table_mapping[$unique_code];

      // Delete from main table
      $stmt1 = $pdo->prepare("DELETE FROM $table_name WHERE purbani_serial_number = :purbani_serial_number");
      $stmt1->execute([':purbani_serial_number' => $purbani_serial_number]);

      // Delete from mapped table using both unique_code and serial_no
      $stmt2 = $pdo->prepare("DELETE FROM $mapped_table WHERE unique_code = :unique_code AND purbani_serial_number = :purbani_serial_number");
      $stmt2->execute([
        ':unique_code' => $unique_code,
        ':purbani_serial_number' => $purbani_serial_number
      ]);

      $_SESSION['message'] = "Record deleted successfully!";
      $_SESSION['alert_type'] = "success";
    } catch (Exception $e) {
      $_SESSION['message'] = "Error deleting record: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }
  } elseif (isset($_GET['delete_all']) && $_GET['delete_all'] === 'true') {
    try {
      $company_code = $_GET['company'];
      $category = $_GET['category'];
      $table_name = strtolower($category);

      $table_mapping = [
        'SVR' => 'server',
        'LP'  => 'laptop',
        'DC'  => 'desktop_pc',
        'PRNT' => 'printer',
        'SCN' => 'scanner',
        'RT'  => 'router_and_ap',
        'SW'  => 'switch',
        'PHTR' => 'photocopier',
        'DVR' => 'dvr_nvr',
        'NVR' => 'dvr_nvr',
        'CCTV' => 'cctv',
        'PRJ' => 'projector',
        'PBX' => 'pabx',
        'ATT' => 'attendance_device',
        'OTH' => 'accessories_and_others'
      ];

      $stmt = $pdo->prepare("SELECT * FROM $table_name WHERE location = :company_code OR company_code = :company_code");
      $stmt->execute([':company_code' => $company_code]);
      $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

      if (!empty($items)) {
        $pdo->beginTransaction();
        foreach ($items as $item) {
          $p_sn = $item['purbani_serial_number'];
          $u_code = $item['unique_code'];

          $stmt1 = $pdo->prepare("DELETE FROM $table_name WHERE purbani_serial_number = :psn");
          $stmt1->execute([':psn' => $p_sn]);

          if (isset($table_mapping[$u_code])) {
            $mapped_table = $table_mapping[$u_code];
            $stmt2 = $pdo->prepare("DELETE FROM `$mapped_table` WHERE unique_code = :uc AND purbani_serial_number = :psn");
            $stmt2->execute([':uc' => $u_code, ':psn' => $p_sn]);
          }
        }
        $pdo->commit();
        $_SESSION['message'] = "All scrap records for this company deleted successfully!";
        $_SESSION['alert_type'] = "success";
      } else {
        $_SESSION['message'] = "No scrap records found to delete!";
        $_SESSION['alert_type'] = "warning";
      }
    } catch (Exception $e) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $_SESSION['message'] = "Error deleting records: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }
    header("Location: scrap.php?action=edit&company=$company_code&category=$category");
    exit;
  } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
      // Extract serial_no from POST data
      $purbani_serial_number = $_POST['purbani_serial_number'];

      $company_code = $_GET['company'];
      $category = $_GET['category'];

      // Prepare SQL to update data in the database
      $sql = "UPDATE $table_name SET 
            company_code = :company_code,
            unique_code = :unique_code,
            purbani_serial_number = :purbani_serial_number,
            item_name = :item_name,
            brand_model = :brand_model,
            specification = :specification,
            purchase_date = :purchase_date,
            warranty_period = :warranty_period,
            present_condition = :present_condition,
            comments = :comments,
            serial_no = :serial_no,
            prd_serial_number = :prd_serial_number,
            used_for = :used_for,
            installed_location = :installed_location,
            purchase_from = :purchase_from,
            purchase_from_vendor = :purchase_from_vendor,
            processor = :processor,
            ram = :ram,
            nv = :nv,
            ssd = :ssd,
            hdd = :hdd,
            display_size = :display_size,
            existing_user = :existing_user,
            existing_user_id = :existing_user_id,
            existing_user_designation = :existing_user_designation,
            existing_dept = :existing_dept,
            existing_company = :existing_company,
            purchased_for_user = :purchased_for_user,
            purchased_for_user_designation = :purchased_for_user_designation,
            purchased_for_user_id = :purchased_for_user_id,
            replacement_warranty = :replacement_warranty,
            service_warranty = :service_warranty,
            servicing_date = :servicing_date,
            h_w_replace_history = :h_w_replace_history,
            motherboard = :motherboard,
            existing_user_name = :existing_user_name,
            purchased_for_dept = :purchased_for_dept,
            type = :type,
            color_bw = :color_bw,
            toner_cartiage = :toner_cartiage,
            purchase_for = :purchase_for,
            mode = :mode,
            quantity = :quantity,
            assign_date = :assign_date,
            user_id = :user_id,
            user_designation = :user_designation,
            user_dept = :user_dept
        WHERE purbani_serial_number = :purbani_serial_number";

      // Prepare the statement
      $stmt = $pdo->prepare($sql);

      // Assign default values for optional parameters
      $display_size = !empty($_POST['display_size']) ? $_POST['display_size'] : NULL;
      $existing_user_id = !empty($_POST['existing_user_id']) ? $_POST['existing_user_id'] : NULL;
      $purchased_for_user_id = !empty($_POST['purchased_for_user_id']) ? $_POST['purchased_for_user_id'] : NULL;
      $servicing_date = !empty($_POST['servicing_date']) ? $_POST['servicing_date'] : NULL;
      $quantity = !empty($_POST['quantity']) ? $_POST['quantity'] : NULL;
      $assign_date = !empty($_POST['assign_date']) ? $_POST['assign_date'] : NULL;
      $user_id = !empty($_POST['user_id']) ? $_POST['user_id'] : NULL;

      // Bind parameters
      $stmt->bindParam(':company_code', $_POST['company_code']);
      $stmt->bindParam(':unique_code', $_POST['unique_code']);
      $stmt->bindParam(':item_name', $_POST['item_name']);
      $stmt->bindParam(':brand_model', $_POST['brand_model']);
      $stmt->bindParam(':specification', $_POST['specification']);
      $stmt->bindParam(':purchase_date', $_POST['purchase_date']);
      $stmt->bindParam(':warranty_period', $_POST['warranty_period']);
      $stmt->bindParam(':present_condition', $_POST['present_condition']);
      $stmt->bindParam(':comments', $_POST['comments']);
      $stmt->bindParam(':serial_no', $_POST['serial_no']);
      $stmt->bindParam(':prd_serial_number', $_POST['prd_serial_number']);
      $stmt->bindParam(':used_for', $_POST['used_for']);
      $stmt->bindParam(':installed_location', $_POST['installed_location']);
      $stmt->bindParam(':purchase_from', $_POST['purchase_from']);
      $stmt->bindParam(':purchase_from_vendor', $_POST['purchase_from_vendor']);
      $stmt->bindParam(':processor', $_POST['processor']);
      $stmt->bindParam(':ram', $_POST['ram']);
      $stmt->bindParam(':nv', $_POST['nv']);
      $stmt->bindParam(':ssd', $_POST['ssd']);
      $stmt->bindParam(':hdd', $_POST['hdd']);
      $stmt->bindParam(':display_size', $display_size);
      $stmt->bindParam(':existing_user', $_POST['existing_user']);
      $stmt->bindParam(':existing_user_id', $existing_user_id);
      $stmt->bindParam(':existing_user_designation', $_POST['existing_user_designation']);
      $stmt->bindParam(':existing_dept', $_POST['existing_dept']);
      $stmt->bindParam(':existing_company', $_POST['existing_company']);
      $stmt->bindParam(':purchased_for_user', $_POST['purchased_for_user']);
      $stmt->bindParam(':purchased_for_user_designation', $_POST['purchased_for_user_designation']);
      $stmt->bindParam(':purchased_for_user_id', $purchased_for_user_id);
      $stmt->bindParam(':replacement_warranty', $_POST['replacement_warranty']);
      $stmt->bindParam(':service_warranty', $_POST['service_warranty']);
      $stmt->bindParam(':servicing_date', $servicing_date);
      $stmt->bindParam(':h_w_replace_history', $_POST['h_w_replace_history']);
      $stmt->bindParam(':motherboard', $_POST['motherboard']);
      $stmt->bindParam(':existing_user_name', $_POST['existing_user_name']);
      $stmt->bindParam(':purchased_for_dept', $_POST['purchased_for_dept']);
      $stmt->bindParam(':type', $_POST['type']);
      $stmt->bindParam(':color_bw', $_POST['color_bw']);
      $stmt->bindParam(':toner_cartiage', $_POST['toner_cartiage']);
      $stmt->bindParam(':purchase_for', $_POST['purchase_for']);
      $stmt->bindParam(':mode', $_POST['mode']);
      $stmt->bindParam(':quantity', $_POST['quantity']);
      $stmt->bindParam(':assign_date', $assign_date);
      $stmt->bindParam(':user_id', $user_id);
      $stmt->bindParam(':user_designation', $_POST['user_designation']);
      $stmt->bindParam(':user_dept', $_POST['user_dept']);
      $stmt->bindParam(':purbani_serial_number', $purbani_serial_number);

      // Execute the query
      if ($stmt->execute()) {
        // Success message
        $_SESSION['message'] = "Record updated successfully!";
        $_SESSION['alert_type'] = "success";
      }
      $redirect_url = "scrap.php?action=edit&company=" . urlencode($company_code) . "&category=" . urlencode($category);
      header("Location: $redirect_url");
      exit;
    } catch (Exception $e) {
      // Error message
      $_SESSION['message'] = "Error updating record: " . $e->getMessage();
      $_SESSION['alert_type'] = "danger";
    }
    // Fetch records again after updating (for display purposes)
    try {
      // Check if a search term is provided
      $search = isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '';

      // Prepare the query based on whether a search term exists
      if ($search) {
        $stmt = $pdo->prepare("SELECT * FROM $table_name 
           WHERE serial_no LIKE :search 
           OR prd_serial_number LIKE :search 
           OR brand_model LIKE :search");
        $stmt->bindValue(':search', "%$search%");
      } else {
        $stmt = $pdo->prepare("SELECT * FROM $table_name");
      }

      // Execute the query
      $stmt->execute();
      $items = $stmt->fetchAll(PDO::FETCH_ASSOC); // Fetch all records
    } catch (Exception $e) {
      $message = "Error fetching items: " . $e->getMessage();
      $alert_type = "danger";
    }
  }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Scrap Item Entry Form</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/scrap.css">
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
    body > div > .container {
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
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    document.addEventListener("DOMContentLoaded", function() {
      // Define DOM elements
      const companyCodeInput = document.getElementById("company_code");
      const uniqueCodeSelect = document.getElementById("unique_code");
      const serialNumberDropdown = document.getElementById("serial_no");

      // Map unique codes to corresponding table suffixes
      const uniqueCodeToTable = {
        DC: "desktop_pc",
        LP: "laptop",
        RT: "router_ap",
        SW: "switch",
        SVR: "server",
        CCTV: "cctv",
        DVR: "dvr_nvr",
        NVR: "dvr_nvr",
        PBX: "pabx",
        PRNT: "printer",
        SCN: "scanner",
        PHTR: "photocopier",
        ATT: "attendance_device",
        PRJ: "projector",
        OTH: "accessories_others",
      };

      // Update serial number dropdown based on inputs
      function updateSerialNumberOptions() {
        const companyCode = companyCodeInput.value.trim();
        const uniqueCode = uniqueCodeSelect.value.trim();
        const tableName = uniqueCodeToTable[uniqueCode] || "";

        // Clear existing options in the dropdown
        serialNumberDropdown.innerHTML = "";

        if (companyCode && tableName) {
          // Make an AJAX request to fetch serial numbers from the server
          fetch(`fetch_prd_serial_numbers.php?table=${companyCode}_${tableName}`)
            .then((response) => response.json())
            .then((data) => {
              if (data && Array.isArray(data)) {
                // Populate the dropdown with the fetched serial numbers
                data.forEach((serialNumber) => {
                  const option = document.createElement("option");
                  option.value = serialNumber;
                  option.textContent = serialNumber;
                  serialNumberDropdown.appendChild(option);
                });
              } else {
                // Add a default option if no data is returned
                const defaultOption = document.createElement("option");
                defaultOption.value = "";
                defaultOption.textContent = "No Serial Numbers Available";
                serialNumberDropdown.appendChild(defaultOption);
              }
            })
            .catch((error) => {
              console.error("Error fetching serial numbers:", error);
              const errorOption = document.createElement("option");
              errorOption.value = "";
              errorOption.textContent = "Error fetching serial numbers";
              serialNumberDropdown.appendChild(errorOption);
            });
        } else {
          // Add a default empty option if inputs are missing
          const defaultOption = document.createElement("option");
          defaultOption.value = "";
          defaultOption.textContent = "-- Select Serial Number --";
          serialNumberDropdown.appendChild(defaultOption);
        }
      }

      // Attach event listeners
      companyCodeInput.addEventListener("input", updateSerialNumberOptions);
      uniqueCodeSelect.addEventListener("change", updateSerialNumberOptions);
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

    function confirmDelete(purbaniSerialNo, uniqueCode) {
      if (confirm('Are you sure you want to delete this item?')) {
        const urlParams = new URLSearchParams(window.location.search);
        const company = urlParams.get('company');
        const category = urlParams.get('category');

        if (!company || !category) {
          alert("Error: Company or category is missing!");
          return;
        }

        const deleteUrl = `scrap.php?action=edit&company=${encodeURIComponent(company)}&category=${encodeURIComponent(category)}&purbani_serial_number=${encodeURIComponent(purbaniSerialNo)}&unique_code=${encodeURIComponent(uniqueCode)}&delete=true`;

        window.location.href = deleteUrl;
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
            modalHistoryContent.innerHTML = 'No Hardware item changed yet'; // Show message if no history
          } else {
            modalHistoryContent.innerHTML = history.replace(/\n/g, '<br>'); // Update modal content
          }
        });
      }
    });

    function SaveToCSV() {
      const table = document.getElementById('data-table');
      const rows = table.querySelectorAll('tr');
      let csvContent = '';

      // Loop through rows and extract cell text
      rows.forEach(row => {
        const cells = row.querySelectorAll('th, td');
        const rowContent = Array.from(cells).map(cell => {
          // Check if the cell contains the "View History" button
          const button = cell.querySelector('button');
          if (button) {
            // Get the actual history content from the data-history attribute of the button
            const historyContent = button.getAttribute('data-history');
            return `"${historyContent.replace(/"/g, '""')}"`; // Escape any quotes in the history content
          } else {
            // Otherwise, just return the normal cell content
            return `"${cell.innerText.replace(/"/g, '""')}"`;
          }
        }).join(',');

        csvContent += rowContent + '\n';
      });

      // Create a Blob and download link
      const blob = new Blob([csvContent], {
        type: 'text/csv;charset=utf-8;'
      });
      const link = document.createElement('a');
      const fileName = 'table_data.csv';

      if (navigator.msSaveBlob) { // For IE 10+
        navigator.msSaveBlob(blob, fileName);
      } else {
        link.href = URL.createObjectURL(blob);
        link.setAttribute('download', fileName);
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
      }
    }

    function confirmDeleteAll() {
      if (confirm('WARNING: Are you sure you want to delete ALL scrap items for this company?')) {
        window.location.href = `scrap.php?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>&delete_all=true`;
      }
    }
  </script>
</head>

<body>
  <div class="container py-2">
    <?php include 'toast.php'; ?>

    <!-- Form Heading -->
    <h2 class="text-center mb-3"><?= $company_name ?> - <?= $category ?> - <?= ucfirst($action) ?> Report</h2>

    <?php if ($action == 'view'): ?>
      <div class="container">
        <?php
        $company_code = isset($_GET['company']) ? trim($_GET['company']) : '';
        $category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
        $table_name = strtolower($category);

        // Number of records per page
        $records_per_page = 20;

        // Get the current page number from the URL, default is 1
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $offset = ($page - 1) * $records_per_page;

        // Fetch the total number of rows in the table
        $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM $table_name");
        $total_items_stmt->execute();
        $total_items = $total_items_stmt->fetch()['total'];

        // Calculate the total number of pages
        $total_pages = ceil($total_items / $records_per_page);

        // Prepare the SQL query to fetch the current page's data
        $search = isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '';
        $unique_code_filter = isset($_GET['unique_code']) ? htmlspecialchars($_GET['unique_code']) : '';

        // Fetch all unique codes for the dropdown
        $unique_codes_stmt = $pdo->prepare("SELECT DISTINCT unique_code FROM $table_name");
        $unique_codes_stmt->execute();
        $unique_codes = $unique_codes_stmt->fetchAll(PDO::FETCH_COLUMN);

        // Build base query
        $query = "
SELECT * FROM $table_name 
WHERE 1=1
";

        // Add search condition if provided
        if ($search) {
          $query .= " AND (serial_no LIKE :search OR prd_serial_number LIKE :search OR prd_serial_number LIKE :search OR brand_model LIKE :search)";
        }

        // Add unique_code filter if selected
        if (!empty($unique_code_filter)) {
          $query .= " AND unique_code = :unique_code";
        }

        // Add order and limit
        $query .= " ORDER BY serial_no LIMIT :offset, :limit";

        // Prepare the final query
        $stmt = $pdo->prepare($query);

        // Bind values
        if ($search) {
          $stmt->bindValue(':search', "%$search%");
        }
        if (!empty($unique_code_filter)) {
          $stmt->bindValue(':unique_code', $unique_code_filter);
        }
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);

        // Execute
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        ?>

        <!-- Search Form and Dropdown -->
        <div class="search-container search-container-modern">
          <div class="d-flex">
            <!-- Search Input Form -->
            <form class="search-form" action="scrap.php" method="GET">
              <input type="text" placeholder="Search by serial no, number or brand" name="search" value="<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>">
              <input type="hidden" name="action" value="view">
              <input type="hidden" name="company" value="<?= isset($_GET['company']) ? htmlspecialchars($_GET['company']) : '' ?>">
              <input type="hidden" name="category" value="<?= isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '' ?>">
              <button type="submit"><i class="fas fa-search"></i> Search</button>
            </form>

            <!-- Scrap Dropdown Form -->
            <form class="scrap-form" action="scrap.php" method="GET">
              <input type="hidden" name="action" value="view">
              <input type="hidden" name="company" value="<?= isset($_GET['company']) ? htmlspecialchars($_GET['company']) : '' ?>">
              <input type="hidden" name="category" value="<?= isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '' ?>">
              <select name="unique_code" onchange="this.form.submit()">
                <option value="">All Scrap</option>
                <?php foreach ($unique_codes as $code): ?>
                  <option value="<?= htmlspecialchars($code) ?>" <?= isset($_GET['unique_code']) && $_GET['unique_code'] == $code ? 'selected' : '' ?>>
                    <?= htmlspecialchars($code) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <button type="submit"><i class="fas fa-filter"></i> Filter</button>
            </form>
          </div>

          <!-- Save as CSV Button -->
          <button type="button" class="btn-secondary" onclick="SaveToCSV()">
            <i class="fas fa-file-csv"></i> Export to CSV
          </button>
        </div>

        <!-- Table Section -->
        <div class="table-container">
          <table class="table" id="data-table">
            <thead>
              <th>Company Code</th>
              <th>Unique Code</th>
              <th>Serial No</th>
              <th>Purbani Serial No</th>
              <th>Item Name</th>
              <th>Brand Model</th>
              <th class="specification-column">Specification</th>
              <th>Purchase Date</th>
              <th>Warranty Period</th>
              <th>Present Condition</th>
              <th>Comments</th>
              <th>PRD Serial Number</th>
              <th>Used For</th>
              <th>Installed Location</th>
              <th>Purchase From</th>
              <th>Purchase From Vendor</th>
              <th>Processor</th>
              <th>RAM</th>
              <th>NVMe</th>
              <th>SSD</th>
              <th>HDD</th>
              <th>Display Size</th>
              <th>Existing User</th>
              <th>Existing User ID</th>
              <th>Existing User Designation</th>
              <th>Existing Dept</th>
              <th>Existing Company</th>
              <th>Purchased For User</th>
              <th>Purchased For User Designation</th>
              <th>Purchased For User ID</th>
              <th>Replacement Warranty</th>
              <th>Service Warranty</th>
              <th>Servicing Date</th>
              <th>H/W Replace History</th>
              <th>Motherboard</th>
              <th>Existing User Name</th>
              <th>Purchased For Dept</th>
              <th>Type</th>
              <th>Color/BW</th>
              <th>Toner Cartiage</th>
              <th>Purchase For</th>
              <th>Mode</th>
              <th>Quantity</th>
              <th>Assign Date</th>
              <th>User ID</th>
              <th>User Designation</th>
              <th>User Dept</th>
              <th>Emp ID</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $item): ?>
                <td><?= htmlspecialchars($item['company_code'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['unique_code'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['serial_no'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['item_name'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['brand_model'] ?? '') ?></td>
                <td class="specification-column"><?= htmlspecialchars($item['specification'] ?? '') ?></td>
                <td><?= htmlspecialchars(fmt_date($item['purchase_date'] ?? '')) ?></td>
                <td><?= htmlspecialchars($item['warranty_period'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['present_condition'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['comments'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['prd_serial_number'] ?? $item['prd_serial_number'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['used_for'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['installed_location'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['purchase_from'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['purchase_from_vendor'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['processor'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['ram'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['nv'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['ssd'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['hdd'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['display_size'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['existing_user'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['existing_user_id'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['existing_user_designation'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['existing_dept'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['existing_company'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['purchased_for_user'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['purchased_for_user_designation'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['purchased_for_user_id'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['replacement_warranty'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['service_warranty'] ?? '') ?></td>
                <td><?= htmlspecialchars(fmt_date($item['servicing_date'] ?? '')) ?></td>
                <!-- <td><?= htmlspecialchars($item['h_w_replace_history'] ?? '') ?></td> -->
                <td>
                  <button class="btn btn-link" data-bs-toggle="modal" data-bs-target="#historyModal" data-history="<?= !empty($item['h_w_replace_history']) ? str_replace("\n", '<br>', htmlspecialchars($item['h_w_replace_history'])) : '' ?>">
                    View History
                  </button>
                </td>
                <td><?= htmlspecialchars($item['motherboard'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['existing_user_name'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['purchased_for_dept'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['type'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['color_bw'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['toner_cartiage'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['purchase_for'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['mode'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['quantity'] ?? '') ?></td>
                <td><?= htmlspecialchars(fmt_date($item['assign_date'] ?? '')) ?></td>
                <td><?= htmlspecialchars($item['user_id'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['user_designation'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['user_dept'] ?? '') ?></td>
                <td><?= htmlspecialchars($item['emp_id'] ?? '') ?></td>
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

    <?php elseif ($action == 'edit'): ?>

      <?php
      $company_code = isset($_GET['company']) ? trim($_GET['company']) : '';
      $category = isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '';
      $table_name = strtolower($category);
      // Number of records per page
      $records_per_page = 20;

      // Get the current page number from the URL, default is 1
      $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
      $offset = ($page - 1) * $records_per_page;

      // Fetch the total number of rows in the table for a specific company code
      $total_items_stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM $table_name WHERE company_code = :company_code");
      $total_items_stmt->execute([':company_code' => $short_code]);
      $total_items = $total_items_stmt->fetch()['total'];

      // Calculate the total number of pages
      $total_pages = ceil($total_items / $records_per_page);

      // Prepare the SQL query to fetch the current page's data
      $search = isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '';

      // Prepare SQL query with search filter
      if ($search) {
        $stmt = $pdo->prepare("
        SELECT * FROM $table_name 
        WHERE location = :company_code 
        AND (serial_no LIKE :search OR prd_serial_number LIKE :search OR prd_serial_number LIKE :search OR brand_model LIKE :search) ORDER BY serial_no 
        LIMIT :offset, :limit
    ");
        $stmt->bindValue(':search', "%$search%");
      } else {
        $stmt = $pdo->prepare("
        SELECT * FROM $table_name 
        WHERE location = :company_code ORDER BY serial_no
        LIMIT :offset, :limit
    ");
      }

      // Bind required values
      $stmt->bindValue(':company_code', $short_code);

      $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
      $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
      $stmt->execute();
      $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
      ?>

      <!-- Search Form -->
      <div class="search-container search-container-modern d-flex justify-content-between align-items-center">
        <form class="search-form" action="scrap.php" method="GET">
          <input type="text" placeholder="Search by serial no, number or brand" name="search" value="<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>">
          <input type="hidden" name="action" value="edit">
          <input type="hidden" name="company" value="<?= isset($_GET['company']) ? htmlspecialchars($_GET['company']) : '' ?>">
          <input type="hidden" name="category" value="<?= isset($_GET['category']) ? htmlspecialchars($_GET['category']) : '' ?>">
          <button type="submit"><i class="fas fa-search"></i> Search</button>
        </form>
        <button type="button" class="btn btn-danger btn-sm font-weight-bold px-3 ms-2 py-2" onclick="confirmDeleteAll()">
          <i class="fas fa-trash-alt me-1"></i> Delete All
        </button>
      </div>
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
              <th>Purchase Date</th>
              <th>Warranty Period</th>
              <th>Present Condition</th>
              <th>Comments</th>
              <th>PRD Serial Number</th>
              <th>Used For</th>
              <th>Installed Location</th>
              <th>Purchase From</th>
              <th>Purchase From Vendor</th>
              <th>Processor</th>
              <th>RAM</th>
              <th>NVMe</th>
              <th>SSD</th>
              <th>HDD</th>
              <th>Display Size</th>
              <th>Existing User</th>
              <th>Existing User ID</th>
              <th>Existing User Designation</th>
              <th>Existing Dept</th>
              <th>Existing Company</th>
              <th>Purchased For User</th>
              <th>Purchased For User Designation</th>
              <th>Purchased For User ID</th>
              <th>Replacement Warranty</th>
              <th>Service Warranty</th>
              <th>Servicing Date</th>
              <th>H/W Replace History</th>
              <th>Motherboard</th>
              <th>Existing User Name</th>
              <th>Purchased For Dept</th>
              <th>Type</th>
              <th>Color/BW</th>
              <th>Toner Cartridge</th>
              <th>Purchase For</th>
              <th>Mode</th>
              <th>Quantity</th>
              <th>Assign Date</th>
              <th>User ID</th>
              <th>User Designation</th>
              <th>User Dept</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $item): ?>
              <tr>
                <form action="scrap.php?action=edit&company=<?= urlencode($company_code) ?>&category=<?= urlencode($category) ?>" method="POST">
                  <!-- Manually including the fields -->
                  <td><input type="text" name="company_code" value="<?= htmlspecialchars($item['company_code'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="unique_code" value="<?= htmlspecialchars($item['unique_code'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="serial_no" value="<?= htmlspecialchars($item['serial_no'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="purbani_serial_number" value="<?= htmlspecialchars($item['purbani_serial_number'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="item_name" value="<?= htmlspecialchars($item['item_name'] ?? '') ?>"></td>
                  <td><input type="text" name="brand_model" value="<?= htmlspecialchars($item['brand_model'] ?? '') ?>"></td>
                  <td><input type="text" name="specification" value="<?= htmlspecialchars($item['specification'] ?? '') ?>"></td>
                  <td><input type="date" name="purchase_date" value="<?= htmlspecialchars($item['purchase_date'] ?? '') ?>"></td>
                  <td><input type="text" name="warranty_period" value="<?= htmlspecialchars($item['warranty_period'] ?? '') ?>"></td>
                  <td><input type="text" name="present_condition" value="<?= htmlspecialchars($item['present_condition'] ?? '') ?>"></td>
                  <td><input type="text" name="comments" value="<?= htmlspecialchars($item['comments'] ?? '') ?>"></td>
                  <td><input type="text" name="prd_serial_number" value="<?= htmlspecialchars($item['prd_serial_number'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="used_for" value="<?= htmlspecialchars($item['used_for'] ?? '') ?>"></td>
                  <td><input type="text" name="installed_location" value="<?= htmlspecialchars($item['installed_location'] ?? '') ?>"></td>
                  <td><input type="text" name="purchase_from" value="<?= htmlspecialchars($item['purchase_from'] ?? '') ?>"></td>
                  <td><input type="text" name="purchase_from_vendor" value="<?= htmlspecialchars($item['purchase_from_vendor'] ?? '') ?>"></td>
                  <td><input type="text" name="processor" value="<?= htmlspecialchars($item['processor'] ?? '') ?>"></td>
                  <td><input type="text" name="ram" value="<?= htmlspecialchars($item['ram'] ?? '') ?>"></td>
                  <td><input type="text" name="nv" value="<?= htmlspecialchars($item['nv'] ?? '') ?>"></td>
                  <td><input type="text" name="ssd" value="<?= htmlspecialchars($item['ssd'] ?? '') ?>"></td>
                  <td><input type="text" name="hdd" value="<?= htmlspecialchars($item['hdd'] ?? '') ?>"></td>
                  <td><input type="text" name="display_size" value="<?= htmlspecialchars($item['display_size'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_user" value="<?= htmlspecialchars($item['existing_user'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_user_id" value="<?= htmlspecialchars($item['existing_user_id'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_user_designation" value="<?= htmlspecialchars($item['existing_user_designation'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_dept" value="<?= htmlspecialchars($item['existing_dept'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_company" value="<?= htmlspecialchars($item['existing_company'] ?? '') ?>"></td>
                  <td><input type="text" name="purchased_for_user" value="<?= htmlspecialchars($item['purchased_for_user'] ?? '') ?>"></td>
                  <td><input type="text" name="purchased_for_user_designation" value="<?= htmlspecialchars($item['purchased_for_user_designation'] ?? '') ?>"></td>
                  <td><input type="text" name="purchased_for_user_id" value="<?= htmlspecialchars($item['purchased_for_user_id'] ?? '') ?>"></td>
                  <td><input type="text" name="replacement_warranty" value="<?= htmlspecialchars($item['replacement_warranty'] ?? '') ?>"></td>
                  <td><input type="text" name="service_warranty" value="<?= htmlspecialchars($item['service_warranty'] ?? '') ?>"></td>
                  <td><input type="text" name="servicing_date" value="<?= htmlspecialchars($item['servicing_date'] ?? '') ?>"></td>
                  <td><input type="text" name="h_w_replace_history" value="<?= htmlspecialchars($item['h_w_replace_history'] ?? '') ?>" readonly></td>
                  <td><input type="text" name="motherboard" value="<?= htmlspecialchars($item['motherboard'] ?? '') ?>"></td>
                  <td><input type="text" name="existing_user_name" value="<?= htmlspecialchars($item['existing_user_name'] ?? '') ?>"></td>
                  <td><input type="text" name="purchased_for_dept" value="<?= htmlspecialchars($item['purchased_for_dept'] ?? '') ?>"></td>
                  <td><input type="text" name="type" value="<?= htmlspecialchars($item['type'] ?? '') ?>"></td>
                  <td><input type="text" name="color_bw" value="<?= htmlspecialchars($item['color_bw'] ?? '') ?>"></td>
                  <td><input type="text" name="toner_cartiage" value="<?= htmlspecialchars($item['toner_cartiage'] ?? '') ?>"></td>
                  <td><input type="text" name="purchase_for" value="<?= htmlspecialchars($item['purchase_for'] ?? '') ?>"></td>
                  <td><input type="text" name="mode" value="<?= htmlspecialchars($item['mode'] ?? '') ?>"></td>
                  <td><input type="text" name="quantity" value="<?= htmlspecialchars($item['quantity'] ?? '') ?>"></td>
                  <td><input type="text" name="assign_date" value="<?= htmlspecialchars($item['assign_date'] ?? '') ?>"></td>
                  <td><input type="text" name="user_id" value="<?= htmlspecialchars($item['user_id'] ?? '') ?>"></td>
                  <td><input type="text" name="user_designation" value="<?= htmlspecialchars($item['user_designation'] ?? '') ?>"></td>
                  <td><input type="text" name="user_dept" value="<?= htmlspecialchars($item['user_dept'] ?? '') ?>"></td>

                  <td class="actions-column">
                    <div class="button-group">
                      <button type="submit" class="btn btn-success btn-sm">Save</button>
                      <button type="button" class="btn btn-danger btn-sm" onclick="confirmDelete('<?= $item['purbani_serial_number'] ?>', '<?= $item['unique_code'] ?>')">Delete</button>
                    </div>
                  </td>

                </form>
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
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="js/employee_autofill.js"></script>
<script src="js/stock_in_autofill.js"></script>
</body>

</html>






