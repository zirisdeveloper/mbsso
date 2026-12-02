# MBSSO — Portail centralisé d'authentification et SSO

**MBSSO** est une application Web PHP 8.2+ (architecture MVC native, Bootstrap 5, Vanilla JS) permettant de centraliser l'authentification Active Directory (LDAPS) et de fournir un mécanisme de Single Sign-On (SSO) sans base de données, fondé sur des tickets cryptographiques à usage unique stockés dans `/run/mbsso/tickets/`.

## Caractéristiques principales

- **Mode connecté (Active Directory disponible)** : authentification directe via LDAPS / StartTLS avec vérification stricte des certificats TLS et distinction rigoureuse entre mauvais identifiants et panne AD.
- **Mode déconnecté (Active Directory indisponible)** : bascule contrôlée via `auth.env`, autorisant uniquement l'accès au portail HOME (badge orange), sans génération de tickets SSO ni élévation administrateur.
- **SSO sans base de données** : génération de tickets `random_bytes(32)`, stockage exclusif du hash SHA-256 dans `/run/mbsso/tickets/`, consommation atomique par `rename()`, expiration TTL (30 s par défaut), validation serveur-à-serveur `POST /api/sso/validate`.
- **Configuration 100 % externalisée (JSON)** : renommage dynamique (`MBSSO` -> `ZIRISSO`, etc.) et changement de chemin de déploiement (`deployment.base_path`) sans modifier le code source.
- **Interface d'administration** : tableau de bord, CRUD applications, rotation des secrets clients, catégories, journaux filtrables, statistiques, sonde AD temps réel, résumé de configuration.
- **Sécurité** : protection CSRF, échappement XSS (`e()`), cookies `Secure`/`HttpOnly`/`SameSite`, anti-bruteforce, protection anti-redirection ouverte, en-têtes CSP/HSTS/XFO, logs Apache sans fuite de ticket.

## Structure du projet

```text
mbsso/
├── app/
│   ├── Controllers/     # AuthController, HomeController, SsoController, AdminController
│   ├── Core/            # Bootstrap, Container, Request, Response, Router, View, Helpers
│   ├── Lang/            # Dictionnaires i18n (fr.php, en.php)
│   ├── Middleware/      # AuthMiddleware, AdminMiddleware, CsrfMiddleware
│   ├── Models/          # Application
│   └── Services/        # ConfigService, LdapService, AuthService, SsoService, TicketService...
├── config/              # routes.php
├── deploy/              # Apache, PHP, logrotate, systemd-tmpfiles, scripts Linux et configs JSON
├── docs/                # TECHNICAL.md et OPERATIONS.md
├── examples/            # client-app-sso-callback.php
├── public/              # Point d'entrée HTTP unique (index.php) et assets locaux (Bootstrap 5)
├── storage/             # Cache rate-limit / fichiers temporaires locaux
├── tests/               # Suite de tests fonctionnels et de sécurité (dont simulation panne AD)
└── vendor/              # Autoloader PSR-4 autonome
```

## Démarrage rapide (Linux)

1. Copier et adapter les configurations externes (`deploy/etc/ziriapps/mbsso-config.env`, `deploy/etc/mbsso/ldap.conf`, `deploy/etc/mbsso/auth.env`, `deploy/etc/mbsso/applications.json`).
2. Exécuter `sudo bash deploy/scripts/install.sh` (ou `DEPLOY_MODE=vhost sudo bash deploy/scripts/install.sh`).
3. Consulter [docs/TECHNICAL.md](docs/TECHNICAL.md) et [docs/OPERATIONS.md](docs/OPERATIONS.md) pour la documentation complète.

## Exécution des tests

```bash
php tests/run_tests.php
```

