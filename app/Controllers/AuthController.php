<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

/**
 * Contrôleur gérant la page de connexion (modes online AD et offline), la redirection et la déconnexion.
 */
class AuthController extends BaseController
{
    public function index(Request $request, array $params = []): Response
    {
        if ($this->session()->isAuthenticated()) {
            return Response::redirect($this->router()->url('home.index'));
        }
        return Response::redirect($this->router()->url('auth.login'));
    }

    public function showLogin(Request $request, array $params = []): Response
    {
        if ($this->session()->isAuthenticated()) {
            return Response::redirect($this->router()->url('home.index'));
        }

        $infoMessage = null;
        $errorMessage = null;

        if ($this->session()->consumeFlash('expired') !== null) {
            $errorMessage = $this->lang()->get('auth.session_expired');
        }
        $logoutMsg = $this->session()->consumeFlash('logout');
        if ($logoutMsg !== null) {
            $infoMessage = $logoutMsg;
        }

        return Response::html($this->view()->render('auth/login', [
            'title' => $this->lang()->get('auth.title'),
            'error' => $errorMessage,
            'info' => $infoMessage,
            'username' => '',
        ], 'auth'));
    }

    public function login(Request $request, array $params = []): Response
    {
        $username = (string) ($request->post('username') ?? '');
        $password = (string) ($request->post('password') ?? '');

        /** @var AuthService $authService */
        $authService = $this->container->get(AuthService::class);
        $result = $authService->attemptLogin($username, $password, $request->getClientIp());

        if ($result['outcome'] === 'online') {
            return Response::redirect($this->router()->url('home.index'));
        }

        if ($result['outcome'] === 'offline') {
            $this->session()->setFlash('offline_notice', $result['message']);
            return Response::html($this->view()->render('auth/offline_redirect', [
                'title' => 'Mode déconnecté activé',
                'notice' => $result['message'],
                'homeUrl' => $this->router()->url('home.index'),
            ], 'auth'));
        }

        return Response::html($this->view()->render('auth/login', [
            'title' => $this->lang()->get('auth.title'),
            'error' => $result['message'],
            'info' => null,
            'username' => trim($username),
        ], 'auth'), 401);
    }

    public function logout(Request $request, array $params = []): Response
    {
        /** @var AuthService $authService */
        $authService = $this->container->get(AuthService::class);
        $authService->logout($request->getClientIp());

        $this->session()->start();
        $this->session()->setFlash('logout', $this->lang()->get('auth.logout_success'));

        return Response::redirect($this->router()->url('auth.login'));
    }
}

