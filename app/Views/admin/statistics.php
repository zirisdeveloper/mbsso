<?php
/** @var int $days */
/** @var array $stats */
/** @var \App\Core\Router $router */
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 fw-bold mb-0">Statistiques de connexion (<?= e((string) $days) ?> derniers jours)</h1>
    <div class="btn-group btn-group-sm">
        <?php foreach ([7, 14, 30] as $d): ?>
            <a href="<?= e($router->url('admin.statistics') . '?days=' . $d) ?>" class="btn <?= $days === $d ? 'btn-portal' : 'btn-outline-secondary' ?>"><?= e((string) $d) ?> j</a>
        <?php endforeach; ?>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="card border-0 shadow-sm p-3"><div class="small text-muted">Connexions AD (online)</div><div class="fs-3 fw-bold text-success"><?= e((string) ($stats['online_logins'] ?? 0)) ?></div></div></div>
    <div class="col-md-3"><div class="card border-0 shadow-sm p-3"><div class="small text-muted">Connexions déconnectées</div><div class="fs-3 fw-bold text-warning"><?= e((string) ($stats['offline_logins'] ?? 0)) ?></div></div></div>
    <div class="col-md-3"><div class="card border-0 shadow-sm p-3"><div class="small text-muted">Échecs / refus</div><div class="fs-3 fw-bold text-danger"><?= e((string) ($stats['failed_logins'] ?? 0)) ?></div></div></div>
    <div class="col-md-3"><div class="card border-0 shadow-sm p-3"><div class="small text-muted">Tickets SSO émis / validés</div><div class="fs-3 fw-bold text-primary"><?= e((string) ($stats['tickets_issued'] ?? 0)) ?> / <?= e((string) ($stats['tickets_validated'] ?? 0)) ?></div></div></div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Détail journalier</div>
            <div class="table-responsive">
                <table class="table align-middle mb-0 small">
                    <thead class="table-light">
                        <tr><th>Date</th><th>AD Online</th><th>Offline</th><th>Échecs</th><th>Tickets SSO</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($stats['by_day'])): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">Aucune donnée disponible.</td></tr>
                        <?php else: ?>
                            <?php foreach ($stats['by_day'] as $row): ?>
                                <tr>
                                    <td><?= e((string) $row['date']) ?></td>
                                    <td><span class="badge bg-success-subtle text-success"><?= e((string) $row['online']) ?></span></td>
                                    <td><span class="badge bg-warning-subtle text-warning-emphasis"><?= e((string) $row['offline']) ?></span></td>
                                    <td><span class="badge bg-danger-subtle text-danger"><?= e((string) $row['failed']) ?></span></td>
                                    <td><span class="badge bg-primary-subtle text-primary"><?= e((string) $row['sso']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold">Applications les plus lancées (SSO)</div>
            <ul class="list-group list-group-flush small">
                <?php if (empty($stats['by_app'])): ?>
                    <li class="list-group-item text-muted py-4 text-center">Aucun lancement SSO enregistré.</li>
                <?php else: ?>
                    <?php foreach ($stats['by_app'] as $appId => $count): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <code><?= e((string) $appId) ?></code>
                            <span class="badge bg-primary rounded-pill"><?= e((string) $count) ?></span>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</div>

