<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\ApplicationService;
use App\Services\LdapService;
use App\Services\TicketService;
use InvalidArgumentException;
use Throwable;

/**
 * Contrôleur de l'interface d'administration (accessible uniquement aux administrateurs en mode online AD).
 */
class AdminController extends BaseController
{
    public function dashboard(Request $request, array $params = []): Response
    {
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);
        /** @var TicketService $ticketService */
        $ticketService = $this->container->get(TicketService::class);
        /** @var LdapService $ldapService */
        $ldapService = $this->container->get(LdapService::class);

        $allApps = $appService->getAll();
        $activeApps = array_filter($allApps, static fn($a): bool => $a->isActive());
        $categories = $appService->getCategories();
        $stats = $this->logger()->computeStatistics(7);
        $adStatus = $ldapService->checkAvailability();
        $recentLogs = $this->logger()->readLogs(null, null, null, 10);

        return Response::html($this->view()->render('admin/dashboard', [
            'title' => $this->lang()->get('admin.dashboard'),
            'activeTab' => 'dashboard',
            'totalApps' => count($allApps),
            'activeAppsCount' => count($activeApps),
            'categoriesCount' => count($categories),
            'activeTicketsCount' => $ticketService->countActiveTickets(),
            'stats' => $stats,
            'adStatus' => $adStatus,
            'recentLogs' => $recentLogs,
        ], 'admin'));
    }

    public function applications(Request $request, array $params = []): Response
    {
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);

        $flashSuccess = $this->session()->consumeFlash('admin_success');
        $flashError = $this->session()->consumeFlash('admin_error');
        $newSecret = $this->session()->consumeFlash('admin_new_secret');
        $newSecretApp = $this->session()->consumeFlash('admin_new_secret_app');

        return Response::html($this->view()->render('admin/applications', [
            'title' => $this->lang()->get('admin.applications'),
            'activeTab' => 'applications',
            'applications' => $appService->getAll(),
            'categories' => $appService->getCategories(),
            'flashSuccess' => $flashSuccess,
            'flashError' => $flashError,
            'newSecret' => $newSecret,
            'newSecretApp' => $newSecretApp,
        ], 'admin'));
    }

    public function createApplicationForm(Request $request, array $params = []): Response
    {
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);

        return Response::html($this->view()->render('admin/application_form', [
            'title' => 'Ajouter une application',
            'activeTab' => 'applications',
            'mode' => 'create',
            'application' => null,
            'categories' => $appService->getCategories(),
            'defaultValidateUrl' => $this->url()->full('/api/sso/validate'),
            'error' => null,
            'formData' => [],
        ], 'admin'));
    }

    public function storeApplication(Request $request, array $params = []): Response
    {
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);
        $post = $request->allPost();

        try {
            $result = $appService->create($post);
            $app = $result['application'];
            $this->session()->setFlash('admin_success', "Application « {$app->getApplicationName()} » créée avec succès.");
            $this->session()->setFlash('admin_new_secret', $result['plain_secret']);
            $this->session()->setFlash('admin_new_secret_app', $app->getApplicationId() . ' (client_id : ' . $app->getClientId() . ')');

            return Response::redirect($this->router()->url('admin.applications'));
        } catch (Throwable $ex) {
            return Response::html($this->view()->render('admin/application_form', [
                'title' => 'Ajouter une application',
                'activeTab' => 'applications',
                'mode' => 'create',
                'application' => null,
                'categories' => $appService->getCategories(),
                'defaultValidateUrl' => $this->url()->full('/api/sso/validate'),
                'error' => $ex->getMessage(),
                'formData' => $post,
            ], 'admin'), 422);
        }
    }

    public function editApplicationForm(Request $request, array $params = []): Response
    {
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);
        $app = $appService->findById((string) ($params['id'] ?? ''));

        if ($app === null) {
            $this->session()->setFlash('admin_error', 'Application introuvable.');
            return Response::redirect($this->router()->url('admin.applications'));
        }

        return Response::html($this->view()->render('admin/application_form', [
            'title' => 'Modifier l\'application',
            'activeTab' => 'applications',
            'mode' => 'edit',
            'application' => $app,
            'categories' => $appService->getCategories(),
            'defaultValidateUrl' => $this->url()->full('/api/sso/validate'),
            'error' => null,
            'formData' => $app->toSafeArray(),
        ], 'admin'));
    }

    public function updateApplication(Request $request, array $params = []): Response
    {
        $appId = (string) ($params['id'] ?? '');
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);
        $app = $appService->findById($appId);

        if ($app === null) {
            $this->session()->setFlash('admin_error', 'Application introuvable.');
            return Response::redirect($this->router()->url('admin.applications'));
        }

        $post = $request->allPost();
        $rotateSecret = !empty($post['rotate_secret']);

        try {
            $result = $appService->update($appId, $post, $rotateSecret);
            $updated = $result['application'];
            $this->session()->setFlash('admin_success', "Application « {$updated->getApplicationName()} » mise à jour.");
            if ($result['plain_secret'] !== null) {
                $this->session()->setFlash('admin_new_secret', $result['plain_secret']);
                $this->session()->setFlash('admin_new_secret_app', $updated->getApplicationId() . ' (nouveau secret généré)');
            }
            return Response::redirect($this->router()->url('admin.applications'));
        } catch (Throwable $ex) {
            return Response::html($this->view()->render('admin/application_form', [
                'title' => 'Modifier l\'application',
                'activeTab' => 'applications',
                'mode' => 'edit',
                'application' => $app,
                'categories' => $appService->getCategories(),
                'defaultValidateUrl' => $this->url()->full('/api/sso/validate'),
                'error' => $ex->getMessage(),
                'formData' => $post,
            ], 'admin'), 422);
        }
    }

    public function toggleApplicationStatus(Request $request, array $params = []): Response
    {
        $appId = (string) ($params['id'] ?? '');
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);

        try {
            $app = $appService->toggleStatus($appId);
            $label = $app->isActive() ? 'activée' : 'désactivée';
            $this->session()->setFlash('admin_success', "Application « {$app->getApplicationName()} » {$label}.");
        } catch (Throwable $ex) {
            $this->session()->setFlash('admin_error', $ex->getMessage());
        }

        return Response::redirect($this->router()->url('admin.applications'));
    }

    public function deleteApplication(Request $request, array $params = []): Response
    {
        $appId = (string) ($params['id'] ?? '');
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);

        try {
            $appService->delete($appId);
            $this->session()->setFlash('admin_success', "Application « {$appId} » supprimée.");
        } catch (Throwable $ex) {
            $this->session()->setFlash('admin_error', $ex->getMessage());
        }

        return Response::redirect($this->router()->url('admin.applications'));
    }

    public function categories(Request $request, array $params = []): Response
    {
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);

        $apps = $appService->getAll();
        $counts = [];
        foreach ($apps as $app) {
            $cat = $app->getCategory();
            $counts[$cat] = ($counts[$cat] ?? 0) + 1;
        }

        return Response::html($this->view()->render('admin/categories', [
            'title' => $this->lang()->get('admin.categories'),
            'activeTab' => 'categories',
            'categories' => $appService->getCategories(),
            'counts' => $counts,
            'flashSuccess' => $this->session()->consumeFlash('admin_success'),
            'flashError' => $this->session()->consumeFlash('admin_error'),
        ], 'admin'));
    }

    public function storeCategory(Request $request, array $params = []): Response
    {
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);

        try {
            $appService->addCategory((string) ($request->post('name') ?? ''));
            $this->session()->setFlash('admin_success', 'Catégorie ajoutée.');
        } catch (InvalidArgumentException $ex) {
            $this->session()->setFlash('admin_error', $ex->getMessage());
        }

        return Response::redirect($this->router()->url('admin.categories'));
    }

    public function renameCategory(Request $request, array $params = []): Response
    {
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);

        try {
            $appService->renameCategory(
                (string) ($request->post('old_name') ?? ''),
                (string) ($request->post('new_name') ?? '')
            );
            $this->session()->setFlash('admin_success', 'Catégorie renommée.');
        } catch (InvalidArgumentException $ex) {
            $this->session()->setFlash('admin_error', $ex->getMessage());
        }

        return Response::redirect($this->router()->url('admin.categories'));
    }

    public function deleteCategory(Request $request, array $params = []): Response
    {
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);

        try {
            $appService->deleteCategory((string) ($request->post('name') ?? ''));
            $this->session()->setFlash('admin_success', 'Catégorie supprimée.');
        } catch (InvalidArgumentException $ex) {
            $this->session()->setFlash('admin_error', $ex->getMessage());
        }

        return Response::redirect($this->router()->url('admin.categories'));
    }

    public function logs(Request $request, array $params = []): Response
    {
        $availableDates = $this->logger()->getAvailableDates();
        $selectedDate = $request->query('date') ?? ($availableDates[0] ?? date('Y-m-d'));
        $selectedLevel = $request->query('level') ?? '';
        $search = $request->query('q') ?? '';

        $entries = $this->logger()->readLogs($selectedDate, $selectedLevel, $search, 250);

        return Response::html($this->view()->render('admin/logs', [
            'title' => $this->lang()->get('admin.logs'),
            'activeTab' => 'logs',
            'availableDates' => $availableDates,
            'selectedDate' => $selectedDate,
            'selectedLevel' => $selectedLevel,
            'search' => $search,
            'entries' => $entries,
        ], 'admin'));
    }

    public function statistics(Request $request, array $params = []): Response
    {
        $days = (int) ($request->query('days') ?? 7);
        if (!in_array($days, [7, 14, 30], true)) {
            $days = 7;
        }

        $stats = $this->logger()->computeStatistics($days);

        return Response::html($this->view()->render('admin/statistics', [
            'title' => $this->lang()->get('admin.stats'),
            'activeTab' => 'statistics',
            'days' => $days,
            'stats' => $stats,
        ], 'admin'));
    }

    public function adStatus(Request $request, array $params = []): Response
    {
        /** @var LdapService $ldapService */
        $ldapService = $this->container->get(LdapService::class);

        $adStatus = $ldapService->checkAvailability();
        $summary = $this->config()->getSafeAdminSummary();

        return Response::html($this->view()->render('admin/ad_status', [
            'title' => $this->lang()->get('admin.ad_status'),
            'activeTab' => 'ad_status',
            'adStatus' => $adStatus,
            'ldapSummary' => $summary['ldap'],
        ], 'admin'));
    }

    public function configInfo(Request $request, array $params = []): Response
    {
        $summary = $this->config()->getSafeAdminSummary();

        return Response::html($this->view()->render('admin/config', [
            'title' => $this->lang()->get('admin.config'),
            'activeTab' => 'config',
            'summary' => $summary,
        ], 'admin'));
    }
}

