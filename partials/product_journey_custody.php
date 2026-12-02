<?php if (!isset($custody)) return; ?>
<div class="card-custom-header">
  <span><i class="fas fa-user-shield text-primary me-2"></i>Current custody</span>
  <span class="badge bg-light text-muted border"><?= htmlspecialchars($custody['type'] === 'assigned' ? 'Assigned' : 'In Stock') ?></span>
</div>
<div class="card-custom-body">
  <?php if ($custody['type'] === 'assigned'): ?>
    <div class="employee-badge-box mb-3">
      <div class="emp-avatar">
        <?= htmlspecialchars(mb_strtoupper(mb_substr($custody['emp_name'] ?: 'Employee', 0, 1))) ?>
      </div>
      <div class="overflow-hidden">
        <div class="fw-bold text-dark text-truncate"><?= htmlspecialchars($custody['emp_name'] ?: 'Employee') ?></div>
        <div class="text-muted small text-truncate"><?= htmlspecialchars($custody['emp_designation'] ?: 'Employee') ?></div>
        <div class="text-primary fw-semibold" style="font-size: 0.76rem;">ID: <?= htmlspecialchars($custody['emp_id'] ?: 'N/A') ?></div>
      </div>
    </div>
    <table class="table spec-table table-sm mb-0">
      <tbody>
        <tr>
          <th scope="row">Received On</th>
          <td id="journeyCustodyReceivedOn">
            <?php if ($custody['received_on']): ?>
              <time datetime="<?= htmlspecialchars($custody['received_on']) ?>"><?= date('d M Y', strtotime($custody['received_on'])) ?></time>
            <?php else: ?>
              Not recorded
            <?php endif; ?>
          </td>
        </tr>
        <tr>
          <th>Department</th>
          <td><?= htmlspecialchars($custody['emp_dept'] ?: 'N/A') ?></td>
        </tr>
        <?php if (!empty($custody['emp_section'])): ?>
          <tr>
            <th>Section</th>
            <td><?= htmlspecialchars($custody['emp_section']) ?></td>
          </tr>
        <?php endif; ?>
        <tr>
          <th>Company</th>
          <td><?= htmlspecialchars($custody['emp_company'] ?: $custody['company_code']) ?></td>
        </tr>
        <?php if (!empty($custody['emp_email'])): ?>
          <tr>
            <th>Email</th>
            <td class="journey-email"><?= htmlspecialchars($custody['emp_email']) ?></td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
  <?php else: ?>
    <div class="p-3 text-center bg-light rounded-3 border">
      <i class="fas fa-boxes-stacked text-success fs-2 mb-2"></i>
      <h6 class="fw-bold text-dark mb-1">In Stock (Warehouse)</h6>
      <p class="text-muted small mb-0">This device is currently unassigned and ready in inventory storage at <strong><?= htmlspecialchars($custody['company_code']) ?></strong>.</p>
    </div>
  <?php endif; ?>
</div>
