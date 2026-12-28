<?php
// toast.php - Centralized Modern Bootstrap 5 Toast Notification System
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$toast_notifications = [];

// Helper to reliably classify notification type
$detect_toast_type = function($msg, $explicit = null) {
    if (!empty($explicit) && strtolower($explicit) !== 'info') {
        return strtolower($explicit);
    }
    $low = strtolower(strip_tags((string)$msg));
    if (strpos($low, 'alert-danger') !== false || strpos($low, 'error') !== false || strpos($low, 'failed') !== false || strpos($low, 'denied') !== false || strpos($low, 'must match') !== false || strpos($low, 'invalid') !== false || strpos($low, 'cannot') !== false || strpos($low, 'database error') !== false) {
        return 'danger';
    }
    if (strpos($low, 'alert-success') !== false || strpos($low, 'success') !== false || strpos($low, 'saved') !== false || strpos($low, 'updated') !== false || strpos($low, 'created') !== false || strpos($low, 'added') !== false || strpos($low, 'recorded') !== false || strpos($low, 'issued') !== false || strpos($low, 'restored') !== false || strpos($low, 'deleted') !== false || strpos($low, 'moved to recycle') !== false || strpos($low, 'completed') !== false || strpos($low, 'done') !== false) {
        return 'success';
    }
    if (strpos($low, 'alert-warning') !== false || strpos($low, 'warning') !== false || strpos($low, 'insufficient') !== false || strpos($low, 'not found') !== false || strpos($low, 'required') !== false) {
        return 'warning';
    }
    return !empty($explicit) ? strtolower($explicit) : 'info';
};

// 1. Collect Session Messages
if (isset($_SESSION['message']) && !empty($_SESSION['message'])) {
    $explicit = $_SESSION['alert_type'] ?? null;
    $type = $detect_toast_type($_SESSION['message'], $explicit);
    $toast_notifications[] = ['type' => $type, 'message' => $_SESSION['message']];
    unset($_SESSION['message']);
    unset($_SESSION['alert_type']);
}
if (isset($_SESSION['success']) && !empty($_SESSION['success'])) {
    $toast_notifications[] = ['type' => 'success', 'message' => $_SESSION['success']];
    unset($_SESSION['success']);
}
if (isset($_SESSION['error']) && !empty($_SESSION['error'])) {
    $toast_notifications[] = ['type' => 'danger', 'message' => $_SESSION['error']];
    unset($_SESSION['error']);
}
if (isset($_SESSION['warning']) && !empty($_SESSION['warning'])) {
    $toast_notifications[] = ['type' => 'warning', 'message' => $_SESSION['warning']];
    unset($_SESSION['warning']);
}

// 2. Collect local $message variable if defined in template
if (isset($message) && !empty($message) && is_string($message)) {
    $type = $detect_toast_type($message, $toast_type ?? null);
    $clean_msg = strip_tags($message, '<b><strong><i><span>');
    if (!empty(trim($clean_msg))) {
        $toast_notifications[] = ['type' => $type, 'message' => trim($clean_msg)];
    }
    $message = ''; // Clear inline variable to disable legacy inline alert
}
unset($toast_type);
?>

<?php if (!empty($toast_notifications)): ?>
<!-- Bootstrap Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<!-- REAL BOOTSTRAP 5 TOAST CONTAINER (TOP-RIGHT FIXED, NO OVERLAY) -->
<style>
  .toast.toast-success-green,
  .toast.bg-success {
      background: linear-gradient(135deg, #059669 0%, #10b981 100%) !important;
      background-color: #10b981 !important;
      color: #ffffff !important;
      border: 1px solid rgba(255, 255, 255, 0.25) !important;
      box-shadow: 0 10px 25px rgba(16, 185, 129, 0.4) !important;
  }
  .toast.toast-danger-red,
  .toast.bg-danger {
      background: linear-gradient(135deg, #dc2626 0%, #ef4444 100%) !important;
      background-color: #ef4444 !important;
      color: #ffffff !important;
      border: 1px solid rgba(255, 255, 255, 0.25) !important;
      box-shadow: 0 10px 25px rgba(239, 68, 68, 0.4) !important;
  }
  .toast.bg-warning {
      background: linear-gradient(135deg, #d97706 0%, #f59e0b 100%) !important;
      background-color: #f59e0b !important;
      color: #1f2937 !important;
      border: 1px solid rgba(0, 0, 0, 0.1) !important;
      box-shadow: 0 10px 25px rgba(245, 158, 11, 0.35) !important;
  }
  .toast.bg-info {
      background: linear-gradient(135deg, #0284c7 0%, #0ea5e9 100%) !important;
      background-color: #0ea5e9 !important;
      color: #ffffff !important;
      border: 1px solid rgba(255, 255, 255, 0.2) !important;
      box-shadow: 0 10px 25px rgba(14, 165, 233, 0.35) !important;
  }
  .toast.toast-clearance-warning {
      background: linear-gradient(135deg, #193454 0%, #2459ba 100%) !important;
      background-color: #2459ba !important;
      color: #ffffff !important;
      border: 1px solid rgba(255, 255, 255, 0.25) !important;
      box-shadow: 0 10px 25px rgba(36, 89, 186, 0.35) !important;
  }
</style>
<div class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090; margin-top: 20px; margin-right: 20px; pointer-events: none;">
  <?php foreach ($toast_notifications as $idx => $t): 
      $raw_type = strtolower($t['type']);
      $bg_class = 'bg-primary text-white';
      $icon_html = '<i class="bi bi-info-circle-fill me-2 fs-5"></i>';
      $delay_ms = 4000;

      if ($raw_type === 'success') {
          $bg_class = 'toast-success-green text-white';
          $icon_html = '<i class="bi bi-check-circle-fill me-2 fs-5 text-white"></i>'; // ✓ success
          $delay_ms = 3500;
      } elseif ($raw_type === 'danger' || $raw_type === 'error') {
          $bg_class = 'toast-danger-red text-white';
          $icon_html = '<i class="bi bi-x-circle-fill me-2 fs-5 text-white"></i>'; // ✖ error
          $delay_ms = 5000;
      } elseif ($raw_type === 'warning') {
          $bg_class = 'bg-warning text-dark';
          $icon_html = '<i class="bi bi-exclamation-triangle-fill me-2 fs-5 text-dark"></i>'; // ⚠ warning
          $delay_ms = 4000;
      } elseif ($raw_type === 'clearance_warning') {
          $bg_class = 'toast-clearance-warning text-white';
          $icon_html = '<i class="bi bi-info-circle-fill me-2 fs-5 text-white"></i>';
          $delay_ms = 4000;
      } else {
          $bg_class = 'bg-info text-white';
          $icon_html = '<i class="bi bi-info-circle-fill me-2 fs-5 text-white"></i>';
          $delay_ms = 4000;
      }
  ?>
    <div class="toast align-items-center <?= $bg_class ?> border-0 shadow-lg fade show" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="<?= $delay_ms ?>" style="pointer-events: auto; min-width: 300px; max-width: 440px; border-radius: 8px; margin-bottom: 0.5rem;">
      <div class="d-flex align-items-center py-2 px-3">
        <?= $icon_html ?>
        <div class="flex-grow-1" style="font-size: 0.85rem; font-weight: 500; line-height: 1.4;">
          <?= $t['message'] ?>
        </div>
        <button type="button" class="btn-close <?= ($raw_type === 'warning') ? '' : 'btn-close-white' ?> ms-2" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Global Overlay & Backdrop Suppressor CSS -->
<style>
.modal-backdrop,
.modal-backdrop.show,
.modal-backdrop.fade,
.edit-modal-overlay,
.overlay,
.backdrop,
.loading-overlay {
    display: none !important;
    opacity: 0 !important;
    visibility: hidden !important;
    pointer-events: none !important;
    width: 0px !important;
    height: 0px !important;
}
body.modal-open,
html.modal-open {
    overflow: auto !important;
    padding-right: 0px !important;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    function removeBackdrops() {
        document.querySelectorAll('.modal-backdrop, .edit-modal-overlay, .overlay, .backdrop').forEach(function(el) {
            el.remove();
        });
        if (document.body) {
            document.body.classList.remove('modal-open');
            document.body.style.overflow = 'auto';
            document.body.style.paddingRight = '0px';
        }
    }
    removeBackdrops();

    var observer = new MutationObserver(function(mutations) {
        mutations.forEach(function(mutation) {
            mutation.addedNodes.forEach(function(node) {
                if (node.nodeType === 1 && (
                    node.classList.contains('modal-backdrop') || 
                    node.classList.contains('edit-modal-overlay') || 
                    node.classList.contains('overlay') || 
                    node.classList.contains('backdrop')
                )) {
                    node.remove();
                }
            });
        });
        if (document.body && document.body.classList.contains('modal-open')) {
            document.body.classList.remove('modal-open');
            document.body.style.overflow = 'auto';
            document.body.style.paddingRight = '0px';
        }
    });
    if (document.body) {
        observer.observe(document.body, { childList: true, subtree: true });
    }

    var toastElements = document.querySelectorAll('.toast-container .toast');
    toastElements.forEach(function(toastEl) {
        var delay = parseInt(toastEl.getAttribute('data-bs-delay')) || 4000;
        if (typeof bootstrap !== 'undefined' && bootstrap.Toast) {
            var toast = new bootstrap.Toast(toastEl, { delay: delay, autohide: true });
            toast.show();
        }
    });
});
</script>
<?php endif; ?>
