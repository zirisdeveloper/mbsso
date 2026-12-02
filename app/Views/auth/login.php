<?php
/** @var string $appName */
/** @var string $appDescription */
/** @var string $logoUrl */
/** @var string $csrfToken */
/** @var string|null $error */
/** @var string|null $info */
/** @var string $username */
/** @var \App\Core\Router $router */
/** @var \App\Services\LangService $lang */
?>
<div class="card auth-card p-4 p-sm-5">
    <div class="text-center mb-4">
        <img src="<?= e($logoUrl) ?>" alt="<?= e($appName) ?>" class="auth-logo mb-3">
        <h1 class="h3 fw-bold text-dark mb-1"><?= e($appName) ?></h1>
        <p class="text-muted small mb-0"><?= e($appDescription) ?></p>
    </div>

    <?php if ($error !== null && $error !== ''): ?>
        <div class="alert alert-danger d-flex align-items-start gap-2" role="alert">
            <i class="bi bi-exclamation-octagon-fill mt-1"></i>
            <div><?= e($error) ?></div>
        </div>
    <?php endif; ?>

    <?php if ($info !== null && $info !== ''): ?>
        <div class="alert alert-success d-flex align-items-start gap-2" role="alert">
            <i class="bi bi-check-circle-fill mt-1"></i>
            <div><?= e($info) ?></div>
        </div>
    <?php endif; ?>

    <form id="loginForm" method="post" action="<?= e($router->url('auth.login.post')) ?>" novalidate>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">

        <div class="mb-3">
            <label for="username" class="form-label fw-semibold"><?= e($lang->get('auth.username')) ?></label>
            <div class="input-group">
                <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
                <input
                    type="text"
                    class="form-control"
                    id="username"
                    name="username"
                    value="<?= e($username) ?>"
                    placeholder="<?= e($lang->get('auth.username_placeholder')) ?>"
                    autocomplete="username"
                    required
                    autofocus
                >
            </div>
        </div>

        <div class="mb-4">
            <label for="password" class="form-label fw-semibold"><?= e($lang->get('auth.password')) ?></label>
            <div class="input-group">
                <span class="input-group-text bg-light"><i class="bi bi-lock"></i></span>
                <input
                    type="password"
                    class="form-control"
                    id="password"
                    name="password"
                    placeholder="<?= e($lang->get('auth.password_placeholder')) ?>"
                    autocomplete="current-password"
                    required
                >
                <button class="btn btn-outline-secondary" type="button" id="togglePasswordBtn" aria-label="Afficher le mot de passe">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
        </div>

        <button type="submit" id="loginSubmitBtn" class="btn btn-portal w-100 py-2 fw-semibold">
            <span id="loginSpinner" class="spinner-border spinner-border-sm me-2 d-none" role="status" aria-hidden="true"></span>
            <span id="loginBtnText" data-loading-text="<?= e($lang->get('auth.processing')) ?>"><?= e($lang->get('auth.submit')) ?></span>
        </button>
    </form>

    <div class="text-center mt-4 pt-3 border-top small text-muted">
        <i class="bi bi-shield-lock me-1"></i><?= e($lang->get('auth.subtitle')) ?>
    </div>
</div>

