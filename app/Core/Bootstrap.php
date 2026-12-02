<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\ApplicationService;
use App\Services\AuthService;
use App\Services\ConfigService;
use App\Services\CsrfService;
use App\Services\LangService;
use App\Services\LdapClientInterface;
use App\Services\LdapService;
use App\Services\LoggerService;
use App\Services\NativeLdapClient;
use App\Services\RateLimitService;
use App\Services\SessionService;
use App\Services\SsoService;
use App\Services\TicketService;
use App\Services\UrlService;

/**
 * Initialise le conteneur de services et le routeur applicatif.
 */
class Bootstrap
{
    public static function createContainer(?string $configPath = null, ?LdapClientInterface $ldapClient = null): Container
    {
        $rootDir = dirname(__DIR__, 2);
        $container = new Container();

        $container->set(ConfigService::class, static fn(): ConfigService => new ConfigService($configPath));

        $container->set(UrlService::class, static fn(Container $c): UrlService => new UrlService(
            $c->get(ConfigService::class)
        ));

        $container->set(LoggerService::class, static fn(Container $c): LoggerService => new LoggerService(
            $c->get(ConfigService::class)
        ));

        $container->set(LangService::class, static fn(Container $c): LangService => new LangService(
            $c->get(ConfigService::class)
        ));

        $container->set(SessionService::class, static fn(Container $c): SessionService => new SessionService(
            $c->get(ConfigService::class),
            $c->get(LoggerService::class)
        ));

        $container->set(CsrfService::class, static fn(Container $c): CsrfService => new CsrfService(
            $c->get(SessionService::class),
            $c->get(ConfigService::class)
        ));

        $container->set(RateLimitService::class, static fn(Container $c): RateLimitService => new RateLimitService(
            $c->get(ConfigService::class)
        ));

        $container->set(LdapClientInterface::class, static fn(): LdapClientInterface => $ldapClient ?? new NativeLdapClient());

        $container->set(LdapService::class, static fn(Container $c): LdapService => new LdapService(
            $c->get(ConfigService::class),
            $c->get(LoggerService::class),
            $c->get(LdapClientInterface::class)
        ));

        $container->set(AuthService::class, static fn(Container $c): AuthService => new AuthService(
            $c->get(ConfigService::class),
            $c->get(LdapService::class),
            $c->get(SessionService::class),
            $c->get(RateLimitService::class),
            $c->get(LoggerService::class),
            $c->get(LangService::class)
        ));

        $container->set(ApplicationService::class, static fn(Container $c): ApplicationService => new ApplicationService(
            $c->get(ConfigService::class),
            $c->get(UrlService::class),
            $c->get(LoggerService::class)
        ));

        $container->set(TicketService::class, static fn(Container $c): TicketService => new TicketService(
            $c->get(ConfigService::class),
            $c->get(LoggerService::class)
        ));

        $container->set(SsoService::class, static fn(Container $c): SsoService => new SsoService(
            $c->get(ConfigService::class),
            $c->get(SessionService::class),
            $c->get(TicketService::class),
            $c->get(ApplicationService::class),
            $c->get(UrlService::class),
            $c->get(LoggerService::class)
        ));

        $container->set(View::class, static fn(Container $c): View => new View(
            $rootDir . '/app/Views',
            $c
        ));

        $container->set(Router::class, static function (Container $c) use ($rootDir): Router {
            $router = new Router($c, $c->get(UrlService::class));
            $registerRoutes = require $rootDir . '/config/routes.php';
            $registerRoutes($router);
            return $router;
        });

        return $container;
    }
}

