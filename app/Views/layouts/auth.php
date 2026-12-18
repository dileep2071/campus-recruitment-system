<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Sign in to the CampusConnect educational recruitment workspace.">
    <meta name="theme-color" content="#0b2833">
    <title><?= e($pageTitle ?? 'Account') ?> · CampusConnect</title>
    <link rel="icon" href="<?= e(asset('images/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <script defer src="<?= e(asset('js/app.js')) ?>"></script>
</head>
<body class="auth-body">
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="auth-shell">
    <aside class="auth-visual" aria-label="CampusConnect introduction">
        <img src="<?= e(asset('images/campus-interview.jpg')) ?>" alt="Students and recruiters in a campus interview setting">
        <div class="auth-visual-overlay"></div>
        <a class="brand brand-light auth-brand" href="<?= e(url('home')) ?>"><img class="brand-emblem" src="<?= e(asset('images/campus-emblem.png')) ?>" alt=""><span class="brand-copy"><strong>CAMPUS <span>CONNECT</span></strong><small>PLACEMENT OFFICE</small></span></a>
        <div class="auth-visual-copy"><span class="eyebrow light"><span class="eyebrow-line"></span> ONE CONNECTED WORKSPACE</span><h2>Potential meets<br>opportunity.</h2><p>Eligible applications, transparent pipelines, conflict-aware interviews and clear offer decisions.</p><div class="auth-proof"><span><?= icon('shield', 17) ?> Role-based access</span><span><?= icon('check', 17) ?> Private resumes</span></div></div>
        <span class="auth-image-note">Fictional educational simulation · Generated campus imagery</span>
    </aside>
    <main class="auth-main" id="main-content" tabindex="-1">
        <div class="auth-top"><a href="<?= e(url('home')) ?>">← Back to CampusConnect</a><span>Secure demo workspace</span></div>
        <div class="auth-form-wrap"><?php foreach (flashes() as $flash): ?><div class="alert alert-<?= e(statusClass($flash['type'])) ?>" role="status"><?= icon($flash['type'] === 'success' ? 'check' : 'info', 19) ?><p><?= e($flash['message']) ?></p><button type="button" data-dismiss aria-label="Dismiss">×</button></div><?php endforeach; ?><?= $content ?></div>
        <footer class="auth-footer">© <?= date('Y') ?> CampusConnect · PHP / MySQL educational project</footer>
    </main>
</div>
</body>
</html>
