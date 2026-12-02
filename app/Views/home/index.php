<?php
/** @var array<string, array<int, \App\Models\Application>> $groupedApps */
/** @var array $user */
/** @var string|null $offlineNotice */
/** @var string|null $errorNotice */
/** @var bool $ssoGlobalEnabled */
/** @var \App\Core\Router $router */
/** @var \App\Services\UrlService $url */
/** @var \App\Services\LangService $lang */

$isOnline = ($user['auth_mode'] ?? '') === 'online';
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1"><?= e($lang->get('home.title')) ?></h1>
        <p class="text-muted mb-0">
            <?= e($lang->get('home.welcome', ['name' => $user['display_name'] ?: $user['username']])) ?>
            <span class="mx-2">·</span>
            <span class="small"><?= e($lang->get('home.connected_at')) ?> <?= e(date('d/m/Y à H:i', (int) $user['login_at'])) ?></span>
        </p>
    </div>

    <div class="input-group w-auto">
        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
        <input type="search" id="appSearchInput" class="form-control" placeholder="<?= e($lang->get('home.search_placeholder')) ?>">
    </div>
</div>

<?php if (!$isOnline): ?>
    <div class="alert alert-warning border-warning d-flex align-items-start gap-3 shadow-sm mb-4" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-4 mt-1"></i>
        <div>
            <div class="fw-bold"><?= e($offlineNotice ?? 'Mode déconnecté actif') ?></div>
            <div class="small mt-1"><?= e($lang->get('mode.offline.banner')) ?></div>
        </div>
    </div>
<?php endif; ?>

<?php if ($errorNotice !== null && $errorNotice !== ''): ?>
    <div class="alert alert-danger d-flex align-items-center gap-2 mb-4" role="alert">
        <i class="bi bi-x-circle-fill"></i>
        <div><?= e($errorNotice) ?></div>
    </div>
<?php endif; ?>

<?php if (empty($groupedApps)): ?>
    <div class="card border-0 shadow-sm p-5 text-center text-muted">
        <i class="bi bi-grid fs-1 mb-2"></i>
        <p class="mb-0"><?= e($lang->get('home.no_apps')) ?></p>
    </div>
<?php else: ?>
    <div class="d-flex flex-wrap gap-2 mb-4">
        <button type="button" class="btn btn-sm btn-portal" data-category-filter="ALL">Toutes</button>
        <?php foreach (array_keys($groupedApps) as $categoryName): ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-category-filter="<?= e($categoryName) ?>">
                <?= e($categoryName) ?>
            </button>
        <?php endforeach; ?>
    </div>

    <div id="emptySearchNotice" class="alert alert-info d-none">
        Aucune application ne correspond à votre recherche.
    </div>

    <?php foreach ($groupedApps as $categoryName => $apps): ?>
        <section class="mb-5" data-category-section="<?= e($categoryName) ?>">
            <h2 class="h5 fw-bold category-heading mb-3"><?= e($categoryName) ?></h2>
            <div class="row g-3 g-md-4">
                <?php foreach ($apps as $app): ?>
                    <?php
                        $useSso = $isOnline && $ssoGlobalEnabled && $app->isSsoEnabled();
                        $launchUrl = $router->url('sso.launch', ['id' => $app->getApplicationId()]);
                        $initial = strtoupper(substr($app->getApplicationName(), 0, 2));
                        $searchBlob = $app->getApplicationName() . ' ' . $app->getDescription() . ' ' . $app->getCategory() . ' ' . $app->getBaseUrl();
                    ?>
                    <div class="col-12 col-md-6 col-xl-4" data-app-card data-search-text="<?= e($searchBlob) ?>">
                        <div class="card app-card h-100">
                            <div class="card-body d-flex flex-column">
                                <div class="d-flex align-items-start gap-3 mb-3">
                                    <div class="app-icon-box">
                                        <?php if ($app->getLogo() !== ''): ?>
                                            <img src="<?= e($url->asset('img/' . ltrim($app->getLogo(), '/'))) ?>" alt="<?= e($app->getApplicationName()) ?>" class="app-icon-img">
                                        <?php else: ?>
                                            <span><?= e($initial) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex-grow-1 min-w-0">
                                        <h3 class="h6 fw-bold mb-1 text-truncate"><?= e($app->getApplicationName()) ?></h3>
                                        <span class="badge bg-light text-secondary border"><?= e($app->getCategory()) ?></span>
                                        <?php if ($useSso): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle ms-1">SSO</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1">Login local</span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <p class="card-text text-muted small flex-grow-1 mb-3">
                                    <?= e($app->getDescription()) ?>
                                </p>

                                <div class="small text-muted text-truncate mb-3" title="<?= e($app->getBaseUrl()) ?>">
                                    <i class="bi bi-link-45deg me-1"></i><?= e($app->getBaseUrl()) ?>
                                </div>

                                <a href="<?= e($launchUrl) ?>" class="btn <?= $useSso ? 'btn-portal' : 'btn-outline-warning text-dark' ?> w-100 fw-semibold">
                                    <i class="bi <?= $useSso ? 'bi-box-arrow-in-right' : 'bi-key' ?> me-1"></i>
                                    <?= e($useSso ? $lang->get('home.access_sso') : $lang->get('home.access_local')) ?>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
<?php endif; ?>

