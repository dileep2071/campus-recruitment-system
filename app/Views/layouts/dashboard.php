<?php
$route = (string) ($_GET['r'] ?? 'dashboard');
$currentUser = $user;
$unreadCount = (int) (Database::fetchOne('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND is_read = 0', [$currentUser['id']])['total'] ?? 0);
$isActive = static fn(array $routes): string => in_array($route, $routes, true) ? ' active' : '';
$role = $currentUser['role'];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="CampusConnect educational campus recruitment workspace.">
    <meta name="theme-color" content="#0b2833">
    <title><?= e($pageTitle ?? 'Dashboard') ?> · CampusConnect</title>
    <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script defer src="<?= e(asset('js/app.js')) ?>"></script>
</head>
<body class="dashboard-body">
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="app-frame">
    <div class="sidebar-overlay" data-sidebar-close aria-hidden="true"></div>
    <aside class="sidebar" id="app-sidebar" aria-label="Workspace navigation">
        <div class="sidebar-brand"><a class="brand brand-light" href="<?= e(url('dashboard')) ?>"><img class="brand-emblem" src="<?= e(asset('images/campus-emblem.png')) ?>" alt=""><span class="brand-copy"><strong>CAMPUS <span>CONNECT</span></strong><small><?= e(strtoupper(roleLabel($role))) ?></small></span></a><button class="icon-button sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><?= icon('close') ?></button></div>
        <div class="workspace-label"><span><?= $role === 'admin' ? 'PLACEMENT OPERATIONS' : ($role === 'recruiter' ? 'TALENT WORKSPACE' : 'MY CAREER DESK') ?></span><span class="live-dot"></span></div>
        <nav class="sidebar-nav">
            <p class="nav-section">Overview</p>
            <a class="nav-link<?= $isActive(['dashboard']) ?>" href="<?= e(url('dashboard')) ?>"><?= icon('grid') ?><span>Dashboard</span></a>
            <a class="nav-link<?= $isActive(['jobs', 'job', 'recruiter-job-form']) ?>" href="<?= e(url('jobs')) ?>"><?= icon('briefcase') ?><span><?= $role === 'student' ? 'Explore jobs' : 'Job management' ?></span></a>
            <a class="nav-link<?= $isActive(['applications', 'application']) ?>" href="<?= e(url('applications')) ?>"><?= icon('file') ?><span><?= $role === 'student' ? 'My applications' : 'Applications' ?></span></a>
            <a class="nav-link<?= $isActive(['interviews']) ?>" href="<?= e(url('interviews')) ?>"><?= icon('calendar') ?><span>Interviews</span></a>
            <a class="nav-link<?= $isActive(['offers']) ?>" href="<?= e(url('offers')) ?>"><?= icon('star') ?><span>Offers</span></a>
            <?php if ($role === 'recruiter'): ?><p class="nav-section">Recruitment</p><a class="nav-link<?= $isActive(['recruiter-job-form']) ?>" href="<?= e(url('recruiter-job-form')) ?>"><?= icon('plus') ?><span>Create a job</span></a><?php endif; ?>
            <?php if ($role === 'admin'): ?>
                <p class="nav-section">Placement office</p>
                <a class="nav-link<?= $isActive(['admin-users']) ?>" href="<?= e(url('admin-users')) ?>"><?= icon('users') ?><span>User approvals</span></a>
                <a class="nav-link<?= $isActive(['admin-drives', 'admin-drive-form']) ?>" href="<?= e(url('admin-drives')) ?>"><?= icon('graduation') ?><span>Placement drives</span></a>
                <a class="nav-link<?= $isActive(['admin-reports']) ?>" href="<?= e(url('admin-reports')) ?>"><?= icon('chart') ?><span>Reports & insights</span></a>
                <p class="nav-section">Configuration</p>
                <a class="nav-link<?= $isActive(['admin-messages']) ?>" href="<?= e(url('admin-messages')) ?>"><?= icon('mail') ?><span>Support inbox</span></a>
                <a class="nav-link<?= $isActive(['admin-settings']) ?>" href="<?= e(url('admin-settings')) ?>"><?= icon('settings') ?><span>Settings</span></a>
                <a class="nav-link<?= $isActive(['admin-activity']) ?>" href="<?= e(url('admin-activity')) ?>"><?= icon('clock') ?><span>Activity log</span></a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-bottom"><div class="simulation-note"><?= icon('info', 18) ?><div><strong>Simulation only</strong><span>Fictional people, jobs and offers.</span></div></div><a class="sidebar-profile<?= $isActive(['profile']) ?>" href="<?= e(url('profile')) ?>"><span class="avatar avatar-small"><?= e(initials($currentUser['name'])) ?></span><span><strong><?= e($currentUser['name']) ?></strong><small><?= e(roleLabel($role)) ?></small></span><?= icon('settings', 17) ?></a></div>
    </aside>
    <div class="workspace">
        <header class="topbar"><div class="topbar-title"><button class="icon-button menu-toggle" type="button" data-sidebar-open aria-label="Open navigation" aria-controls="app-sidebar"><?= icon('menu') ?></button><div><span class="eyebrow">CAMPUSCONNECT / <?= e(strtoupper($role)) ?></span><strong><?= e($pageTitle ?? 'Dashboard') ?></strong></div></div><div class="topbar-actions"><span class="environment-pill"><span class="live-dot"></span> Demo environment</span><a class="icon-button notification-button" href="<?= e(url('notifications')) ?>" aria-label="Notifications, <?= $unreadCount ?> unread"><?= icon('bell') ?><?php if ($unreadCount): ?><span class="notification-count"><?= $unreadCount > 99 ? '99+' : $unreadCount ?></span><?php endif; ?></a><form method="post" action="<?= e(url('logout')) ?>"><?= csrfField() ?><button class="icon-button" type="submit" aria-label="Sign out" title="Sign out"><?= icon('logout') ?></button></form></div></header>
        <main class="main-content" id="main-content" tabindex="-1">
            <?php foreach (flashes() as $flash): ?><div class="alert alert-<?= e(statusClass($flash['type'])) ?>" role="status"><?= icon($flash['type'] === 'success' ? 'check' : 'info', 19) ?><p><?= e($flash['message']) ?></p><button type="button" data-dismiss aria-label="Dismiss">×</button></div><?php endforeach; ?>
            <?= $content ?>
            <footer class="app-footer"><span>© <?= date('Y') ?> CampusConnect educational simulation</span><span>PHP · MySQL · Fictional recruitment records</span></footer>
        </main>
    </div>
</div>
</body>
</html>
