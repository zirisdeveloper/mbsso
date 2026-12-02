# Documentation d'exploitation et de maintenance — MBSSO

## 1. Prérequis système (Linux)

- Système : Debian 12 / Ubuntu 22.04+ / RHEL 9+
- Apache : `2.4+` avec modules `ssl`, `rewrite`, `headers`, `setenvif`
- PHP : `8.2+` avec extensions `json`, `ldap`, `mbstring`, `openssl`
- Accès réseau LDAPS (TCP 636) ou LDAP+StartTLS (TCP 389) vers le contrôleur Active Directory et autorité de certification (CA) de l'entreprise installée.

## 2. Procédure d'installation

1. Déployer le code dans `/var/www/mbsso` et exécuter :
   ```bash
   sudo DEPLOY_MODE=alias bash deploy/scripts/install.sh
   ```
   (Utiliser `DEPLOY_MODE=vhost` pour un VirtualHost dédié à la racine du domaine.)
2. Configurer `/etc/mbsso/ldap.conf` :
   - Renseigner `host`, `port` (`636`), `use_tls` (`"ldaps"`), `base_dn`, `bind_dn`, `bind_password`, `domain`.
   - Déposer le certificat racine de l'AD dans `/etc/ssl/certs/entreprise-ad-ca.crt` et conserver `"tls_verify": true`.
3. Configurer `/etc/ziriapps/mbsso-config.env` :
   - Adapter `application.name`, `application.admin_users`, `deployment.base_path`, `deployment.base_url`.
4. Configurer `/etc/mbsso/auth.env` avec la liste des comptes autorisés en mode déconnecté.
5. Vérifier les permissions avec `sudo bash deploy/scripts/setup-permissions.sh`.

## 3. Changement de nom et de chemin de déploiement (sans modifier le code)

### Changer `MBSSO` en `ZIRISSO`
Éditer `/etc/ziriapps/mbsso-config.env` :
```json
"application": {
    "name": "ZIRISSO",
    "description": "Portail centralisé d'authentification"
}
```
Effet immédiat sur le titre HTML, le header, la page de connexion, l'administration, le nom du cookie de session et les journaux.

### Changer le chemin `/mbsso` en `/zirisso`
1. Mettre à jour `/etc/ziriapps/mbsso-config.env` : `"base_path": "/zirisso"`.
2. Adapter l'instruction `Alias /zirisso /var/www/mbsso/public` et `RewriteBase /zirisso/` dans `/etc/apache2/conf-available/mbsso.conf`, puis exécuter `sudo systemctl reload apache2`.

## 4. Simuler une indisponibilité Active Directory sans arrêter le DC

### Méthode A — Simulation logicielle automatisée (sans impact réseau)
La suite de tests inclut un client LDAP simulé qui reproduit exactement les codes d'erreur d'un AD injoignable vs un mauvais mot de passe :
```bash
php tests/run_tests.php
```

### Méthode B — Simulation sur serveur de préproduction (sans arrêter le contrôleur de domaine)
Trois approches réversibles côté serveur MBSSO :
1. **Blocage pare-feu temporaire (recommandé en préprod)** :
   ```bash
   sudo iptables -I OUTPUT -p tcp -d <IP_CONTROLEUR_AD> --dport 636 -j REJECT --reject-with tcp-reset
   # Tester la connexion avec un utilisateur présent puis absent de auth.env
   # Rétablir immédiatement :
   sudo iptables -D OUTPUT -p tcp -d <IP_CONTROLEUR_AD> --dport 636 -j REJECT --reject-with tcp-reset
   ```
2. **Surcharge temporaire du port dans `/etc/mbsso/ldap.conf`** : pointer `"port": 16360` (port fermé) pendant le test, puis restaurer `636`.
3. **Surcharge `/etc/hosts`** : rediriger temporairement le FQDN AD vers `127.0.0.1` (port fermé) le temps du test.

## 5. Supervision, journaux et rotation

- Les journaux applicatifs sont écrits au format JSON structuré dans `/var/log/mbsso/mbsso-YYYY-MM-DD.log` (`0640`, propriétaire `www-data`).
- Niveaux : `INFO`, `WARNING`, `ERROR`, `SECURITY`.
- La rotation quotidienne (90 jours) est gérée à la fois par `logrotate` (`/etc/logrotate.d/mbsso`) et automatiquement par `LoggerService::rotateOldLogs()`.
- Les tickets expirés dans `/run/mbsso/tickets` sont purgés automatiquement à chaque création de ticket et via `systemd-tmpfiles`.

## 6. Dépannage courant

| Symptôme | Vérification recommandée |
|---|---|
| Page « Service temporairement indisponible » (500) | Vérifier la validité JSON de `/etc/ziriapps/mbsso-config.env` (`jq . /etc/ziriapps/mbsso-config.env`) et consulter `/var/log/apache2/mbsso_error.log`. |
| Bascule immédiate en mode déconnecté alors que l'AD fonctionne | Vérifier le certificat CA dans `tls_ca_cert`, le pare-feu TCP 636 et l'état dans Administration > État Active Directory. |
| Erreur `ticket_not_found_or_used` lors du callback client | Vérifier que l'horloge NTP du serveur est synchronisée, que `ticket_ttl` est suffisant (30s+) et que l'application cliente ne valide pas deux fois le même ticket. |
| Accès `/admin` refusé (403) | Vérifier que la session est en mode `online` (AD connecté) et que le `sAMAccountName` figure dans `application.admin_users`. |

