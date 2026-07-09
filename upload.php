<?php
session_start();

// Check if the user is logged in
if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
  header("Location: login.php");
  exit;
}

$is_admin = isset($_SESSION['is_admin']) && $_SESSION['is_admin'];

// Define the items dropdown options
$items = [
  'Server', 'Laptop', 'Desktop_PC', 'Printer', 'Scanner', 'Router_and_AP',
  'Switch', 'Photocopier', 'DVR_NVR', 'CCTV', 'Projector', 'PABX',
  'Attendance_Device', 'Accessories_and_Others', 'Scrap'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Upload Data - Enterprise Inventory</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
  <style>
      @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
      body {
          font-family: 'Inter', sans-serif;
          background-color: #F5F7FA;
          color: #374151;
      }
      .page-wrapper {
          background-color: #F5F7FA;
          min-height: 100vh;
          padding: 1rem 1.5rem;
      }
      .enterprise-card {
          background: #ffffff;
          border-radius: 12px;
          box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
          padding: 1.25rem;
          margin-bottom: 1rem;
          border: 1px solid #E5E7EB;
      }
      .page-title {
          font-size: 1.35rem;
          font-weight: 700;
          color: #111827;
          margin-bottom: 0.25rem;
      }
      .page-subtitle {
          color: #6B7280;
          font-size: 0.85rem;
          margin-bottom: 1.25rem;
      }
      
      /* Stepper */
      .stepper {
          display: flex;
          justify-content: space-between;
          margin-bottom: 1.5rem;
          position: relative;
      }
      .stepper::before {
          content: "";
          position: absolute;
          top: 15px;
          left: 10%;
          right: 10%;
          height: 2px;
          background: #E5E7EB;
          z-index: 1;
      }
      .step {
          position: relative;
          z-index: 2;
          text-align: center;
          flex: 1;
      }
      .step-circle {
          width: 28px;
          height: 28px;
          border-radius: 50%;
          background: #E5E7EB;
          color: #6B7280;
          display: flex;
          align-items: center;
          justify-content: center;
          font-weight: 600;
          margin: 0 auto 6px auto;
          font-size: 0.8rem;
      }
      .step.active .step-circle {
          background: #2563EB;
          color: #ffffff;
          box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2);
      }
      .step-label {
          font-size: 0.75rem;
          font-weight: 500;
          color: #6B7280;
      }
      .step.active .step-label {
          color: #111827;
          font-weight: 600;
      }

      /* Form Elements */
      .form-label {
          font-weight: 600;
          color: #374151;
          font-size: 0.9rem;
          margin-bottom: 0.5rem;
      }
      .form-select, .form-control {
          border-radius: 10px;
          border: 1px solid #D1D5DB;
          padding: 0.75rem 1rem;
          font-size: 0.95rem;
          background-color: #ffffff;
          transition: border-color 0.15s ease-in-out, box-shadow 0.15s ease-in-out;
      }
      .form-select:focus, .form-control:focus {
          border-color: #2563EB;
          box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2);
          outline: none;
      }
      
      /* Drop Zone */
      .drop-zone {
          border: 2px dashed #D1D5DB;
          border-radius: 10px;
          padding: 1.5rem 1rem;
          text-align: center;
          background: #F9FAFB;
          cursor: pointer;
          transition: all 0.2s ease;
          position: relative;
          margin-bottom: 1rem;
      }
      .drop-zone:hover {
          border-color: #2563EB;
          background: #EFF6FF;
      }
      .drop-zone input[type="file"] {
          position: absolute;
          width: 100%;
          height: 100%;
          top: 0;
          left: 0;
          opacity: 0;
          cursor: pointer;
      }
      .drop-zone-icon {
          font-size: 2rem;
          color: #9CA3AF;
          margin-bottom: 0.5rem;
      }
      .drop-zone:hover .drop-zone-icon {
          color: #2563EB;
      }
      .drop-zone-text {
          font-size: 1rem;
          color: #111827;
          font-weight: 600;
          margin-bottom: 0.25rem;
      }
      .drop-zone-sub {
          font-size: 0.8rem;
          color: #6B7280;
      }

      /* Banner */
      .info-banner {
          background: #EFF6FF;
          border: 1px solid #BFDBFE;
          border-radius: 8px;
          padding: 0.75rem 1rem;
          display: flex;
          align-items: flex-start;
          gap: 10px;
          margin-bottom: 1rem;
      }
      .info-banner i {
          color: #2563EB;
          font-size: 1.1rem;
          margin-top: 2px;
      }
      .info-banner p {
          margin: 0;
          font-size: 0.85rem;
          color: #1E3A8A;
          line-height: 1.4;
      }

      /* Primary Button */
      .btn-primary {
          background-color: #2563EB;
          border-color: #2563EB;
          padding: 0.6rem 1.25rem;
          font-weight: 600;
          border-radius: 8px;
          width: 100%;
          font-size: 0.9rem;
          display: flex;
          align-items: center;
          justify-content: center;
          gap: 8px;
          transition: background-color 0.2s;
      }
      .btn-primary:hover {
          background-color: #1D4ED8;
          border-color: #1D4ED8;
      }

      /* Right Column Cards */
      .side-card-title {
          font-size: 0.95rem;
          font-weight: 700;
          color: #111827;
          margin-bottom: 0.75rem;
          display: flex;
          align-items: center;
          gap: 8px;
      }
      .rules-list {
          list-style: none;
          padding: 0;
          margin: 0 0 1rem 0;
      }
      .rules-list li {
          font-size: 0.85rem;
          color: #4B5563;
          margin-bottom: 0.5rem;
          display: flex;
          align-items: center;
          gap: 8px;
      }
      .rules-list li i {
          color: #10B981;
      }
      .btn-outline {
          background: transparent;
          border: 1px solid #D1D5DB;
          color: #374151;
          padding: 0.6rem 1rem;
          border-radius: 8px;
          font-weight: 600;
          font-size: 0.85rem;
          width: 100%;
          text-align: center;
          transition: all 0.2s;
      }
      .btn-outline:hover {
          background: #F3F4F6;
          border-color: #9CA3AF;
      }

      /* Recent Uploads */
      .upload-item {
          display: flex;
          align-items: center;
          justify-content: space-between;
          padding: 10px 0;
          border-bottom: 1px solid #F3F4F6;
      }
      .upload-item:last-child {
          border-bottom: none;
      }
      .file-info {
          display: flex;
          align-items: center;
          gap: 12px;
      }
      .file-icon {
          width: 36px;
          height: 36px;
          background: #ECFDF5;
          color: #10B981;
          border-radius: 8px;
          display: flex;
          align-items: center;
          justify-content: center;
      }
      .file-details h5 {
          font-size: 0.85rem;
          font-weight: 600;
          margin: 0 0 2px 0;
          color: #111827;
      }
      .file-details p {
          font-size: 0.75rem;
          color: #6B7280;
          margin: 0;
      }
      .status-success {
          color: #10B981;
          font-size: 1rem;
      }

      /* Process Overview */
      .process-section {
          margin-top: 1rem;
      }
      .process-grid {
          display: grid;
          grid-template-columns: repeat(4, 1fr);
          gap: 1rem;
      }
      .process-card {
          background: #ffffff;
          border: 1px solid #E5E7EB;
          border-radius: 10px;
          padding: 1rem;
          text-align: center;
          position: relative;
      }
      .process-card::after {
          content: "\f061";
          font-family: "Font Awesome 5 Free";
          font-weight: 900;
          position: absolute;
          right: -0.75rem;
          top: 50%;
          transform: translateY(-50%);
          color: #9CA3AF;
          font-size: 1rem;
          z-index: 10;
      }
      .process-card:last-child::after {
          display: none;
      }
      .process-icon {
          width: 36px;
          height: 36px;
          background: #EFF6FF;
          color: #2563EB;
          border-radius: 8px;
          display: flex;
          align-items: center;
          justify-content: center;
          font-size: 1.1rem;
          margin: 0 auto 0.75rem auto;
      }
      .process-card h4 {
          font-size: 0.85rem;
          font-weight: 600;
          color: #111827;
          margin-bottom: 0.25rem;
      }
      .process-card p {
          font-size: 0.75rem;
          color: #6B7280;
          margin: 0;
      }

      @media (max-width: 991px) {
          .process-grid {
              grid-template-columns: repeat(2, 1fr);
          }
          .process-card:nth-child(2)::after {
              display: none;
          }
      }
      @media (max-width: 768px) {
          .process-grid {
              grid-template-columns: 1fr;
          }
          .process-card::after {
              content: "\f063";
              right: 50%;
              top: auto;
              bottom: -0.85rem;
              transform: translateX(50%);
          }
          .process-card:last-child::after {
              display: none;
          }
          .page-wrapper {
              padding: 0.75rem 0.5rem;
          }
          .enterprise-card {
              padding: 1rem;
          }
          .step-label {
              display: none; /* Hide labels to prevent overlap */
          }
          .page-title {
              font-size: 1.15rem;
          }
      }
      @media (max-width: 576px) {
          .stepper::before {
              top: 13px;
              left: 15%;
              right: 15%;
          }
          .drop-zone {
              padding: 1rem;
          }
          .info-banner {
              flex-direction: column;
              align-items: center;
              text-align: center;
          }
      }
  </style>
</head>
<body>
<div class="container-fluid p-0">
<div class="row g-0">
<!-- SIDEBAR MUST BE FIRST -->
<?php include 'sidebar.php'; ?>
<!-- MAIN CONTENT MUST BE SECOND -->
<div class="col-md-9 col-lg-10 p-0 d-flex flex-column" style="height: 100vh;">

  <div class="page-wrapper flex-grow-1 overflow-auto">
      
      <div class="row">
          <!-- LEFT COLUMN: Main Upload Workflow -->
          <div class="col-lg-8">
              <div class="enterprise-card">
                  <h2 class="page-title">Upload Excel Data</h2>
                  <p class="page-subtitle">Import Excel files into the inventory database.</p>

                  <?php if (isset($_SESSION['message'])): ?>
                      <div class="alert alert-<?= $_SESSION['alert_type'] ?> mb-4" style="border-radius: 10px; font-weight: 500;">
                          <?= $_SESSION['message'] ?>
                      </div>
                      <?php unset($_SESSION['message']); unset($_SESSION['alert_type']); ?>
                  <?php endif; ?>

                  <!-- Progress Stepper -->
                  <div class="stepper">
                      <div class="step active">
                          <div class="step-circle">1</div>
                          <div class="step-label">Choose Category</div>
                      </div>
                      <div class="step">
                          <div class="step-circle">2</div>
                          <div class="step-label">Select Excel File</div>
                      </div>
                      <div class="step">
                          <div class="step-circle">3</div>
                          <div class="step-label">Validate Data</div>
                      </div>
                      <div class="step">
                          <div class="step-circle">4</div>
                          <div class="step-label">Upload Complete</div>
                      </div>
                  </div>

                  <form action="process_upload.php" method="POST" enctype="multipart/form-data">
                      <!-- Dropdown -->
                      <div class="mb-4">
                          <label for="itemSelect" class="form-label">Asset Category</label>
                          <select name="item" id="itemSelect" class="form-select" required>
                              <option value="" disabled selected>Select the asset category to populate...</option>
                              <?php foreach ($items as $item) : ?>
                                  <option value="<?= strtolower($item) ?>"><?= str_replace('_', ' ', $item) ?></option>
                              <?php endforeach; ?>
                          </select>
                      </div>

                      <!-- Upload Zone -->
                      <div class="mb-4">
                          <label class="form-label">Excel Upload Area</label>
                          <div class="drop-zone" id="dropZone">
                              <input type="file" name="excelFile" id="excelFile" accept=".xls,.xlsx" required>
                              <i class="fas fa-cloud-upload-alt drop-zone-icon"></i>
                              <div class="drop-zone-text" id="fileNameText">Drag & Drop Excel File Here</div>
                              <div class="drop-zone-sub">or <span class="text-primary fw-semibold">Browse File</span></div>
                              <div class="mt-3">
                                  <span class="badge bg-light text-secondary border">Supported formats: .xls, .xlsx</span>
                                  <span class="badge bg-light text-secondary border ms-1">Maximum file size: 20 MB</span>
                              </div>
                          </div>
                      </div>

                      <!-- Info Banner -->
                      <div class="info-banner">
                          <i class="fas fa-info-circle"></i>
                          <p>Please ensure your Excel file follows the required template before uploading.</p>
                      </div>

                      <!-- Submit Button -->
                      <button type="submit" class="btn btn-primary mt-2">
                          Initialize Upload Sequence
                      </button>
                  </form>
              </div>
          </div>

          <!-- RIGHT COLUMN: Info Cards -->
          <div class="col-lg-4">
              <!-- Card 1: Rules -->
              <div class="enterprise-card">
                  <div class="side-card-title"><i class="fas fa-clipboard-check text-primary"></i> Upload Rules</div>
                  <ul class="rules-list">
                      <li><i class="fas fa-check-circle"></i> <span><strong>Allowed formats:</strong> .xls, .xlsx</span></li>
                      <li><i class="fas fa-check-circle"></i> <span><strong>Maximum file size:</strong> 20 MB</span></li>
                      <li><i class="fas fa-check-circle"></i> <span><strong>Duplicate checking:</strong> Automatic</span></li>
                      <li><i class="fas fa-check-circle"></i> <span><strong>Required columns:</strong> Enforced</span></li>
                  </ul>
                  <button type="button" class="btn-outline" data-bs-toggle="modal" data-bs-target="#columnsModal">View Required Columns</button>
              </div>

              <!-- Card 2: Template -->
              <div class="enterprise-card">
                  <div class="side-card-title">Download Template</div>
                  <p class="text-muted" style="font-size: 0.85rem; margin-bottom: 1rem;">Users should use the official Excel template.</p>
                  <a href="Inventory_Template.csv" download class="btn btn-primary" style="padding: 0.6rem 1rem; font-size: 0.9rem; text-decoration: none; display: block; text-align: center;">
                      Download Excel Template
                  </a>
              </div>

              <!-- Card 3: Recent -->
              <div class="enterprise-card">
                  <div class="side-card-title">Recent Uploads</div>
                  <div class="text-center py-4 text-muted">
                      <i class="fas fa-folder-open mb-2" style="font-size: 2rem; color: #D1D5DB;"></i>
                      <p style="font-size: 0.85rem; margin: 0;">No recent uploads found.</p>
                  </div>
                  <button type="button" class="btn-outline mt-2" onclick="alert('Upload history is currently empty.');">View All Upload History</button>
              </div>
          </div>
      </div>

      <!-- BOTTOM SECTION: Process Overview -->
      <div class="process-section">
          <h3 class="page-title mb-4" style="font-size: 1.25rem;">Import Process Overview</h3>
          <div class="process-grid">
              <div class="process-card">
                  <div class="process-icon"><i class="fas fa-folder-open"></i></div>
                  <h4>Choose Category</h4>
                  <p>Select the correct asset type from the dropdown.</p>
              </div>
              <div class="process-card">
                  <div class="process-icon"><i class="fas fa-file-upload"></i></div>
                  <h4>Select Excel File</h4>
                  <p>Drag and drop your prepared Excel template.</p>
              </div>
              <div class="process-card">
                  <div class="process-icon"><i class="fas fa-tasks"></i></div>
                  <h4>Validate Data</h4>
                  <p>The system will parse and check for errors.</p>
              </div>
              <div class="process-card">
                  <div class="process-icon"><i class="fas fa-database"></i></div>
                  <h4>Upload & Import</h4>
                  <p>Valid records are saved to the database.</p>
              </div>
          </div>
      </div>

  </div> <!-- End page-wrapper -->

</div> <!-- End col-md-9 -->
</div> <!-- End row -->
</div> <!-- End container-fluid -->

<!-- Required Columns Modal -->
<div class="modal fade" id="columnsModal" tabindex="-1" aria-labelledby="columnsModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.1);">
      <div class="modal-header" style="border-bottom: 1px solid #E5E7EB; padding: 1.5rem;">
        <h5 class="modal-title" id="columnsModalLabel" style="font-weight: 700; color: #111827;">Required Excel Columns</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" style="padding: 1.5rem;">
        <p class="text-muted mb-4">Please ensure your Excel file contains the following columns. The header row is strictly required.</p>
        <div class="table-responsive">
            <table class="table table-bordered" style="font-size: 0.9rem;">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Column Name</th>
                        <th>Data Type</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td>1</td><td>Asset Tag / ID</td><td>Text</td></tr>
                    <tr><td>2</td><td>Serial Number</td><td>Text</td></tr>
                    <tr><td>3</td><td>Brand / Model</td><td>Text</td></tr>
                    <tr><td>4</td><td>Status</td><td>Text (Active/Maintenance)</td></tr>
                    <tr><td>5</td><td>Purchase Date</td><td>Date (YYYY-MM-DD)</td></tr>
                </tbody>
            </table>
        </div>
      </div>
      <div class="modal-footer" style="border-top: 1px solid #E5E7EB; padding: 1rem 1.5rem;">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" style="border-radius: 8px;">Understood</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
    // Simple script to show selected file name in drag and drop zone
    document.getElementById('excelFile').addEventListener('change', function(e) {
        const fileNameText = document.getElementById('fileNameText');
        const step2 = document.querySelectorAll('.step')[1];
        if (this.files && this.files.length > 0) {
            fileNameText.textContent = this.files[0].name;
            fileNameText.style.color = '#2563EB';
            // Visually activate Step 2
            if (step2) step2.classList.add('active');
        } else {
            fileNameText.textContent = 'Drag & Drop Excel File Here';
            fileNameText.style.color = '#111827';
            if (step2) step2.classList.remove('active');
        }
    });
</script>
<script src="js/employee_autofill.js"></script>
</body>
</html>
