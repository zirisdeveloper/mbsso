<?php
/** @var array<int, string> $categories */
/** @var array<string, int> $counts */
/** @var string|null $flashSuccess */
/** @var string|null $flashError */
/** @var string $csrfToken */
/** @var \App\Core\Router $router */
?>
<h1 class="h3 fw-bold mb-4">Gestion des catégories</h1>

<?php if ($flashSuccess !== null): ?>
    <div class="alert alert-success"><?= e($flashSuccess) ?></div>
<?php endif; ?>
<?php if ($flashError !== null): ?>
    <div class="alert alert-danger"><?= e($flashError) ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm p-4">
            <h2 class="h6 fw-bold mb-3">Ajouter une catégorie</h2>
            <form method="post" action="<?= e($router->url('admin.categories.store')) ?>">
                <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                <div class="input-group">
                    <input type="text" name="name" class="form-control" placeholder="Ex. : REPORTING" required maxlength="60">
                    <button type="submit" class="btn btn-portal">Ajouter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Catégorie</th>
                            <th>Applications</th>
                            <th>Renommer</th>
                            <th class="text-end">Supprimer</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                            <?php $count = $counts[$cat] ?? 0; ?>
                            <tr>
                                <td class="fw-semibold"><?= e($cat) ?></td>
                                <td><span class="badge bg-secondary"><?= e((string) $count) ?></span></td>
                                <td>
                                    <form method="post" action="<?= e($router->url('admin.categories.rename')) ?>" class="d-flex gap-1">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="old_name" value="<?= e($cat) ?>">
                                        <input type="text" name="new_name" class="form-control form-control-sm" placeholder="Nouveau nom" required>
                                        <button type="submit" class="btn btn-outline-primary btn-sm">OK</button>
                                    </form>
                                </td>
                                <td class="text-end">
                                    <form method="post" action="<?= e($router->url('admin.categories.delete')) ?>" class="d-inline" data-confirm="Supprimer la catégorie « <?= e($cat) ?> » ?">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="name" value="<?= e($cat) ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" <?= $count > 0 ? 'disabled title="Catégorie non vide"' : '' ?>>
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

