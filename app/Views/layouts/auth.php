<?php
/** @var string $title */
/** @var string $appName */
/** @var string $appVersion */
/** @var string $footerText */
/** @var string $logoUrl */
/** @var string $content */
/** @var \App\Services\UrlService $url */
/** @var \App\Services\LangService $lang */
?>
<!DOCTYPE html>
<html lang="<?= e($lang->getLocale()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> — <?= e($appName) ?></title>
    <link rel="stylesheet" href="<?= e($url->asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e($url->asset('vendor/bootstrap-icons/font/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e($url->asset('css/app.css')) ?>">
</head>
<body class="auth-body">
<main class="container d-flex flex-column justify-content-center align-items-center min-vh-100 py-4">
    <?= $content ?>
    <footer class="text-center text-white-50 small mt-4">
        <?= e($footerText) ?> · v<?= e($appVersion) ?>
    </footer>
</main>
<script src="<?= e($url->asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e($url->asset('js/app.js')) ?>"></script>
</body>
</html>

