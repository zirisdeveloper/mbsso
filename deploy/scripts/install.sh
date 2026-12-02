#!/usr/bin/env bash
# ==============================================================================
# Script d'installation automatisée de MBSSO sur serveur Linux (Debian/Ubuntu)
# ==============================================================================
set -euo pipefail

SRC_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
APP_DIR="${APP_DIR:-/var/www/mbsso}"
DEPLOY_MODE="${DEPLOY_MODE:-alias}" # "vhost" ou "alias"

if [[ $EUID -ne 0 ]]; then
    echo "Erreur : exécutez ce script avec sudo ou en tant que root." >&2
    exit 1
fi

echo "=== Installation de MBSSO ==="
echo "Source : ${SRC_DIR}"
echo "Cible  : ${APP_DIR}"

# 1. Vérification des prérequis PHP et Apache
php -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' || {
    echo "Erreur : PHP 8.2 ou supérieur est requis." >&2
    exit 1
}

for ext in json ldap mbstring openssl; do
    php -m | grep -qi "^${ext}$" || {
        echo "Erreur : l'extension PHP '${ext}' est manquante (apt install php8.2-${ext})." >&2
        exit 1
    }
done

# 2. Copie de l'application (hors tests/dist)
mkdir -p "${APP_DIR}"
rsync -a --delete \
    --exclude='.git' \
    --exclude='dist' \
    --exclude='tests' \
    "${SRC_DIR}/" "${APP_DIR}/"

# 3. Installation des configurations externes sans écraser l'existant
mkdir -p /etc/ziriapps /etc/mbsso
if [[ ! -f /etc/ziriapps/mbsso-config.env ]]; then
    cp "${SRC_DIR}/deploy/etc/ziriapps/mbsso-config.env" /etc/ziriapps/mbsso-config.env
fi
if [[ ! -f /etc/mbsso/ldap.conf ]]; then
    cp "${SRC_DIR}/deploy/etc/mbsso/ldap.conf" /etc/mbsso/ldap.conf
fi
if [[ ! -f /etc/mbsso/auth.env ]]; then
    cp "${SRC_DIR}/deploy/etc/mbsso/auth.env" /etc/mbsso/auth.env
fi
if [[ ! -f /etc/mbsso/applications.json ]]; then
    cp "${SRC_DIR}/deploy/etc/mbsso/applications.json" /etc/mbsso/applications.json
fi

# 4. Persistance de /run/mbsso/tickets au redémarrage via systemd-tmpfiles
if [[ -d /etc/tmpfiles.d ]]; then
    cp "${SRC_DIR}/deploy/systemd/mbsso-tmpfiles.conf" /etc/tmpfiles.d/mbsso.conf
    systemd-tmpfiles --create /etc/tmpfiles.d/mbsso.conf || true
fi

# 5. Configuration Logrotate et PHP
if [[ -d /etc/logrotate.d ]]; then
    cp "${SRC_DIR}/deploy/logrotate/mbsso" /etc/logrotate.d/mbsso
fi
if [[ -d /etc/php/8.2/apache2/conf.d ]]; then
    cp "${SRC_DIR}/deploy/php/mbsso.ini" /etc/php/8.2/apache2/conf.d/99-mbsso.ini
fi

# 6. Permissions Linux minimales
bash "${SRC_DIR}/deploy/scripts/setup-permissions.sh"

# 7. Activation des modules et configuration Apache
if command -v a2enmod >/dev/null 2>&1; then
    a2enmod ssl rewrite headers setenvif
    if [[ "${DEPLOY_MODE}" == "vhost" ]]; then
        cp "${SRC_DIR}/deploy/apache/mbsso-vhost.conf" /etc/apache2/sites-available/mbsso.conf
        a2ensite mbsso.conf
    else
        cp "${SRC_DIR}/deploy/apache/mbsso-alias.conf" /etc/apache2/conf-available/mbsso.conf
        a2enconf mbsso.conf
    fi
    apache2ctl configtest
    systemctl reload apache2
fi

echo "=== Installation terminée ==="
echo "Pensez à éditer /etc/mbsso/ldap.conf (compte technique, base_dn, certificat CA) et /etc/ziriapps/mbsso-config.env."

