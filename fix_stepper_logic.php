<?php
$file_path = "C:/Users/User/asset/inventory/resign.php";
$content = file_get_contents($file_path);

$search_stepper_placeholder = "<!-- SEARCH SECTION -->";
$replace_stepper = <<<HTML
        <?php if (!empty(\$searched_emp_id)): ?>
        <!-- STEPPER -->
        <div class="base-card">
            <h6 class="mb-3 fw-bold" style="color: #0f172a;">Clearance Progress</h6>
            <div class="stepper-wrapper">
                <div class="step-item <?= \$current_step >= 1 ? 'completed' : '' ?>">
                    <div class="step-circle"><i class="fa-solid fa-user"></i></div>
                    <div class="step-label">Employee Found</div>
                </div>
                <div class="step-item <?= \$current_step >= 2 ? (\$current_step > 2 ? 'completed' : 'active') : '' ?>">
                    <div class="step-circle"><i class="fa-solid fa-box-open"></i></div>
                    <div class="step-label">Asset Verification</div>
                </div>
                <div class="step-item <?= \$current_step >= 3 ? (\$current_step > 3 ? 'completed' : 'active') : '' ?>">
                    <div class="step-circle"><i class="fa-solid fa-user-tie"></i></div>
                    <div class="step-label">Manager Approval</div>
                </div>
                <div class="step-item <?= \$current_step >= 4 ? (\$current_step > 4 ? 'completed' : 'active') : '' ?>">
                    <div class="step-circle"><i class="fa-solid fa-building-user"></i></div>
                    <div class="step-label">HR Approval</div>
                </div>
                <div class="step-item <?= \$current_step == 5 ? 'completed' : '' ?>">
                    <div class="step-circle"><i class="fa-solid fa-flag-checkered"></i></div>
                    <div class="step-label">Completed</div>
                </div>
            </div>
            
            <?php if (\$current_step == 3): ?>
                <div class="text-center mt-4 border-top pt-3">
                    <form action="resign.php" method="POST">
                        <input type="hidden" name="action" value="approve_manager">
                        <input type="hidden" name="emp_id" value="<?= htmlspecialchars(\$searched_emp_id) ?>">
                        <button type="submit" class="btn btn-primary px-4 py-2" style="border-radius: 8px; font-weight: 600;"><i class="fa-solid fa-check me-2"></i> Approve as Manager</button>
                    </form>
                </div>
            <?php elseif (\$current_step == 4): ?>
                <div class="text-center mt-4 border-top pt-3">
                    <form action="resign.php" method="POST">
                        <input type="hidden" name="action" value="approve_hr">
                        <input type="hidden" name="emp_id" value="<?= htmlspecialchars(\$searched_emp_id) ?>">
                        <button type="submit" class="btn btn-success px-4 py-2" style="border-radius: 8px; font-weight: 600;"><i class="fa-solid fa-check me-2"></i> Approve as HR</button>
                    </form>
                </div>
            <?php elseif (\$current_step == 5): ?>
                <div class="text-center mt-4 border-top pt-3">
                    <span class="badge bg-success px-4 py-2" style="font-size: 14px;"><i class="fa-solid fa-check-circle me-2"></i> Clearance Fully Completed</span>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- SEARCH SECTION -->
HTML;

$content = str_replace($search_stepper_placeholder, $replace_stepper, $content);
file_put_contents($file_path, $content);
echo "Done";
?>
