<?php
/** @var int $totalApps */
/** @var int $activeAppsCount */
/** @var int $categoriesCount */
/** @var int $activeTicketsCount */
/** @var array $stats */
/** @var array $adStatus */
/** @var array $recentLogs */
/** @var \App\Core\Router $router */
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 fw-bold mb-0">Tableau de bord</h1>
    <a href="<?= e($router->url('admin.applications.create')) ?>" class="btn btn-portal btn-sm">
        <i class="bi bi-plus-lg me-1"></i>Nouvelle application
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 p-3">
            <div class="text-muted small">Applications actives</div>
            <div class="fs-2 fw-bold text-primary"><?= e((string) $activeAppsCount) ?> <span class="fs-6 text-muted fw-normal">/ <?= e((string) $totalApps) ?></span></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 p-3">
            <div class="text-muted small">Connexions AD (7j)</div>
            <div class="fs-2 fw-bold text-success"><?= e((string) ($stats['online_logins'] ?? 0)) ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 p-3">
            <div class="text-muted small">Tickets SSO validés (7j)</div>
            <div class="fs-2 fw-bold text-info"><?= e((string) ($stats['tickets_validated'] ?? 0)) ?></div>
            <div class="small text-muted">En cours : <?= e((string) $activeTicketsCount) ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100 p-3">
            <div class="text-muted small">Serveur Active Directory</div>
            <?php if (!empty($adStatus['available'])): ?>
                <div class="fs-5 fw-bold text-success mt-1"><i class="bi bi-check-circle-fill me-1"></i>Disponible</div>
                <div class="small text-muted">Latence : <?= e((string) ($adStatus['latency_ms'] ?? 0)) ?> ms</div>
            <?php else: ?>
                <div class="fs-5 fw-bold text-danger mt-1"><i class="bi bi-x-octagon-fill me-1"></i>Indisponible</div>
                <div class="small text-muted text-truncate"><?= e((string) ($adStatus['message'] ?? '')) ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
        <h2 class="h6 fw-bold mb-0">Activité récente</h2>
        <a href="<?= e($router->url('admin.logs')) ?>" class="btn btn-outline-secondary btn-sm">Voir tous les journaux</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Horodatage</th>
                    <th>Niveau</th>
                    <th>Événement</th>
                    <th>Utilisateur</th>
                    <th>Message</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recentLogs)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">Aucun événement enregistré aujourd'hui.</td></tr>
                <?php else: ?>
                    <?php foreach ($recentLogs as $entry): ?>
                        <?php
                            $lvl = (string) ($entry['level'] ?? 'INFO');
                            $badgeClass = $lvl === 'SECURITY' ? 'bg-danger' : ($lvl === 'ERROR' ? 'bg-danger-subtle text-danger' : ($lvl === 'WARNING' ? 'bg-warning text-dark' : 'bg-secondary'));
                        ?>
                        <tr>
                            <td class="text-nowrap"><?= e((string) ($entry['local_time'] ?? '')) ?></td>
                            <td><span class="badge <?= e($badgeClass) ?>"><?= e($lvl) ?></span></td>
                            <td><code><?= e((string) ($entry['event'] ?? '')) ?></code></td>
                            <td><?= e((string) ($entry['username'] ?? '-')) ?></td>
                            <td class="log-table-cell-msg"><?= e((string) ($entry['message'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

