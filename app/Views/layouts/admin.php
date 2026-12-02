<?php
/** @var string $title */
/** @var string $appName */
/** @var string $appVersion */
/** @var string $footerText */
/** @var string $logoUrl */
/** @var string $content */
/** @var string $activeTab */
/** @var array|null $currentUser */
/** @var string $csrfToken */
/** @var \App\Services\UrlService $url */
/** @var \App\Core\Router $router */
/** @var \App\Services\LangService $lang */
?>
<!DOCTYPE html>
<html lang="<?= e($lang->getLocale()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> — Administration <?= e($appName) ?></title>
    <link rel="stylesheet" href="<?= e($url->asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e($url->asset('vendor/bootstrap-icons/font/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e($url->asset('css/app.css')) ?>">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark navbar-portal sticky-top">
    <div class="container-fluid px-lg-4">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="<?= e($router->url('admin.dashboard')) ?>">
            <img src="<?= e($logoUrl) ?>" alt="<?= e($appName) ?>" class="navbar-logo">
            <span><?= e($appName) ?> · Admin</span>
        </a>

        <div class="d-flex align-items-center gap-2 ms-auto">
            <a class="btn btn-outline-light btn-sm" href="<?= e($router->url('home.index')) ?>">
                <i class="bi bi-grid-3x3-gap me-1"></i><?= e($lang->get('admin.back_home')) ?>
            </a>
            <form method="post" action="<?= e($router->url('auth.logout')) ?>" class="m-0">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <button type="submit" class="btn btn-danger btn-sm">
                    <i class="bi bi-box-arrow-right me-1"></i><?= e($lang->get('home.logout')) ?>
                </button>
            </form>
        </div>
    </div>
</nav>

<div class="container-fluid px-lg-4 my-4 flex-grow-1">
    <div class="row g-4">
        <aside class="col-lg-3 col-xl-2">
            <div class="card border-0 shadow-sm p-2 admin-sidebar">
                <div class="px-2 py-2 small text-muted border-bottom mb-2">
                    Connecté : <strong><?= e($currentUser['username'] ?? '') ?></strong>
                </div>
                <nav class="nav flex-column gap-1">
                    <a class="nav-link <?= $activeTab === 'dashboard' ? 'active' : '' ?>" href="<?= e($router->url('admin.dashboard')) ?>">
                        <i class="bi bi-speedometer2 me-2"></i><?= e($lang->get('admin.dashboard')) ?>
                    </a>
                    <a class="nav-link <?= $activeTab === 'applications' ? 'active' : '' ?>" href="<?= e($router->url('admin.applications')) ?>">
                        <i class="bi bi-app-indicator me-2"></i><?= e($lang->get('admin.applications')) ?>
                    </a>
                    <a class="nav-link <?= $activeTab === 'categories' ? 'active' : '' ?>" href="<?= e($router->url('admin.categories')) ?>">
                        <i class="bi bi-tags me-2"></i><?= e($lang->get('admin.categories')) ?>
                    </a>
                    <a class="nav-link <?= $activeTab === 'logs' ? 'active' : '' ?>" href="<?= e($router->url('admin.logs')) ?>">
                        <i class="bi bi-journal-text me-2"></i><?= e($lang->get('admin.logs')) ?>
                    </a>
                    <a class="nav-link <?= $activeTab === 'statistics' ? 'active' : '' ?>" href="<?= e($router->url('admin.statistics')) ?>">
                        <i class="bi bi-bar-chart-line me-2"></i><?= e($lang->get('admin.stats')) ?>
                    </a>
                    <a class="nav-link <?= $activeTab === 'ad_status' ? 'active' : '' ?>" href="<?= e($router->url('admin.ad_status')) ?>">
                        <i class="bi bi-hdd-network me-2"></i><?= e($lang->get('admin.ad_status')) ?>
                    </a>
                    <a class="nav-link <?= $activeTab === 'config' ? 'active' : '' ?>" href="<?= e($router->url('admin.config')) ?>">
                        <i class="bi bi-gear me-2"></i><?= e($lang->get('admin.config')) ?>
                    </a>
                </nav>
            </div>
        </aside>

        <section class="col-lg-9 col-xl-10">
            <?= $content ?>
        </section>
    </div>
</div>

<footer class="portal-footer py-3">
    <div class="container-fluid px-lg-4 d-flex justify-content-between align-items-center small text-muted">
        <span><?= e($footerText) ?></span>
        <span><?= e($appName) ?> v<?= e($appVersion) ?></span>
    </div>
</footer>

<script src="<?= e($url->asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e($url->asset('js/app.js')) ?>"></script>
</body>
</html>

