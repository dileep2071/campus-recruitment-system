<?php
$detailRoute = !empty($user) ? 'job' : 'public-job';
?>
<article class="service-card job-card">
    <div class="job-company"><span class="company-mark"><?= e(initials($job['company'])) ?></span><div><strong><?= e($job['company']) ?></strong><small><?= e($job['drive_title']) ?></small></div></div>
    <div style="display:flex;align-items:start;justify-content:space-between;gap:8px;margin-top:20px"><h3 class="job-card-title" style="margin:0"><?= e($job['title']) ?></h3><?php if (!empty($user) && $user['role'] !== 'student'): ?><?= badge($job['status']) ?><?php elseif (!empty($applied[$job['id']])): ?><span class="badge badge-info"><span></span>Applied</span><?php endif; ?></div>
    <div class="job-meta"><span><?= icon('map', 15) ?><?= e($job['location']) ?></span><span><?= icon('briefcase', 15) ?><?= e(jobTypeLabel($job['job_type'])) ?></span><span><?= icon('building', 15) ?><?= e(workModeLabel($job['work_mode'])) ?></span></div>
    <div class="job-card-facts"><div><span>Minimum CGPA</span><strong><?= e($job['min_cgpa']) ?></strong></div><div><span>Class of</span><strong><?= e($job['graduation_year']) ?></strong></div><div><span>Openings</span><strong><?= e($job['openings']) ?></strong></div></div>
    <p><?= e(campusExcerpt($job['description'], 0, 145, '…')) ?></p>
    <div class="job-card-bottom"><div><span class="salary-text"><?= e(salaryRange($job['salary_min'], $job['salary_max'])) ?></span><small>Apply by <?= e(formatDate($job['deadline'])) ?></small></div><?php if (!empty($job['eligibility']) && !$job['eligibility']['eligible']): ?><span class="badge badge-warning"><span></span>Check eligibility</span><?php endif; ?></div>
    <a class="card-link" href="<?= e(url($detailRoute, ['id' => $job['id']])) ?>" aria-label="View <?= e($job['title']) ?> at <?= e($job['company']) ?>"><span>View opportunity</span><?= icon('arrow', 17) ?></a>
</article>
