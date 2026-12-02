#!/usr/bin/env bash
# ==============================================================================
# Création des répertoires système et application des permissions minimales Linux
# ==============================================================================
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/mbsso}"
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-www-data}"

if [[ $EUID -ne 0 ]]; then
    echo "Ce script doit être exécuté en tant que root." >&2
    exit 1
fi

echo "[1/5] Création des répertoires externes..."
mkdir -p /etc/ziriapps /etc/mbsso /run/mbsso/tickets /var/log/mbsso
mkdir -p "${APP_DIR}/storage/cache/ratelimit" "${APP_DIR}/storage/logs" "${APP_DIR}/storage/tickets"

echo "[2/5] Permissions du code source (${APP_DIR})..."
chown -R root:"${WEB_GROUP}" "${APP_DIR}"
find "${APP_DIR}" -type d -exec chmod 750 {} \;
find "${APP_DIR}" -type f -exec chmod 640 {} \;

# Répertoire storage accessible en écriture par Apache pour le rate-limiting
chown -R "${WEB_USER}:${WEB_GROUP}" "${APP_DIR}/storage"
chmod 750 "${APP_DIR}/storage" "${APP_DIR}/storage/cache" "${APP_DIR}/storage/cache/ratelimit"

echo "[3/5] Permissions des fichiers de configuration (/etc/ziriapps, /etc/mbsso)..."
chown root:"${WEB_GROUP}" /etc/ziriapps /etc/mbsso
chmod 750 /etc/ziriapps /etc/mbsso

for f in /etc/ziriapps/mbsso-config.env /etc/mbsso/ldap.conf /etc/mbsso/auth.env; do
    if [[ -f "$f" ]]; then
        chown root:"${WEB_GROUP}" "$f"
        chmod 640 "$f"
    fi
done

# applications.json doit être modifiable par l'interface d'administration (www-data)
if [[ -f /etc/mbsso/applications.json ]]; then
    chown "${WEB_USER}:${WEB_GROUP}" /etc/mbsso/applications.json
    chmod 640 /etc/mbsso/applications.json
fi

echo "[4/5] Permissions du répertoire des tickets SSO (/run/mbsso/tickets)..."
chown "${WEB_USER}:${WEB_GROUP}" /run/mbsso /run/mbsso/tickets
chmod 750 /run/mbsso
chmod 700 /run/mbsso/tickets

echo "[5/5] Permissions du répertoire de journaux (/var/log/mbsso)..."
chown -R "${WEB_USER}:${WEB_GROUP}" /var/log/mbsso
chmod 750 /var/log/mbsso

echo "Permissions appliquées avec succès."

