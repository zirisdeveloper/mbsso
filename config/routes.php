<?php
declare(strict_types=1);

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\HomeController;
use App\Controllers\SsoController;
use App\Core\Router;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;

/**
 * Définition centralisée des routes de l'application (toutes préfixées dynamiquement par base_path).
 */
return static function (Router $router): void {
    // Racine et authentification
    $router->get('/', [AuthController::class, 'index'], [], 'root');
    $router->get('/login', [AuthController::class, 'showLogin'], [], 'auth.login');
    $router->post('/login', [AuthController::class, 'login'], [CsrfMiddleware::class], 'auth.login.post');
    $router->post('/logout', [AuthController::class, 'logout'], [AuthMiddleware::class, CsrfMiddleware::class], 'auth.logout');

    // Portail HOME
    $router->get('/home', [HomeController::class, 'index'], [AuthMiddleware::class], 'home.index');

    // SSO : lancement applicatif et validation serveur-à-serveur
    $router->get('/sso/launch/{id}', [SsoController::class, 'launch'], [AuthMiddleware::class], 'sso.launch');
    $router->post('/api/sso/validate', [SsoController::class, 'validate'], [], 'api.sso.validate');

    // Administration (online + admin uniquement)
    $adminRead = [AuthMiddleware::class, AdminMiddleware::class];
    $adminWrite = [AuthMiddleware::class, AdminMiddleware::class, CsrfMiddleware::class];

    $router->get('/admin', [AdminController::class, 'dashboard'], $adminRead, 'admin.dashboard');
    $router->get('/admin/applications', [AdminController::class, 'applications'], $adminRead, 'admin.applications');
    $router->get('/admin/applications/create', [AdminController::class, 'createApplicationForm'], $adminRead, 'admin.applications.create');
    $router->post('/admin/applications/store', [AdminController::class, 'storeApplication'], $adminWrite, 'admin.applications.store');
    $router->get('/admin/applications/{id}/edit', [AdminController::class, 'editApplicationForm'], $adminRead, 'admin.applications.edit');
    $router->post('/admin/applications/{id}/update', [AdminController::class, 'updateApplication'], $adminWrite, 'admin.applications.update');
    $router->post('/admin/applications/{id}/toggle', [AdminController::class, 'toggleApplicationStatus'], $adminWrite, 'admin.applications.toggle');
    $router->post('/admin/applications/{id}/delete', [AdminController::class, 'deleteApplication'], $adminWrite, 'admin.applications.delete');

    $router->get('/admin/categories', [AdminController::class, 'categories'], $adminRead, 'admin.categories');
    $router->post('/admin/categories/store', [AdminController::class, 'storeCategory'], $adminWrite, 'admin.categories.store');
    $router->post('/admin/categories/rename', [AdminController::class, 'renameCategory'], $adminWrite, 'admin.categories.rename');
    $router->post('/admin/categories/delete', [AdminController::class, 'deleteCategory'], $adminWrite, 'admin.categories.delete');

    $router->get('/admin/logs', [AdminController::class, 'logs'], $adminRead, 'admin.logs');
    $router->get('/admin/statistics', [AdminController::class, 'statistics'], $adminRead, 'admin.statistics');
    $router->get('/admin/ad-status', [AdminController::class, 'adStatus'], $adminRead, 'admin.ad_status');
    $router->get('/admin/config', [AdminController::class, 'configInfo'], $adminRead, 'admin.config');
};

