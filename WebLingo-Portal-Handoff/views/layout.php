<?php
$title = isset($title) ? $title : APP_NAME;
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($title) ?></title>
    <link rel="stylesheet" href="<?= h(url('/assets/tool.css')) ?>?v=<?= h((string) @filemtime(__DIR__ . '/../assets/tool.css')) ?>">
    <link rel="icon" type="image/svg+xml" href="<?= h(url('/assets/brand/mark.svg')) ?>">
</head>
<body>
<?= $content ?>
<?php if (isset($extraScripts)): ?>
    <?= $extraScripts ?>
<?php endif; ?>
</body>
</html>
