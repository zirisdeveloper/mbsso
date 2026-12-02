<?php
/** @var string $title */
/** @var string $appName */
/** @var string $appVersion */
/** @var string $footerText */
/** @var string $logoUrl */
/** @var string $content */
/** @var array|null $currentUser */
/** @var string|null $authMode */
/** @var bool $isAdmin */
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
    <title><?= e($title) ?> — <?= e($appName) ?></title>
    <link rel="stylesheet" href="<?= e($url->asset('vendor/bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e($url->asset('vendor/bootstrap-icons/font/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e($url->asset('css/app.css')) ?>">
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark navbar-portal sticky-top">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold" href="<?= e($router->url('home.index')) ?>">
            <img src="<?= e($logoUrl) ?>" alt="<?= e($appName) ?>" class="navbar-logo">
            <span><?= e($appName) ?></span>
        </a>

        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#portalNavbar" aria-controls="portalNavbar" aria-expanded="false" aria-label="Menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="portalNavbar">
            <div class="ms-auto d-flex flex-column flex-lg-row align-items-lg-center gap-2 gap-lg-3 mt-3 mt-lg-0">
                <?php if ($authMode === 'online'): ?>
                    <span class="badge rounded-pill status-badge-online px-3 py-2">
                        <i class="bi bi-shield-check me-1"></i><?= e($lang->get('mode.online.badge')) ?>
                    </span>
                <?php elseif ($authMode === 'offline'): ?>
                    <span class="badge rounded-pill status-badge-offline px-3 py-2">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= e($lang->get('mode.offline.badge')) ?>
                    </span>
                <?php endif; ?>

                <?php if ($isAdmin): ?>
                    <a class="btn btn-outline-light btn-sm" href="<?= e($router->url('admin.dashboard')) ?>">
                        <i class="bi bi-sliders me-1"></i><?= e($lang->get('home.admin')) ?>
                    </a>
                <?php endif; ?>

                <?php if ($currentUser !== null): ?>
                    <div class="dropdown">
                        <button class="btn btn-light btn-sm dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-person-circle"></i>
                            <span><?= e($currentUser['display_name'] !== '' ? $currentUser['display_name'] : $currentUser['username']) ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li class="px-3 py-2 small text-muted border-bottom">
                                <div class="fw-semibold text-dark"><?= e($currentUser['username']) ?></div>
                                <div><?= e($lang->get('home.connected_at')) ?> : <?= e(date('d/m/Y H:i', (int) $currentUser['login_at'])) ?></div>
                                <div>Mode : <strong><?= e($authMode === 'online' ? 'Connecté (AD)' : 'Déconnecté') ?></strong></div>
                            </li>
                            <li>
                                <form method="post" action="<?= e($router->url('auth.logout')) ?>" class="m-0">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                    <button type="submit" class="dropdown-item text-danger py-2">
                                        <i class="bi bi-box-arrow-right me-2"></i><?= e($lang->get('home.logout')) ?>
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<main class="container my-4 flex-grow-1">
    <?= $content ?>
</main>

<footer class="portal-footer py-3">
    <div class="container d-flex flex-column flex-sm-row justify-content-between align-items-center small text-muted gap-2">
        <span><?= e($footerText) ?></span>
        <span><?= e($appName) ?> v<?= e($appVersion) ?></span>
    </div>
</footer>

<script src="<?= e($url->asset('vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e($url->asset('js/app.js')) ?>"></script>
</body>
</html>

