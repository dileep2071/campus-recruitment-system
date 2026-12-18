<?php
$route = (string) ($_GET['r'] ?? 'home');
$currentUser = $user ?? null;
$active = static fn(string $name): string => $route === $name ? ' active' : '';
$homeRoute = $currentUser ? Auth::homeRoute($currentUser) : 'login';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="CampusConnect is an educational PHP and MySQL campus recruitment simulation with placement drives, eligible applications, interviews and offers.">
    <meta name="theme-color" content="#0b2833">
    <title><?= e($pageTitle ?? 'Campus recruitment') ?> · CampusConnect</title>
    <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script defer src="<?= e(asset('js/app.js')) ?>"></script>
</head>
<body class="public-body">
<a class="skip-link" href="#main-content">Skip to main content</a>
<header class="public-header">
    <div class="public-container nav-wrap">
        <a class="brand" href="<?= e(url('home')) ?>" aria-label="CampusConnect home">
            <img class="brand-emblem" src="<?= e(asset('images/campus-emblem.png')) ?>" alt="">
            <span class="brand-copy"><strong>CAMPUS <span>CONNECT</span></strong><small>PLACEMENT OFFICE</small></span>
        </a>
        <button class="icon-button public-menu-button" type="button" data-public-menu aria-label="Toggle navigation" aria-expanded="false" aria-controls="public-navigation"><?= icon('menu') ?></button>
        <nav class="public-nav" id="public-navigation" data-public-nav aria-label="Public navigation">
            <a class="<?= e($active('home')) ?>" href="<?= e(url('home')) ?>">Home</a>
            <a class="<?= e($active('drives')) ?>" href="<?= e(url('drives')) ?>">Placement drives</a>
            <a class="<?= e($active('about')) ?>" href="<?= e(url('about')) ?>">How it works</a>
            <a class="<?= e($active('contact')) ?>" href="<?= e(url('contact')) ?>">Contact</a>
            <div class="public-nav-account">
                <?php if ($currentUser): ?><a class="button button-small button-outline" href="<?= e(url($homeRoute)) ?>">Open dashboard <?= icon('arrow', 16) ?></a>
                <?php else: ?><a class="text-link" href="<?= e(url('login')) ?>">Sign in</a><a class="button button-small button-primary" href="<?= e(url('register')) ?>">Create a profile <?= icon('arrow', 16) ?></a><?php endif; ?>
            </div>
        </nav>
        <div class="nav-actions">
            <?php if ($currentUser): ?><a class="button button-small button-outline" href="<?= e(url($homeRoute)) ?>">Open dashboard <?= icon('arrow', 16) ?></a>
            <?php else: ?><a class="text-link" href="<?= e(url('login')) ?>">Sign in</a><a class="button button-small button-primary" href="<?= e(url('register')) ?>">Create a profile <?= icon('arrow', 16) ?></a><?php endif; ?>
        </div>
    </div>
</header>
<?php foreach (flashes() as $flash): ?><div class="public-container public-flashes"><div class="alert alert-<?= e(statusClass($flash['type'])) ?>" role="status"><?= icon($flash['type'] === 'success' ? 'check' : 'info', 19) ?><p><?= e($flash['message']) ?></p><button type="button" data-dismiss aria-label="Dismiss">×</button></div></div><?php endforeach; ?>
<main id="main-content" tabindex="-1"><?= $content ?></main>
<footer class="public-footer">
    <div class="public-container footer-grid">
        <div class="footer-brand"><a class="brand brand-light" href="<?= e(url('home')) ?>"><img class="brand-emblem" src="<?= e(asset('images/campus-emblem.png')) ?>" alt=""><span class="brand-copy"><strong>CAMPUS <span>CONNECT</span></strong><small>PLACEMENT OFFICE</small></span></a><p>One clear workspace for students, recruiters and placement administrators.</p><span class="demo-stamp"><?= icon('shield', 16) ?> Educational simulation</span></div>
        <div><h3>Explore</h3><a href="<?= e(url('drives')) ?>">Placement drives</a><a href="<?= e(url('about')) ?>">How it works</a><a href="<?= e(url('register')) ?>">Create a profile</a></div>
        <div><h3>Workspaces</h3><a href="<?= e(url('login')) ?>">Student sign in</a><a href="<?= e(url('login')) ?>">Recruiter sign in</a><a href="<?= e(url('contact')) ?>">Placement support</a></div>
        <div class="footer-notice"><h3>Important</h3><p>CampusConnect is a fictional training project. Companies, people, resumes, interviews and offers are demonstrations. No real recruitment, external verification or employment offer is produced.</p></div>
    </div>
    <div class="public-container footer-bottom"><span>© <?= date('Y') ?> CampusConnect Demo</span><span>PHP · MySQL · Locally generated imagery</span></div>
</footer>
</body>
</html>
