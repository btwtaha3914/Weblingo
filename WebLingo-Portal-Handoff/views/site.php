<?php
/** Layout of the public website (home, guide, sign in). The tool itself uses layout.php. */
$asset = function ($path) {
    return h(url('/assets/' . $path)) . '?v=' . h((string) @filemtime(__DIR__ . '/../assets/' . $path));
};
$page = isset($page) ? $page : '';
$signedIn = Auth::toolUnlocked();
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($title) ?></title>
    <meta name="description" content="<?= h(isset($description) ? $description : 'WebLingo translates your website and adds a language button to it.') ?>">
    <?php if ($page === 'login'): ?><meta name="robots" content="noindex"><?php endif; ?>
    <meta name="theme-color" content="#14256B">
    <link rel="icon" type="image/svg+xml" href="<?= $asset('brand/mark.svg') ?>">
    <link rel="preload" as="font" type="font/woff2" href="<?= h(url('/assets/fonts/readex-pro-latin-wght-normal.woff2')) ?>" crossorigin>
    <link rel="stylesheet" href="<?= $asset('site.css') ?>">
</head>
<body class="page-<?= h($page) ?>">
<a class="skip" href="#main">Skip to content</a>
<header class="site-head">
    <div class="wrap site-head-in">
        <a class="logo" href="<?= h(url('/')) ?>"><img src="<?= $asset('brand/logo.svg') ?>" alt="WebLingo home" width="152" height="38"></a>
        <nav class="site-nav" aria-label="Main">
            <a href="<?= h(url('/')) ?>#how">How it works</a>
            <a href="<?= h(url('/guide')) ?>"<?= $page === 'guide' ? ' aria-current="page"' : '' ?>>Guide</a>
            <a href="<?= h(url('/')) ?>#questions">Questions</a>
        </nav>
        <?php if ($signedIn): ?>
            <a class="button button-navy" href="<?= h(url('/tool')) ?>">Open the tool</a>
        <?php elseif ($page !== 'login'): ?>
            <a class="button button-navy" href="<?= h(url('/login')) ?>">Sign in</a>
        <?php endif; ?>
    </div>
</header>
<main id="main">
<?= $content ?>
</main>
<footer class="site-foot">
    <div class="wrap site-foot-in">
        <img src="<?= $asset('brand/logo-white.svg') ?>" alt="WebLingo" width="152" height="38">
        <nav aria-label="Footer">
            <a href="<?= h(url('/')) ?>#how">How it works</a>
            <a href="<?= h(url('/guide')) ?>">Guide</a>
            <a href="<?= h(url('/')) ?>#questions">Questions</a>
            <a href="<?= h(url($signedIn ? '/tool' : '/login')) ?>"><?= $signedIn ? 'Open the tool' : 'Sign in' ?></a>
        </nav>
    </div>
</footer>
<script src="<?= $asset('site.js') ?>" defer></script>
</body>
</html>
