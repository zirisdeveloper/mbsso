# Documentation technique — MBSSO

## 1. Architecture MVC et cycle de requête

Toutes les requêtes HTTP convergent vers `public/index.php` via les règles Apache (`deploy/apache/*.conf` ou `.htaccess`).

1. **Bootstrap (`app/Core/Bootstrap.php`)** : enregistre les services dans `App\Core\Container` et charge `config/routes.php` dans `App\Core\Router`.
2. **Routage dynamique (`app/Core/Router.php` + `app/Services/UrlService.php`)** :
   - `ConfigService` lit `MBSSO_CONFIG_PATH` (par défaut `/etc/ziriapps/mbsso-config.env`).
   - `Router::resolveRelativePath()` retire automatiquement `deployment.base_path` (ex. `/mbsso`, `/zirisso` ou `/` à la racine).
   - Toutes les URLs générées dans les contrôleurs et vues passent par `$router->url(...)` ou `$url->asset(...)`.
3. **Middlewares** :
   - `AuthMiddleware` : garantit une session authentifiée (`online` ou `offline`).
   - `AdminMiddleware` : exige `auth_mode === 'online'` ET appartenance à `application.admin_users`. Un utilisateur connecté en mode `offline` reçoit systématiquement `403 Forbidden`.
   - `CsrfMiddleware` : vérifie `_csrf_token` (ou `X-CSRF-Token`) par `hash_equals()` sur chaque requête `POST` Web.

## 2. Flux d'authentification (Online vs Offline)

```text
POST /login (username, password)
  │
  ├──► RateLimitService : bloqué ? ──► Erreur 401 (anti-bruteforce)
  │
  ├──► LdapService->authenticate()
  │      ├── TCP + RootDSE / Service Bind OK ?
  │      │     ├── Bind utilisateur OK ──► Session ONLINE (regenerate_id) ──► /home
  │      │     ├── Erreur 49 (mauvais mdp) ──► Erreur 401 (JAMAIS de mode offline)
  │      │     └── Compte désactivé ──► Erreur 401 (JAMAIS de mode offline)
  │      │
  │      └── Serveur AD injoignable (TCP timeout/refused, LDAP -1/-5/-11/51/52/81)
  │            └── Lecture auth.env
  │                  ├── Absent ──► « Utilisateur inexistant » (401)
  │                  └── Présent ──► Session OFFLINE (durée limitée)
  │                                   ──► Page notice puis redirection /home
```

### Décision de sécurité sur le mode déconnecté
- Conformément au cahier des charges, `auth.env` ne contient aucun mot de passe et sert uniquement de liste d'autorisation d'accès au portail en cas de panne AD.
- En mode `offline`, `$_SESSION['is_admin']` est forcé à `false` et `SsoService::buildLaunchRedirect()` interdit toute création de ticket : le clic sur une application redirige directement vers `login_url` sans aucun paramètre SSO.

## 3. Mécanisme SSO sans base de données

1. **Émission (`TicketService::createTicket`)** :
   - Génère 32 octets aléatoires (`bin2hex(random_bytes(32))`).
   - Calcule `SHA-256` et crée `/run/mbsso/tickets/<sha256>.json` en `0600` (via fichier temporaire + `rename()`).
   - Le ticket brut n'est jamais écrit sur disque ni dans les journaux.
2. **Transport** :
   - Redirection `302` vers `login_url?ticket=<rawTicket>` avec en-tête `Referrer-Policy: no-referrer`.
   - Les configurations Apache fournies (`mbsso-vhost.conf`, `mbsso-alias.conf`) excluent la query string des logs lorsque `ticket=` est présent.
3. **Validation serveur-à-serveur (`POST /api/sso/validate`)** :
   - Vérifie le transport HTTPS (lorsque `security.require_https` est actif).
   - Authentifie l'application appelante (`application_id`, `client_id`, `client_secret`) via `password_verify()` sur `client_secret_hash`.
   - Consomme le ticket de manière atomique via `rename($ticketPath, $lockPath)` puis `unlink($lockPath)` dans un bloc `finally`.
   - Vérifie l'expiration (`expires_at >= time()`) et la correspondance stricte de `application_id` (un ticket émis pour `alpha` est rejeté avec `403` s'il est soumis par `ziri-rh`).

## 4. Stockage des secrets applicatifs

- Les secrets clients dans `applications.json` sont stockés hachés (`client_secret_hash` via `password_hash(..., PASSWORD_DEFAULT)`).
- Lors de l'ajout ou de la rotation dans l'administration, le secret en clair est affiché **une seule fois** à l'administrateur pour configuration sur l'application cliente.
- L'interface Web et les journaux n'exposent jamais `bind_password`, `client_secret_hash` ou les tickets bruts.

## 5. Multilinguisme (i18n)

Les libellés sont centralisés dans `app/Lang/fr.php` (et `app/Lang/en.php` en exemple). Changer `application.default_locale` dans `mbsso-config.env` permet d'ajouter une nouvelle langue sans toucher aux contrôleurs ni aux vues.

