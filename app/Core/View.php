<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\ConfigService;
use App\Services\CsrfService;
use App\Services\LangService;
use App\Services\SessionService;
use App\Services\UrlService;
use RuntimeException;

/**
 * Moteur de rendu des vues PHP avec séparation stricte présentation/logique.
 */
class View
{
    private string $viewsPath;
    private Container $container;

    public function __construct(string $viewsPath, Container $container)
    {
        $this->viewsPath = rtrim($viewsPath, DIRECTORY_SEPARATOR . '/');
        $this->container = $container;
    }

    /**
     * Rend une vue encapsulée dans un layout (ou sans layout si null).
     */
    public function render(string $template, array $data = [], ?string $layout = 'main'): string
    {
        $safeTemplate = str_replace(['..', "\0"], '', $template);
        $templateFile = $this->viewsPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $safeTemplate) . '.php';

        if (!is_file($templateFile)) {
            throw new RuntimeException("Vue introuvable : {$safeTemplate}");
        }

        /** @var ConfigService $config */
        $config = $this->container->get(ConfigService::class);
        /** @var UrlService $url */
        $url = $this->container->get(UrlService::class);
        /** @var Router $router */
        $router = $this->container->get(Router::class);
        /** @var LangService $lang */
        $lang = $this->container->get(LangService::class);
        /** @var SessionService $session */
        $session = $this->container->get(SessionService::class);
        /** @var CsrfService $csrf */
        $csrf = $this->container->get(CsrfService::class);

        $shared = [
            'appName' => $config->getAppName(),
            'appDescription' => $config->getAppDescription(),
            'appVersion' => $config->getAppVersion(),
            'footerText' => $config->getFooterText(),
            'logoUrl' => $url->asset('img/logo.svg'),
            'url' => $url,
            'router' => $router,
            'lang' => $lang,
            'session' => $session,
            'csrfToken' => $csrf->getToken(),
            'currentUser' => $session->getUser(),
            'authMode' => $session->getAuthMode(),
            'isAdmin' => $session->isAdmin(),
        ];

        $vars = array_merge($shared, $data);

        $content = $this->renderFile($templateFile, $vars);

        if ($layout === null) {
            return $content;
        }

        $safeLayout = str_replace(['..', "\0"], '', $layout);
        $layoutFile = $this->viewsPath . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . $safeLayout . '.php';
        if (!is_file($layoutFile)) {
            throw new RuntimeException("Layout introuvable : {$safeLayout}");
        }

        $vars['content'] = $content;
        return $this->renderFile($layoutFile, $vars);
    }

    private function renderFile(string $filePath, array $vars): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        try {
            include $filePath;
            return (string) ob_get_clean();
        } catch (\Throwable $ex) {
            ob_end_clean();
            throw $ex;
        }
    }
}

