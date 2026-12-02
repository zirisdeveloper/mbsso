<?php
/** @var string $appName */
/** @var string $logoUrl */
/** @var string $notice */
/** @var string $homeUrl */
?>
<div id="offlineRedirectBox" class="card auth-card p-4 p-sm-5 text-center" data-redirect-url="<?= e($homeUrl) ?>">
    <div class="mb-3">
        <img src="<?= e($logoUrl) ?>" alt="<?= e($appName) ?>" class="auth-logo mb-2">
        <h1 class="h4 fw-bold text-dark"><?= e($appName) ?></h1>
    </div>

    <div class="alert alert-warning text-start d-flex align-items-start gap-2 mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-5 mt-1"></i>
        <div>
            <div class="fw-bold mb-1">Mode déconnecté activé</div>
            <div><?= e($notice) ?></div>
        </div>
    </div>

    <p class="small text-muted mb-3">
        Redirection automatique dans <strong id="offlineCountdown">2</strong> seconde(s)...
    </p>

    <a href="<?= e($homeUrl) ?>" class="btn btn-warning fw-semibold w-100">
        <i class="bi bi-arrow-right-circle me-1"></i>Accéder au portail maintenant
    </a>
</div>
<noscript>
    <meta http-equiv="refresh" content="2;url=<?= e($homeUrl) ?>">
</noscript>

