<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Container;
use App\Core\Router;
use App\Core\View;
use App\Services\ConfigService;
use App\Services\LangService;
use App\Services\LoggerService;
use App\Services\SessionService;
use App\Services\UrlService;

/**
 * Contrôleur de base fournissant l'accès aux services centraux.
 */
abstract class BaseController
{
    protected Container $container;

    public function __construct(Container $container)
    {
        $this->container = $container;
    }

    protected function view(): View
    {
        return $this->container->get(View::class);
    }

    protected function router(): Router
    {
        return $this->container->get(Router::class);
    }

    protected function url(): UrlService
    {
        return $this->container->get(UrlService::class);
    }

    protected function session(): SessionService
    {
        return $this->container->get(SessionService::class);
    }

    protected function config(): ConfigService
    {
        return $this->container->get(ConfigService::class);
    }

    protected function logger(): LoggerService
    {
        return $this->container->get(LoggerService::class);
    }

    protected function lang(): LangService
    {
        return $this->container->get(LangService::class);
    }
}

