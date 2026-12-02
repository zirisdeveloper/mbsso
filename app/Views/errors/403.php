<?php
/** @var string|null $message */
/** @var \App\Core\Router $router */
?>
<div class="card auth-card p-4 p-sm-5 text-center">
    <div class="text-danger fs-1 mb-2"><i class="bi bi-shield-x"></i></div>
    <h1 class="h4 fw-bold mb-2">403 — Accès refusé</h1>
    <p class="text-muted mb-4">
        <?= e($message ?? 'Vous ne disposez pas des droits nécessaires pour accéder à cette ressource.') ?>
    </p>
    <a href="<?= e($router->url('home.index')) ?>" class="btn btn-portal">Retour au portail</a>
</div>

