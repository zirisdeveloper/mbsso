<?php
/** @var array $adStatus */
/** @var array $ldapSummary */
/** @var \App\Core\Router $router */
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 fw-bold mb-0">État du serveur Active Directory</h1>
    <a href="<?= e($router->url('admin.ad_status')) ?>" class="btn btn-outline-primary btn-sm">
        <i class="bi bi-arrow-clockwise me-1"></i>Relancer le test
    </a>
</div>

<div class="card border-0 shadow-sm p-4 mb-4">
    <div class="d-flex align-items-center gap-3">
        <?php if (!empty($adStatus['available'])): ?>
            <div class="fs-1 text-success"><i class="bi bi-check-circle-fill"></i></div>
            <div>
                <h2 class="h5 fw-bold text-success mb-1">Active Directory disponible</h2>
                <p class="mb-0 text-muted"><?= e((string) ($adStatus['message'] ?? '')) ?> (Latence : <?= e((string) ($adStatus['latency_ms'] ?? 0)) ?> ms)</p>
            </div>
        <?php else: ?>
            <div class="fs-1 text-danger"><i class="bi bi-exclamation-octagon-fill"></i></div>
            <div>
                <h2 class="h5 fw-bold text-danger mb-1">Active Directory indisponible</h2>
                <p class="mb-0 text-muted"><?= e((string) ($adStatus['message'] ?? '')) ?></p>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-bold">Paramètres LDAP actifs (hors secrets)</div>
    <div class="table-responsive">
        <table class="table mb-0 small">
            <tbody>
                <tr><th class="w-25">Hôte AD</th><td><code><?= e((string) ($ldapSummary['host'] ?? '-')) ?></code></td></tr>
                <tr><th>Port</th><td><?= e((string) ($ldapSummary['port'] ?? '-')) ?></td></tr>
                <tr><th>Transport sécurisé</th><td><code><?= e((string) ($ldapSummary['use_tls'] ?? '-')) ?></code></td></tr>
                <tr><th>Vérification certificat TLS</th><td><?= !empty($ldapSummary['tls_verify']) ? '<span class="badge bg-success">Stricte (activée)</span>' : '<span class="badge bg-danger">Désactivée</span>' ?></td></tr>
                <tr><th>Domaine AD</th><td><?= e((string) ($ldapSummary['domain'] ?? '-')) ?></td></tr>
                <tr><th>Base DN</th><td><code><?= e((string) ($ldapSummary['base_dn'] ?? '-')) ?></code></td></tr>
                <tr><th>Attribut utilisateur</th><td><code><?= e((string) ($ldapSummary['user_attribute'] ?? '-')) ?></code></td></tr>
                <tr><th>Timeout connexion</th><td><?= e((string) ($ldapSummary['timeout'] ?? '-')) ?> s</td></tr>
            </tbody>
        </table>
    </div>
</div>

