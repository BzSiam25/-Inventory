<?php
// toast.php - Centralized Modern Bootstrap 5 Toast Notification System
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$toast_notifications = [];

// 1. Collect Session Messages
if (isset($_SESSION['message']) && !empty($_SESSION['message'])) {
    $type = isset($_SESSION['alert_type']) ? $_SESSION['alert_type'] : 'info';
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

// 2. Collect local $message variable if defined in template
if (isset($message) && !empty($message) && is_string($message)) {
    $type = 'info';
    $low_msg = strtolower($message);
    if (strpos($low_msg, 'alert-success') !== false || strpos($low_msg, 'success') !== false || strpos($low_msg, 'saved') !== false || strpos($low_msg, 'updated') !== false || strpos($low_msg, 'created') !== false || strpos($low_msg, 'added') !== false || strpos($low_msg, 'recorded') !== false || strpos($low_msg, 'issued') !== false) {
        $type = 'success';
    } elseif (strpos($low_msg, 'alert-danger') !== false || strpos($low_msg, 'error') !== false || strpos($low_msg, 'failed') !== false || strpos($low_msg, 'denied') !== false || strpos($low_msg, 'must match') !== false || strpos($low_msg, 'invalid') !== false) {
        $type = 'danger';
    } elseif (strpos($low_msg, 'alert-warning') !== false || strpos($low_msg, 'warning') !== false || strpos($low_msg, 'insufficient') !== false) {
        $type = 'warning';
    }
    
    $clean_msg = strip_tags($message, '<b><strong><i><span>');
    if (!empty(trim($clean_msg))) {
        $toast_notifications[] = ['type' => $type, 'message' => trim($clean_msg)];
    }
    $message = ''; // Clear inline variable to disable legacy inline alert
}
?>

<?php if (!empty($toast_notifications)): ?>
<!-- Bootstrap Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<!-- REAL BOOTSTRAP 5 TOAST CONTAINER (TOP-RIGHT FIXED, NO OVERLAY) -->
<style>
  .toast.toast-success-green {
      background: linear-gradient(135deg, #059669, #10b981) !important;
      background-color: #10b981 !important;
      color: #ffffff !important;
      border: none !important;
      box-shadow: 0 10px 25px rgba(16, 185, 129, 0.35) !important;
  }
  .toast.toast-danger-red {
      background: linear-gradient(135deg, #dc2626, #ef4444) !important;
      background-color: #ef4444 !important;
      color: #ffffff !important;
      border: none !important;
      box-shadow: 0 10px 25px rgba(239, 68, 68, 0.35) !important;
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
          $icon_html = '<i class="bi bi-check-circle-fill me-2 fs-5"></i>'; // ✓ success
          $delay_ms = 3500;
      } elseif ($raw_type === 'danger' || $raw_type === 'error') {
          $bg_class = 'toast-danger-red text-white';
          $icon_html = '<i class="bi bi-x-circle-fill me-2 fs-5"></i>'; // ✖ error
          $delay_ms = 5000;
      } elseif ($raw_type === 'warning') {
          $bg_class = 'bg-warning text-dark';
          $icon_html = '<i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>'; // ⚠ warning
          $delay_ms = 4000;
      } else {
          $bg_class = 'bg-info text-white';
          $icon_html = '<i class="bi bi-info-circle-fill me-2 fs-5"></i>';
          $delay_ms = 4000;
      }
  ?>
    <div class="toast align-items-center <?= $bg_class ?> border-0 shadow-lg fade show" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="<?= $delay_ms ?>" style="pointer-events: auto; min-width: 300px; max-width: 420px; border-radius: 8px; margin-bottom: 0.5rem;">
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