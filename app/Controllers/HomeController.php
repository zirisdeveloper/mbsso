<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\ApplicationService;

/**
 * Contrôleur de la page d'accueil HOME affichant les applications regroupées par catégorie.
 */
class HomeController extends BaseController
{
    public function index(Request $request, array $params = []): Response
    {
        /** @var ApplicationService $appService */
        $appService = $this->container->get(ApplicationService::class);

        $user = $this->session()->getUser();
        $username = (string) ($user['username'] ?? '');
        $groupedApps = $appService->getActiveGroupedByCategory($username);
        $offlineNotice = $this->session()->consumeFlash('offline_notice');
        $errorNotice = $this->session()->consumeFlash('error');

        return Response::html($this->view()->render('home/index', [
            'title' => $this->lang()->get('home.title'),
            'groupedApps' => $groupedApps,
            'user' => $user,
            'offlineNotice' => $offlineNotice,
            'errorNotice' => $errorNotice,
            'ssoGlobalEnabled' => $this->config()->isSsoEnabled(),
        ], 'main'));
    }
}

