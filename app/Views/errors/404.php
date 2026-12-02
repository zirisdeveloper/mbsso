<?php
/** @var \App\Core\Router $router */
?>
<div class="card auth-card p-4 p-sm-5 text-center">
    <div class="text-secondary fs-1 mb-2"><i class="bi bi-signpost-split"></i></div>
    <h1 class="h4 fw-bold mb-2">404 — Page introuvable</h1>
    <p class="text-muted mb-4">La page demandée n'existe pas ou a été déplacée.</p>
    <a href="<?= e($router->url('root')) ?>" class="btn btn-portal">Retour à l'accueil</a>
</div>

