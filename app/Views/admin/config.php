<?php
/** @var array $summary */
?>
<h1 class="h3 fw-bold mb-4">Informations de configuration</h1>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">Application &amp; Déploiement</div>
            <table class="table mb-0 small">
                <tbody>
                    <tr><th>Nom configuré</th><td class="fw-semibold"><?= e((string) $summary['application']['name']) ?></td></tr>
                    <tr><th>Version</th><td><?= e((string) $summary['application']['version']) ?></td></tr>
                    <tr><th>Langue par défaut</th><td><code><?= e((string) $summary['application']['default_locale']) ?></code></td></tr>
                    <tr><th>Chemin de déploiement (base_path)</th><td><code><?= e((string) $summary['deployment']['base_path']) ?></code></td></tr>
                    <tr><th>URL de base</th><td><code><?= e((string) $summary['deployment']['base_url']) ?></code></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white fw-bold">Sécurité &amp; SSO</div>
            <table class="table mb-0 small">
                <tbody>
                    <tr><th>Timeout session online</th><td><?= e((string) $summary['security']['session_timeout']) ?> s</td></tr>
                    <tr><th>Timeout session offline</th><td><?= e((string) $summary['security']['offline_session_timeout']) ?> s</td></tr>
                    <tr><th>Cookies Secure / HttpOnly / SameSite</th><td><?= $summary['security']['cookie_secure'] ? 'Oui' : 'Non' ?> / <?= $summary['security']['cookie_httponly'] ? 'Oui' : 'Non' ?> / <?= e((string) $summary['security']['cookie_samesite']) ?></td></tr>
                    <tr><th>Protection CSRF</th><td><?= $summary['security']['csrf_enabled'] ? '<span class="badge bg-success">Activée</span>' : '<span class="badge bg-danger">Désactivée</span>' ?></td></tr>
                    <tr><th>SSO global / TTL ticket</th><td><?= $summary['sso']['enabled'] ? 'Activé' : 'Désactivé' ?> / <?= e((string) $summary['sso']['ticket_ttl']) ?> s</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">État des ressources système &amp; extensions PHP (<?= e((string) $summary['runtime']['php_version']) ?>)</div>
            <div class="card-body">
                <div class="row g-3 small">
                    <?php foreach ($summary['paths_status'] as $label => $ok): ?>
                        <div class="col-md-4">
                            <div class="p-2 border rounded d-flex justify-content-between align-items-center">
                                <span><?= e((string) $label) ?></span>
                                <span class="badge <?= $ok ? 'bg-success' : 'bg-danger' ?>"><?= $ok ? 'OK' : 'Erreur' ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php foreach ($summary['runtime']['extensions'] as $ext => $loaded): ?>
                        <div class="col-md-3">
                            <div class="p-2 border rounded d-flex justify-content-between align-items-center">
                                <span>ext-<?= e((string) $ext) ?></span>
                                <span class="badge <?= $loaded ? 'bg-success' : 'bg-warning text-dark' ?>"><?= $loaded ? 'Chargée' : 'Absente' ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

