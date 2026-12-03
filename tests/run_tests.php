<?php
declare(strict_types=1);

/**
 * Suite de tests fonctionnels et de sécurité pour MBSSO.
 * Exécution : php tests/run_tests.php
 */

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/MockLdapClient.php';

use App\Core\Bootstrap;
use App\Core\Request;
use App\Core\Router;
use App\Services\ApplicationService;
use App\Services\ConfigService;
use App\Services\CsrfService;
use App\Services\LoggerService;
use App\Services\SessionService;
use App\Services\TicketService;
use App\Services\UrlService;
use Tests\MockLdapClient;

$assertions = 0;
$failures = [];

function assertTrue(bool $condition, string $message): void
{
    global $assertions, $failures;
    $assertions++;
    if (!$condition) {
        $failures[] = $message;
        echo "  [FAIL] {$message}\n";
    } else {
        echo "  [OK]   {$message}\n";
    }
}

function assertEquals($expected, $actual, string $message): void
{
    assertTrue($expected === $actual, $message . ' (attendu: ' . var_export($expected, true) . ', obtenu: ' . var_export($actual, true) . ')');
}

function removeDir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            removeDir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

$tmpRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mbsso_test_' . bin2hex(random_bytes(5));
mkdir($tmpRoot . '/etc', 0755, true);
mkdir($tmpRoot . '/tickets', 0700, true);
mkdir($tmpRoot . '/logs', 0750, true);
mkdir($tmpRoot . '/storage/cache/ratelimit', 0750, true);

$mainConfigPath = $tmpRoot . '/etc/mbsso-config.env';
$ldapConfigPath = $tmpRoot . '/etc/ldap.conf';
$authConfigPath = $tmpRoot . '/etc/auth.env';
$appsConfigPath = $tmpRoot . '/etc/applications.json';

$writeConfigs = static function (string $appName = 'MBSSO', string $basePath = '/mbsso', int $ticketTtl = 30, int $offlineTimeout = 900) use (
    $mainConfigPath,
    $ldapConfigPath,
    $authConfigPath,
    $appsConfigPath,
    $tmpRoot
): void {
    file_put_contents($mainConfigPath, json_encode([
        'application' => [
            'name' => $appName,
            'description' => 'Portail centralisé d\'authentification',
            'version' => '1.0.0',
            'default_locale' => 'fr',
            'admin_users' => ['admin.sso'],
        ],
        'deployment' => [
            'base_path' => $basePath,
            'public_path' => $basePath . '/public',
            'base_url' => 'https://sso.entreprise.dz',
        ],
        'security' => [
            'session_timeout' => 1800,
            'offline_session_timeout' => $offlineTimeout,
            'cookie_secure' => false,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'csrf_enabled' => true,
            'max_login_attempts' => 5,
            'lockout_duration' => 300,
            'require_https' => true,
        ],
        'sso' => [
            'enabled' => true,
            'ticket_ttl' => $ticketTtl,
            'ticket_directory' => $tmpRoot . '/tickets',
        ],
        'paths' => [
            'ldap_config' => $ldapConfigPath,
            'auth_config' => $authConfigPath,
            'applications_config' => $appsConfigPath,
            'log_directory' => $tmpRoot . '/logs',
            'storage_directory' => $tmpRoot . '/storage',
        ],
        'offline' => [
            'case_insensitive' => true,
        ],
    ], JSON_PRETTY_PRINT));

    file_put_contents($ldapConfigPath, json_encode([
        'host' => 'ad.entreprise.dz',
        'port' => 636,
        'use_tls' => 'ldaps',
        'base_dn' => 'DC=entreprise,DC=dz',
        'bind_dn' => 'CN=svc,DC=entreprise,DC=dz',
        'bind_password' => 'SecretLdapTech!99',
        'domain' => 'entreprise.dz',
        'user_attribute' => 'sAMAccountName',
        'timeout' => 3,
        'tls_verify' => true,
    ], JSON_PRETTY_PRINT));

    file_put_contents($authConfigPath, json_encode([
        'local_auth' => [
            'enabled' => true,
            'users' => [' utilisateur1 ', 'j.dupont', 'UserMixte'],
        ],
    ], JSON_PRETTY_PRINT));

    file_put_contents($appsConfigPath, json_encode([
        'categories' => ['ALPHA', 'ZIRI', 'AUTRES APPLICATIONS'],
        'applications' => [
            [
                'application_id' => 'alpha',
                'application_name' => 'ALPHA ERP',
                'description' => 'Gestion ERP',
                'base_url' => 'https://alpha.entreprise.dz',
                'login_url' => 'https://alpha.entreprise.dz/login.php',
                'sso_enabled' => true,
                'sso_validate_url' => 'https://sso.entreprise.dz/mbsso/api/sso/validate',
                'client_id' => 'cli_alpha',
                'client_secret_hash' => password_hash('alpha_secret_123', PASSWORD_DEFAULT),
                'logo' => '',
                'category' => 'ALPHA',
                'status' => 'active',
                'users_filter' => '',
                'session_mapping' => [
                    'admin_user' => '{username}',
                    'sso_authenticated' => true,
                ],
            ],
            [
                'application_id' => 'ziri',
                'application_name' => 'ZIRI RH',
                'description' => 'Portail RH',
                'base_url' => 'https://ziri.entreprise.dz',
                'login_url' => 'https://ziri.entreprise.dz/login.php',
                'sso_enabled' => true,
                'sso_validate_url' => 'https://sso.entreprise.dz/mbsso/api/sso/validate',
                'client_id' => 'cli_ziri',
                'client_secret_hash' => password_hash('ziri_secret_456', PASSWORD_DEFAULT),
                'logo' => '',
                'category' => 'ZIRI',
                'status' => 'active',
                'users_filter' => 'user1,admin.sso',
            ],
            [
                'application_id' => 'oam-restricted',
                'application_name' => 'ORACLE ACCESS MNGT',
                'description' => 'Restreint à user1 et user3',
                'base_url' => 'https://oam.entreprise.dz',
                'login_url' => 'https://oam.entreprise.dz/login.php',
                'sso_enabled' => true,
                'sso_validate_url' => 'https://sso.entreprise.dz/mbsso/api/sso/validate',
                'client_id' => 'cli_oam',
                'client_secret_hash' => password_hash('oam_secret_789', PASSWORD_DEFAULT),
                'logo' => '',
                'category' => 'DATABASE',
                'status' => 'active',
                'users_filter' => 'user1, user3',
            ],
            [
                'application_id' => 'disabled-app',
                'application_name' => 'App Désactivée',
                'description' => 'Ne doit pas être visible',
                'base_url' => 'https://old.entreprise.dz',
                'login_url' => 'https://old.entreprise.dz/login.php',
                'sso_enabled' => false,
                'sso_validate_url' => '',
                'client_id' => 'cli_old',
                'client_secret_hash' => password_hash('old_secret', PASSWORD_DEFAULT),
                'logo' => '',
                'category' => 'AUTRES APPLICATIONS',
                'status' => 'inactive',
                'users_filter' => '',
            ],
            [
                'application_id' => 'gitlab-http',
                'application_name' => 'GITLAB HTTP',
                'description' => 'Application interne sans SSO en HTTP',
                'base_url' => 'http://10.10.111.10:6099',
                'login_url' => 'http://10.10.111.10:6099',
                'sso_enabled' => false,
                'sso_validate_url' => '',
                'client_id' => 'cli_gitlab',
                'client_secret_hash' => '',
                'logo' => '',
                'category' => 'DEVOPS',
                'status' => 'active',
                'users_filter' => '',
            ],
        ],
    ], JSON_PRETTY_PRINT));
};

try {
    echo "=== Suite de tests MBSSO ===\n\n";

    // --- 1. Test changement de nom et de base_path sans modification du code ---
    echo "[Test 1] Configuration dynamique (ZIRISSO + /zirisso)\n";
    $writeConfigs('ZIRISSO', '/zirisso');
    $mockLdap = new MockLdapClient();
    $container = Bootstrap::createContainer($mainConfigPath, $mockLdap);
    /** @var Router $router */
    $router = $container->get(Router::class);
    $_SESSION = [];

    $resLogin = $router->dispatch(new Request('GET', '/zirisso/login'));
    assertEquals(200, $resLogin->getStatusCode(), 'GET /zirisso/login retourne 200');
    assertTrue(str_contains($resLogin->getBody(), 'ZIRISSO'), 'Le nom dynamique ZIRISSO apparaît dans le HTML');
    assertTrue(!str_contains($resLogin->getBody(), 'MBSSO'), 'Le nom MBSSO n\'est pas codé en dur dans la vue LOGIN');
    assertTrue(str_contains($resLogin->getBody(), 'action="/zirisso/login"'), 'L\'action du formulaire utilise le base_path /zirisso');
    assertTrue(str_contains($resLogin->getBody(), '/zirisso/assets/css/app.css'), 'Les assets utilisent le base_path /zirisso');

    // --- 2. Protection CSRF ---
    echo "\n[Test 2] Protection CSRF sur POST /login\n";
    $resCsrfFail = $router->dispatch(new Request('POST', '/zirisso/login', [], ['username' => 'j.dupont', 'password' => 'x']));
    assertEquals(403, $resCsrfFail->getStatusCode(), 'POST sans jeton CSRF est bloqué (403)');

    // --- 3. Mauvais mot de passe AD ne déclenche JAMAIS le mode déconnecté ---
    echo "\n[Test 3] Mauvais mot de passe AD (AD disponible)\n";
    $writeConfigs('MBSSO', '/mbsso');
    $mockLdap = new MockLdapClient();
    $mockLdap->setMode('available');
    $container = Bootstrap::createContainer($mainConfigPath, $mockLdap);
    $router = $container->get(Router::class);
    /** @var CsrfService $csrf */
    $csrf = $container->get(CsrfService::class);
    $_SESSION = [];
    $token = $csrf->getToken();

    $resBadPwd = $router->dispatch(new Request('POST', '/mbsso/login', [], [
        '_csrf_token' => $token,
        'username' => 'j.dupont',
        'password' => 'MauvaisMotDePasse',
    ]));
    assertEquals(401, $resBadPwd->getStatusCode(), 'Mauvais mot de passe retourne 401');
    assertTrue(empty($_SESSION['authenticated']), 'Mauvais mot de passe ne crée pas de session');
    assertTrue(($_SESSION['auth_mode'] ?? '') !== 'offline', 'Mauvais mot de passe ne déclenche jamais le mode offline');

    // --- 4. Limitation des tentatives (anti-bruteforce) ---
    echo "\n[Test 4] Limitation des tentatives de connexion\n";
    for ($i = 0; $i < 4; $i++) {
        $router->dispatch(new Request('POST', '/mbsso/login', [], [
            '_csrf_token' => $token,
            'username' => 'j.dupont',
            'password' => 'MauvaisMotDePasse',
        ]));
    }
    $resLocked = $router->dispatch(new Request('POST', '/mbsso/login', [], [
        '_csrf_token' => $token,
        'username' => 'j.dupont',
        'password' => 'MotDePasseValide123!',
    ]));
    assertEquals(401, $resLocked->getStatusCode(), 'Après 5 échecs, la tentative suivante est bloquée même avec le bon mot de passe');
    assertTrue(str_contains($resLocked->getBody(), 'Trop de tentatives'), 'Message de blocage affiché');

    // --- 5. Connexion AD réussie (mode online) + HOME + SSO + validation ticket ---
    echo "\n[Test 5] Authentification AD réussie, HOME et flux SSO complet\n";
    $_SESSION = [];
    $token = $csrf->getToken();
    $resOk = $router->dispatch(new Request('POST', '/mbsso/login', [], [
        '_csrf_token' => $token,
        'username' => 'admin.sso',
        'password' => 'AdminSecret123!',
    ]));
    assertEquals(302, $resOk->getStatusCode(), 'Login AD valide redirige (302) vers HOME');
    assertEquals('online', $_SESSION['auth_mode'] ?? null, 'Session en mode online');
    assertEquals('admin.sso', $_SESSION['username'] ?? null, 'Username stocké en session');

    $resHome = $router->dispatch(new Request('GET', '/mbsso/home'));
    assertEquals(200, $resHome->getStatusCode(), 'HOME accessible après connexion');
    assertTrue(str_contains($resHome->getBody(), 'MODE CONNECTÉ – AD'), 'Badge vert MODE CONNECTÉ – AD affiché');
    assertTrue(str_contains($resHome->getBody(), 'ALPHA ERP'), 'Application active ALPHA ERP (users_filter vide) affichée');
    assertTrue(str_contains($resHome->getBody(), 'ZIRI RH'), 'Application active ZIRI RH (admin.sso dans users_filter) affichée');
    assertTrue(!str_contains($resHome->getBody(), 'ORACLE ACCESS MNGT'), 'Application restreinte à user1,user3 masquée pour admin.sso');
    assertTrue(!str_contains($resHome->getBody(), 'App Désactivée'), 'Application inactive masquée dans HOME');

    $resLaunchForbidden = $router->dispatch(new Request('GET', '/mbsso/sso/launch/oam-restricted'));
    assertEquals(302, $resLaunchForbidden->getStatusCode(), 'Lancement direct d\'une app restreinte redirige vers HOME');
    assertEquals('/mbsso/home', $resLaunchForbidden->getHeaders()['Location'] ?? '', 'Redirection vers HOME en cas d\'accès non autorisé par users_filter');

    // Lancement d'une application interne HTTP sans SSO (sso_enabled = false)
    $resLaunchHttpNoSso = $router->dispatch(new Request('GET', '/mbsso/sso/launch/gitlab-http'));
    assertEquals(302, $resLaunchHttpNoSso->getStatusCode(), 'Lancement app HTTP sans SSO redirige (302)');
    assertEquals('http://10.10.111.10:6099', $resLaunchHttpNoSso->getHeaders()['Location'] ?? '', 'Redirection HTTP autorisée uniquement quand sso_enabled=false');

    // Lancement SSO pour alpha
    $resLaunch = $router->dispatch(new Request('GET', '/mbsso/sso/launch/alpha'));
    assertEquals(302, $resLaunch->getStatusCode(), 'Lancement SSO redirige vers l\'application cible');
    $location = $resLaunch->getHeaders()['Location'] ?? '';
    assertTrue(str_starts_with($location, 'https://alpha.entreprise.dz/login.php?ticket='), 'URL de redirection contient ?ticket=');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $q);
    $rawTicket = (string) ($q['ticket'] ?? '');
    assertEquals(64, strlen($rawTicket), 'Ticket généré de 64 caractères hex (random_bytes(32))');

    // Vérifier que le ticket brut n'est pas écrit sur disque
    $ticketFiles = glob($tmpRoot . '/tickets/*.json');
    assertEquals(1, is_array($ticketFiles) ? count($ticketFiles) : 0, 'Un fichier ticket créé dans le répertoire temporaire');
    $ticketFileContent = file_get_contents($ticketFiles[0]);
    assertTrue(!str_contains((string) $ticketFileContent, $rawTicket), 'Le ticket brut n\'est jamais stocké dans le fichier');
    assertTrue(str_contains((string) $ticketFileContent, hash('sha256', $rawTicket)), 'Seule l\'empreinte SHA-256 est stockée');

    // Validation serveur-à-serveur par une MAUVAISE application (ziri tente de valider le ticket de alpha)
    $resWrongApp = $router->dispatch(new Request(
        'POST',
        '/mbsso/api/sso/validate',
        [],
        [],
        ['content-type' => 'application/json'],
        ['REMOTE_ADDR' => '10.0.0.10', 'HTTPS' => 'on'],
        json_encode([
            'ticket' => $rawTicket,
            'application_id' => 'ziri',
            'client_id' => 'cli_ziri',
            'client_secret' => 'ziri_secret_456',
        ])
    ));
    assertEquals(403, $resWrongApp->getStatusCode(), 'Une application ne peut pas valider un ticket destiné à une autre application (403)');

    // Nouveau ticket pour validation réussie + test anti-rejeu
    $resLaunch2 = $router->dispatch(new Request('GET', '/mbsso/sso/launch/alpha'));
    parse_str((string) parse_url($resLaunch2->getHeaders()['Location'] ?? '', PHP_URL_QUERY), $q2);
    $rawTicket2 = (string) ($q2['ticket'] ?? '');

    $resValidateOk = $router->dispatch(new Request(
        'POST',
        '/mbsso/api/sso/validate',
        [],
        [],
        ['content-type' => 'application/json'],
        ['REMOTE_ADDR' => '10.0.0.11', 'HTTPS' => 'on'],
        json_encode([
            'ticket' => $rawTicket2,
            'application_id' => 'alpha',
            'client_id' => 'cli_alpha',
            'client_secret' => 'alpha_secret_123',
        ])
    ));
    assertEquals(200, $resValidateOk->getStatusCode(), 'Validation SSO valide retourne 200');
    $jsonOk = json_decode($resValidateOk->getBody(), true);
    assertTrue(!empty($jsonOk['valid']) && ($jsonOk['user']['username'] ?? '') === 'admin.sso', 'Payload validation retourne les infos minimales utilisateur');
    assertEquals('admin.sso', $jsonOk['session_vars']['admin_user'] ?? '', 'session_vars résout {username} depuis session_mapping');
    assertEquals(true, $jsonOk['session_vars']['sso_authenticated'] ?? false, 'session_vars retourne les valeurs statiques configurées');

    // Tentative de réutilisation du même ticket
    $resReplay = $router->dispatch(new Request(
        'POST',
        '/mbsso/api/sso/validate',
        [],
        [],
        ['content-type' => 'application/json'],
        ['REMOTE_ADDR' => '10.0.0.11', 'HTTPS' => 'on'],
        json_encode([
            'ticket' => $rawTicket2,
            'application_id' => 'alpha',
            'client_id' => 'cli_alpha',
            'client_secret' => 'alpha_secret_123',
        ])
    ));
    assertEquals(401, $resReplay->getStatusCode(), 'Un ticket déjà consommé ne peut pas être réutilisé (401)');

    // Ticket expiré
    $resLaunch3 = $router->dispatch(new Request('GET', '/mbsso/sso/launch/alpha'));
    parse_str((string) parse_url($resLaunch3->getHeaders()['Location'] ?? '', PHP_URL_QUERY), $q3);
    $rawTicket3 = (string) ($q3['ticket'] ?? '');
    $hash3File = $tmpRoot . '/tickets/' . hash('sha256', $rawTicket3) . '.json';
    $data3 = json_decode((string) file_get_contents($hash3File), true);
    $data3['expires_at'] = time() - 10;
    file_put_contents($hash3File, json_encode($data3));

    $resExpired = $router->dispatch(new Request(
        'POST',
        '/mbsso/api/sso/validate',
        [],
        [],
        ['content-type' => 'application/json'],
        ['REMOTE_ADDR' => '10.0.0.11', 'HTTPS' => 'on'],
        json_encode([
            'ticket' => $rawTicket3,
            'application_id' => 'alpha',
            'client_id' => 'cli_alpha',
            'client_secret' => 'alpha_secret_123',
        ])
    ));
    assertEquals(401, $resExpired->getStatusCode(), 'Un ticket expiré est refusé (401)');
    $jsonExp = json_decode($resExpired->getBody(), true);
    assertEquals('ticket_expired', $jsonExp['error'] ?? '', 'Code erreur ticket_expired retourné');

    // --- 6. Accès administration en mode online ---
    $resAdmin = $router->dispatch(new Request('GET', '/mbsso/admin'));
    assertEquals(200, $resAdmin->getStatusCode(), 'Administrateur en mode online accède à /admin');

    // --- 7. Simulation indisponibilité AD -> Mode déconnecté ---
    echo "\n[Test 6] Simulation indisponibilité AD et mode déconnecté\n";
    $mockLdap->setMode('unavailable');
    $_SESSION = [];
    $token = $csrf->getToken();

    // Utilisateur absent de auth.env
    $resUnknown = $router->dispatch(new Request('POST', '/mbsso/login', [], [
        '_csrf_token' => $token,
        'username' => 'inconnu.ad',
        'password' => 'NImporteQuoi',
    ]));
    assertEquals(401, $resUnknown->getStatusCode(), 'Utilisateur absent de auth.env refusé (401)');
    assertTrue(str_contains($resUnknown->getBody(), 'Utilisateur inexistant'), 'Message exact « Utilisateur inexistant » affiché');

    // Utilisateur présent dans auth.env (insensible à la casse)
    $resOffline = $router->dispatch(new Request('POST', '/mbsso/login', [], [
        '_csrf_token' => $token,
        'username' => 'usermixte',
        'password' => 'NImporteQuoi',
    ]));
    assertEquals(200, $resOffline->getStatusCode(), 'Utilisateur présent dans auth.env accède au portail en mode déconnecté');
    assertTrue(
        str_contains($resOffline->getBody(), 'Le serveur Active Directory est actuellement injoignable. Vous serez redirigé vers le portail en mode déconnecté.'),
        'Message obligatoire de redirection en mode déconnecté affiché'
    );
    assertEquals('offline', $_SESSION['auth_mode'] ?? null, 'Session en mode offline');

    $resHomeOffline = $router->dispatch(new Request('GET', '/mbsso/home'));
    assertTrue(str_contains($resHomeOffline->getBody(), 'MODE DÉCONNECTÉ – AD INDISPONIBLE'), 'Badge orange MODE DÉCONNECTÉ – AD INDISPONIBLE affiché');

    // Aucun ticket généré en mode offline
    $beforeTickets = glob($tmpRoot . '/tickets/*.json');
    $countBefore = is_array($beforeTickets) ? count($beforeTickets) : 0;
    $resOfflineLaunch = $router->dispatch(new Request('GET', '/mbsso/sso/launch/alpha'));
    assertEquals(302, $resOfflineLaunch->getStatusCode(), 'Clic application en mode offline redirige');
    assertEquals('https://alpha.entreprise.dz/login.php', $resOfflineLaunch->getHeaders()['Location'] ?? '', 'Redirection directe vers login local sans ticket en mode offline');
    $afterTickets = glob($tmpRoot . '/tickets/*.json');
    assertEquals($countBefore, is_array($afterTickets) ? count($afterTickets) : 0, 'Aucun ticket généré en mode offline');

    // Administration interdite en mode offline
    $resAdminOffline = $router->dispatch(new Request('GET', '/mbsso/admin'));
    assertEquals(403, $resAdminOffline->getStatusCode(), 'Accès administration refusé en mode offline (403)');

    // --- 8. Expiration de session ---
    echo "\n[Test 7] Expiration automatique de session\n";
    $_SESSION['last_activity'] = time() - 2000;
    /** @var SessionService $session */
    $session = $container->get(SessionService::class);
    // Force nouvelle vérification timeout sur requête suivante via une nouvelle instance SessionService
    $container2 = Bootstrap::createContainer($mainConfigPath, $mockLdap);
    /** @var SessionService $session2 */
    $session2 = $container2->get(SessionService::class);
    assertTrue(!$session2->isAuthenticated(), 'Une session dépassant le timeout est expirée automatiquement');

    // --- 9. Protection contre les redirections ouvertes ---
    echo "\n[Test 8] Protection anti-redirection ouverte & secrets hors logs\n";
    /** @var UrlService $urlService */
    $urlService = $container->get(UrlService::class);
    assertTrue($urlService->isSafeApplicationRedirect('https://alpha.entreprise.dz/login.php', 'https://alpha.entreprise.dz'), 'URL HTTPS légitime acceptée');
    assertTrue(!$urlService->isSafeApplicationRedirect('https://evil.com/phish', 'https://alpha.entreprise.dz'), 'Domaine externe refusé');
    assertTrue(!$urlService->isSafeApplicationRedirect('http://alpha.entreprise.dz/login.php', 'https://alpha.entreprise.dz'), 'HTTP non chiffré refusé par défaut');
    assertTrue(!$urlService->isSafeApplicationRedirect("https://alpha.entreprise.dz/login.php\r\nX-Inject: 1", 'https://alpha.entreprise.dz'), 'Injection CRLF refusée');

    // Vérifier qu'aucun secret ou mot de passe ou ticket brut n'est dans les fichiers de logs
    $logFiles = glob($tmpRoot . '/logs/*.log');
    assertTrue(is_array($logFiles) && count($logFiles) >= 1, 'Des fichiers de logs ont été générés');
    $allLogs = file_get_contents($logFiles[0]);
    assertTrue(!str_contains((string) $allLogs, 'AdminSecret123!'), 'Aucun mot de passe AD en clair dans les logs');
    assertTrue(!str_contains((string) $allLogs, 'MauvaisMotDePasse'), 'Aucun mot de passe erroné dans les logs');
    assertTrue(!str_contains((string) $allLogs, 'alpha_secret_123'), 'Aucun secret client dans les logs');
    assertTrue(!str_contains((string) $allLogs, $rawTicket2), 'Aucun ticket brut dans les logs');

    // Vérifier que getSafeAdminSummary n'expose pas bind_password
    /** @var ConfigService $cfg */
    $cfg = $container->get(ConfigService::class);
    $safeSummaryJson = (string) json_encode($cfg->getSafeAdminSummary());
    assertTrue(!str_contains($safeSummaryJson, 'SecretLdapTech!99'), 'Le mot de passe technique LDAP n\'est pas exposé dans le résumé admin');

    // --- 10. Erreur JSON invalide dans config ---
    echo "\n[Test 9] Gestion erreur JSON invalide\n";
    file_put_contents($mainConfigPath, '{invalid_json');
    $jsonErrorCaught = false;
    try {
        new ConfigService($mainConfigPath);
    } catch (\RuntimeException $ex) {
        $jsonErrorCaught = true;
    }
    assertTrue($jsonErrorCaught, 'Un fichier de configuration JSON invalide lève une RuntimeException explicite');

    // --- 11. Déploiement racine (base_path = "") et Admin CRUD + Déconnexion ---
    echo "\n[Test 10] Déploiement racine, Admin CRUD et Déconnexion\n";
    $writeConfigs('MBSSO', '');
    $mockLdap->setMode('available');
    $containerRoot = Bootstrap::createContainer($mainConfigPath, $mockLdap);
    /** @var Router $routerRoot */
    $routerRoot = $containerRoot->get(Router::class);
    /** @var CsrfService $csrfRoot */
    $csrfRoot = $containerRoot->get(CsrfService::class);
    $_SESSION = [];
    $tokRoot = $csrfRoot->getToken();

    $resRootLogin = $routerRoot->dispatch(new Request('POST', '/login', [], [
        '_csrf_token' => $tokRoot,
        'username' => 'admin.sso',
        'password' => 'AdminSecret123!',
    ]));
    assertEquals(302, $resRootLogin->getStatusCode(), 'Login en déploiement racine (base_path="") redirige');
    assertEquals('/home', $resRootLogin->getHeaders()['Location'] ?? '', 'Redirection vers /home sans préfixe');

    $tokRoot = $csrfRoot->getToken();
    $resCreateApp = $routerRoot->dispatch(new Request('POST', '/admin/applications/store', [], [
        '_csrf_token' => $tokRoot,
        'application_id' => 'reporting-fin',
        'application_name' => 'Reporting Finance',
        'description' => 'Tableaux financiers',
        'base_url' => 'https://finance.entreprise.dz',
        'login_url' => 'https://finance.entreprise.dz/login.php',
        'sso_enabled' => '1',
        'category' => 'REPORTING',
        'status' => 'active',
    ]));
    assertEquals(302, $resCreateApp->getStatusCode(), 'Création d\'application via Admin redirige');
    /** @var ApplicationService $appSvc */
    $appSvc = $containerRoot->get(ApplicationService::class);
    assertTrue($appSvc->findById('reporting-fin') !== null, 'Application créée persistée dans applications.json');

    $resLogout = $routerRoot->dispatch(new Request('POST', '/logout', [], ['_csrf_token' => $tokRoot]));
    assertEquals(302, $resLogout->getStatusCode(), 'Déconnexion redirige vers login');
    assertTrue(empty($_SESSION['authenticated']), 'La session est détruite après déconnexion');

    echo "\n========================================\n";
    echo "Total assertions : {$assertions}\n";
    echo "Échecs           : " . count($failures) . "\n";
    echo "========================================\n";

    exit(count($failures) === 0 ? 0 : 1);
} finally {
    removeDir($tmpRoot);
}

