<?php
/** @var string $mode */
/** @var \App\Models\Application|null $application */
/** @var array<int, string> $categories */
/** @var string $defaultValidateUrl */
/** @var string|null $error */
/** @var array $formData */
/** @var string $csrfToken */
/** @var \App\Core\Router $router */

$isEdit = $mode === 'edit' && $application !== null;
$actionUrl = $isEdit
    ? $router->url('admin.applications.update', ['id' => $application->getApplicationId()])
    : $router->url('admin.applications.store');

$val = static function (string $key, string $default = '') use ($formData): string {
    return (string) ($formData[$key] ?? $default);
};
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 fw-bold mb-0"><?= e($isEdit ? 'Modifier l\'application' : 'Ajouter une application') ?></h1>
    <a href="<?= e($router->url('admin.applications')) ?>" class="btn btn-outline-secondary btn-sm">Retour à la liste</a>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="card border-0 shadow-sm p-4">
    <form method="post" action="<?= e($actionUrl) ?>">
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label fw-semibold" for="application_id">Identifiant technique (application_id)</label>
                <input type="text" class="form-control" id="application_id" name="application_id" value="<?= e($val('application_id')) ?>" <?= $isEdit ? 'readonly' : 'required' ?> placeholder="ex: alpha">
                <div class="form-text">Lettres minuscules, chiffres, tirets ou underscores uniquement.</div>
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold" for="application_name">Nom de l'application</label>
                <input type="text" class="form-control" id="application_name" name="application_name" value="<?= e($val('application_name')) ?>" required placeholder="ex: ALPHA ERP">
            </div>

            <div class="col-12">
                <label class="form-label fw-semibold" for="description">Description</label>
                <input type="text" class="form-control" id="description" name="description" value="<?= e($val('description')) ?>" placeholder="Description courte affichée sur la carte du portail">
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold" for="base_url">URL de base (HTTPS)</label>
                <input type="url" class="form-control" id="base_url" name="base_url" value="<?= e($val('base_url')) ?>" required placeholder="https://alpha.entreprise.dz">
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold" for="login_url">URL de connexion / callback SSO (HTTPS)</label>
                <input type="url" class="form-control" id="login_url" name="login_url" value="<?= e($val('login_url')) ?>" required placeholder="https://alpha.entreprise.dz/login.php">
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold" for="sso_validate_url">URL de validation SSO</label>
                <input type="url" class="form-control" id="sso_validate_url" name="sso_validate_url" value="<?= e($val('sso_validate_url', $defaultValidateUrl)) ?>">
            </div>

            <div class="col-md-6">
                <label class="form-label fw-semibold" for="client_id">Client ID</label>
                <input type="text" class="form-control" id="client_id" name="client_id" value="<?= e($val('client_id')) ?>" placeholder="Généré automatiquement si vide">
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold" for="category">Catégorie</label>
                <input type="text" class="form-control" id="category" name="category" list="categoryOptions" value="<?= e($val('category', $categories[0] ?? 'AUTRES APPLICATIONS')) ?>" required>
                <datalist id="categoryOptions">
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat) ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold" for="logo">Logo (chemin relatif dans assets/img/)</label>
                <input type="text" class="form-control" id="logo" name="logo" value="<?= e($val('logo')) ?>" placeholder="ex: apps/alpha.svg (optionnel)">
            </div>

            <div class="col-md-4">
                <label class="form-label fw-semibold" for="status">Statut</label>
                <select class="form-select" id="status" name="status">
                    <option value="active" <?= $val('status', 'active') === 'active' ? 'selected' : '' ?>>Active (visible dans HOME)</option>
                    <option value="inactive" <?= $val('status') === 'inactive' ? 'selected' : '' ?>>Inactive (masquée)</option>
                </select>
            </div>

            <div class="col-12">
                <label class="form-label fw-semibold" for="users_filter">Utilisateurs autorisés (users_filter)</label>
                <input type="text" class="form-control" id="users_filter" name="users_filter" value="<?= e($val('users_filter')) ?>" placeholder="ex: user1,user3 (laisser vide pour autoriser tous les utilisateurs)">
                <div class="form-text">Saisissez les identifiants séparés par des virgules. Si ce champ est vide, l'application est visible par tous les utilisateurs.</div>
            </div>

            <div class="col-12">
                <?php
                    $rawMap = $formData['session_mapping'] ?? [];
                    $mapText = is_string($rawMap)
                        ? $rawMap
                        : (empty($rawMap) ? '' : (string) json_encode($rawMap, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                ?>
                <label class="form-label fw-semibold" for="session_mapping">Variables de session SSO (session_mapping JSON)</label>
                <textarea class="form-control font-monospace" id="session_mapping" name="session_mapping" rows="3" placeholder='{"admin_user": "{username}"}'><?= e($mapText) ?></textarea>
                <div class="form-text">Variables retournées à l'application après validation du ticket. Placeholders disponibles : <code>{username}</code>, <code>{display_name}</code>, <code>{email}</code>, <code>{application_id}</code>.</div>
            </div>

            <div class="col-12">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="sso_enabled" name="sso_enabled" value="1" <?= !isset($formData['sso_enabled']) || !empty($formData['sso_enabled']) ? 'checked' : '' ?>>
                    <label class="form-check-label fw-semibold" for="sso_enabled">Activer le SSO pour cette application (en mode connecté AD)</label>
                </div>
            </div>

            <?php if ($isEdit): ?>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="rotate_secret" name="rotate_secret" value="1">
                        <label class="form-check-label text-danger fw-semibold" for="rotate_secret">Régénérer un nouveau secret client (invalidera l'ancien secret)</label>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-portal fw-semibold">
                <i class="bi bi-check2-circle me-1"></i><?= e($isEdit ? 'Enregistrer les modifications' : 'Créer l\'application') ?>
            </button>
            <a href="<?= e($router->url('admin.applications')) ?>" class="btn btn-light border">Annuler</a>
        </div>
    </form>
</div>

