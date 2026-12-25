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
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='24' fill='%234f46e5'/><text x='50' y='68' font-size='58' text-anchor='middle' fill='white' font-family='Arial'>W</text></svg>">
</head>
<body>
<?= $content ?>
<?php if (isset($extraScripts)): ?>
    <?= $extraScripts ?>
<?php endif; ?>
</body>
</html>
