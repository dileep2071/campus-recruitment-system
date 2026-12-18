<?php if (!$applications): ?>
    <div class="empty-state"><?= icon('file', 34) ?><h3>No applications found</h3><p>Try a different filter or explore an open placement drive.</p><?php if ($user['role'] === 'student'): ?><a class="button button-primary button-small" href="<?= e(url('jobs')) ?>">Explore jobs</a><?php endif; ?></div>
<?php else: ?>
<div class="table-responsive"><table class="data-table"><caption class="sr-only">Recruitment applications</caption><thead><tr><th>Reference</th><?php if ($user['role'] !== 'student'): ?><th>Candidate</th><?php endif; ?><th>Opportunity</th><th>Academic fit</th><th>Updated</th><th>Status</th><th><span class="sr-only">Action</span></th></tr></thead><tbody>
<?php foreach ($applications as $application): ?><tr>
    <td><a class="reference-link" href="<?= e(url('application', ['id' => $application['id']])) ?>"><?= e($application['reference']) ?></a></td>
    <?php if ($user['role'] !== 'student'): ?><td><div class="customer-cell"><span class="avatar avatar-small"><?= e(initials($application['student_name'])) ?></span><span><strong><?= e($application['student_name']) ?></strong><small><?= e($application['roll_number'] ?? '') ?></small></span></div></td><?php endif; ?>
    <td><strong class="table-primary"><?= e($application['title'] ?? 'View application') ?></strong><small><?= e($application['company'] ?? '') ?> · <?= e($application['location'] ?? '') ?></small></td>
    <td><?php if (isset($application['cgpa'])): ?><strong><?= e($application['cgpa']) ?> CGPA</strong><small><?= e($application['branch'] ?? '') ?><?= isset($application['graduation_year']) ? ' · ' . e($application['graduation_year']) : '' ?></small><?php else: ?><span class="muted">View profile</span><?php endif; ?></td>
    <td><?= e(formatDate($application['updated_at'] ?? $application['created_at'])) ?><small><?= e(formatDate($application['updated_at'] ?? $application['created_at'], 'h:i A')) ?></small></td>
    <td><?= badge($application['status']) ?></td>
    <td><a class="row-action" href="<?= e(url('application', ['id' => $application['id']])) ?>" aria-label="Open <?= e($application['reference']) ?>"><?= icon('arrow', 16) ?></a></td>
</tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
