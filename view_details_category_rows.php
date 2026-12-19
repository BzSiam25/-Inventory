                <?php 
                $row_idx = 1;
                foreach ($stats as $label => $s):
                  $hex      = $s['color'];
                  $count    = $s['count'];
                  $in_stock = $s['in_stock'] ?? 0;
                  $icon     = $s['icon'];
                  $table    = $s['table'];
                  $last_upd = $s['last_updated'] ?? null;
                  $pct      = $max_count > 0 ? round($count / $max_count * 100) : 0;
                ?>
                <tr>
                  <td class="ps-3 text-muted fw-semibold" style="font-size: 0.78rem;"><?= $row_idx++ ?></td>
                  <td>
                    <div class="d-flex align-items-center cat-cell-wrapper" style="gap: 12px;">
                      <div class="cat-icon-box" style="background: <?= $hex ?>15; color: <?= $hex ?>; border: 1px solid <?= $hex ?>30;">
                        <?php if(!empty($s['icon_class'])||category_icon_path($s['icon_path']??'')):?><?=category_icon_html($s,24)?><?php else:?><i data-lucide="<?= $icon ?>" class="lucide-icon"></i><?php endif;?>
                      </div>
                      <div>
                        <a href="item.php?company=<?= urlencode($short_code) ?>&action=view&category=<?= urlencode($table) ?>" class="fw-bold text-dark text-decoration-none cat-title-link">
                          <?= htmlspecialchars($label) ?>
                        </a>
                      </div>
                    </div>
                  </td>
                  <td class="text-center" data-order="<?= (int)$count ?>">
                    <div class="d-inline-flex flex-column align-items-center">
                      <span class="badge <?= $count > 0 ? 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25' : 'bg-light text-muted border' ?> px-2 py-1 fw-bold" style="font-size: 0.82rem; min-width: 48px;" title="Assigned to users">
                        <i class="fas fa-user-check me-1" style="font-size: 0.68rem;"></i><?= number_format($count) ?> Assigned
                      </span>
                      <?php if ($count > 0 && $max_count > 0): ?>
                      <div class="progress mt-1" style="height: 3px; width: 60px; background-color: #e2e8f0;" title="<?= $pct ?>% of highest category">
                        <div class="progress-bar" role="progressbar" style="width: <?= $pct ?>%; background-color: <?= $hex ?>;"></div>
                      </div>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td class="text-center" data-order="<?= (int)$in_stock ?>">
                    <?php if ($in_stock > 0): ?>
                      <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1 fw-bold" style="font-size: 0.80rem;">
                        <i class="fas fa-check-circle me-1" style="font-size: 0.68rem;"></i><?= number_format($in_stock) ?> In Stock
                      </span>
                    <?php elseif ($count > 0): ?>
                      <span class="badge bg-secondary bg-opacity-10 text-secondary border px-2 py-1 fw-normal" style="font-size: 0.76rem;">
                        0 Available
                      </span>
                    <?php else: ?>
                      <span class="text-muted small" style="font-size: 0.78rem;">—</span>
                    <?php endif; ?>
                  </td>
                  <?php $act_info = format_realtime_activity($last_upd); ?>
                  <td data-order="<?= $act_info['timestamp'] ?>"
                      data-activity-label="<?= $act_info['timestamp'] > 0 ? htmlspecialchars(date('d M Y · h:i A', $act_info['timestamp'])) : '' ?>"
                      data-activity-iso="<?= $act_info['timestamp'] > 0 ? htmlspecialchars(date('c', $act_info['timestamp'])) : '' ?>">
                    <?php if ($act_info['timestamp'] > 0): ?>
                      <time class="directory-activity" datetime="<?= htmlspecialchars(date('c', $act_info['timestamp'])) ?>">
                        <span><?= htmlspecialchars(date('d M Y', $act_info['timestamp'])) ?></span>
                        <span><?= htmlspecialchars(date('h:i A', $act_info['timestamp'])) ?></span>
                      </time>
                    <?php else: ?>
                      <span class="text-muted small">No activity yet</span>
                    <?php endif; ?>
                  </td>
                  <td class="pe-3 text-end">
                    <div class="d-inline-flex align-items-center gap-1">
                      <a href="item.php?company=<?= urlencode($short_code) ?>&action=view&category=<?= urlencode($table) ?>" class="btn btn-sm btn-outline-primary py-1 px-2" style="font-size: 0.76rem; font-weight: 500;" title="View records">
                        <i class="fas fa-eye me-1"></i> View
                      </a>
                      <a href="item.php?company=<?= urlencode($short_code) ?>&action=entry&category=<?= urlencode($table) ?>" class="btn btn-sm btn-outline-success py-1 px-2" style="font-size: 0.76rem; font-weight: 500;" title="Add new asset">
                        <i class="fas fa-plus me-1"></i> Add
                      </a>
                      <div class="dropdown d-inline-block">
                        <button class="btn btn-sm btn-light border py-1 px-2 text-secondary" type="button" data-bs-toggle="dropdown" aria-label="Actions for <?= htmlspecialchars($label) ?>" aria-expanded="false" style="font-size: 0.76rem;">
                          <i class="fas fa-ellipsis-v"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end directory-action-menu shadow-sm border py-1" style="font-size: 0.8rem; border-radius: 8px;">
                          <li>
                            <a class="dropdown-item py-1.5" href="item.php?company=<?= urlencode($short_code) ?>&action=edit&category=<?= urlencode($table) ?>">
                              <i class="fas fa-pencil-alt text-muted me-2" style="width: 14px;"></i> Edit Table
                            </a>
                          </li>
                          <li>
                            <a class="dropdown-item py-1.5" href="transfer_center.php?company=<?= urlencode($short_code) ?>&category=<?= urlencode($table) ?>">
                              <i class="fas fa-exchange-alt text-muted me-2" style="width: 14px;"></i> Transfer Center
                            </a>
                          </li>
                          <li>
                            <a class="dropdown-item py-1.5" href="transfer_history.php?company=<?= urlencode($short_code) ?>">
                              <i class="fas fa-history text-muted me-2" style="width: 14px;"></i> Transfer History
                            </a>
                          </li>
                          <li><hr class="dropdown-divider my-1"></li>
                          <li>
                            <button type="button" class="dropdown-item py-1.5 text-danger btn-delete-cat-trigger" 
                                    data-cat-id="<?= $s['id'] ?>" 
                                    data-cat-name="<?= htmlspecialchars($label) ?>" 
                                    data-cat-count="<?= (int)$s['registered'] ?>"
                                    data-cat-total-count="<?= (int)$s['total_count'] ?>"
                                    data-bs-toggle="modal" 
                                    data-bs-target="#deleteCategoryModal">
                              <i class="fas fa-trash-alt me-2" style="width: 14px;"></i> Delete Category
                            </button>
                          </li>
                        </ul>
                      </div>
                    </div>
                  </td>
                </tr>
                <?php endforeach; ?>
