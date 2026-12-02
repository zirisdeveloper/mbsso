<?php
/** @var array<int, \App\Models\Application> $applications */
/** @var string|null $flashSuccess */
/** @var string|null $flashError */
/** @var string|null $newSecret */
/** @var string|null $newSecretApp */
/** @var string $csrfToken */
/** @var \App\Core\Router $router */
?>
<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <h1 class="h3 fw-bold mb-0">Gestion des applications</h1>
    <a href="<?= e($router->url('admin.applications.create')) ?>" class="btn btn-portal btn-sm">
        <i class="bi bi-plus-lg me-1"></i>Ajouter une application
    </a>
</div>

<?php if ($flashSuccess !== null): ?>
    <div class="alert alert-success"><?= e($flashSuccess) ?></div>
<?php endif; ?>
<?php if ($flashError !== null): ?>
    <div class="alert alert-danger"><?= e($flashError) ?></div>
<?php endif; ?>

<?php if ($newSecret !== null): ?>
    <div class="alert alert-warning border-warning shadow-sm">
        <div class="fw-bold mb-1"><i class="bi bi-key-fill me-1"></i>Secret applicatif généré pour <?= e((string) $newSecretApp) ?></div>
        <p class="small mb-2">Copiez ce secret immédiatement : pour des raisons de sécurité, il ne sera plus jamais affiché (seul son condensat haché est conservé).</p>
        <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-2">
            <div id="secretCodeValue" class="secret-code-box flex-grow-1"><?= e($newSecret) ?></div>
            <button type="button" id="copySecretBtn" class="btn btn-dark btn-sm"><i class="bi bi-clipboard me-1"></i>Copier</button>
        </div>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Application</th>
                    <th>Catégorie</th>
                    <th>URL de base</th>
                    <th>SSO</th>
                    <th>Visibilité</th>
                    <th>Client ID</th>
                    <th>Statut</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($applications)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">Aucune application configurée.</td></tr>
                <?php else: ?>
                    <?php foreach ($applications as $app): ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($app->getApplicationName()) ?></div>
                                <div class="small text-muted"><code><?= e($app->getApplicationId()) ?></code></div>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= e($app->getCategory()) ?></span></td>
                            <td class="small text-truncate"><?= e($app->getBaseUrl()) ?></td>
                            <td>
                                <?php if ($app->isSsoEnabled()): ?>
                                    <span class="badge bg-success-subtle text-success">Activé</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary">Désactivé</span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if ($app->getUsersFilter() === ''): ?>
                                    <span class="badge bg-info-subtle text-info-emphasis">Tous</span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis" title="<?= e($app->getUsersFilter()) ?>">
                                        Restreint (<?= e((string) count($app->getAllowedUsers())) ?>)
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="small"><code><?= e($app->getClientId()) ?></code></td>
                            <td>
                                <?php if ($app->isActive()): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= e($router->url('admin.applications.edit', ['id' => $app->getApplicationId()])) ?>" class="btn btn-outline-primary btn-sm" title="Modifier">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="post" action="<?= e($router->url('admin.applications.toggle', ['id' => $app->getApplicationId()])) ?>" class="d-inline">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                    <button type="submit" class="btn btn-outline-warning btn-sm" title="<?= e($app->isActive() ? 'Désactiver' : 'Activer') ?>">
                                        <i class="bi <?= $app->isActive() ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                    </button>
                                </form>
                                <form method="post" action="<?= e($router->url('admin.applications.delete', ['id' => $app->getApplicationId()])) ?>" class="d-inline" data-confirm="Supprimer définitivement l'application « <?= e($app->getApplicationName()) ?> » ?">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Supprimer">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

