#!/usr/bin/env bash
set -euo pipefail

DOMAIN="nikah.yenesuq.com"
SUB="nikah"
ROOT_DOMAIN="yenesuq.com"
CPANEL_USER="$(whoami)"
APP_DIR="${HOME}/nikah"
REPO_URL="https://github.com/abshwabu/halale.git"
DB_NAME="${CPANEL_USER}_nikah"
DB_USER="${CPANEL_USER}_nikah"

echo "==> 1. Detecting PHP 8.3+ binary..."
PHP_BIN=""
PHP_EA_VERSION=""
for ver in 84 83; do
    if [ -x "/opt/cpanel/ea-php${ver}/root/usr/bin/php" ]; then
        PHP_BIN="/opt/cpanel/ea-php${ver}/root/usr/bin/php"
        PHP_EA_VERSION="ea-php${ver}"
        break
    elif [ -x "/usr/local/bin/ea-php${ver}" ]; then
        PHP_BIN="/usr/local/bin/ea-php${ver}"
        PHP_EA_VERSION="ea-php${ver}"
        break
    fi
done

if [ -z "${PHP_BIN}" ]; then
    PHP_BIN="$(command -v php)"
fi

echo "    Using PHP: ${PHP_BIN} ($("${PHP_BIN}" -r 'echo PHP_VERSION;'))"

if ! "${PHP_BIN}" -m | grep -qi "pdo_pgsql"; then
    echo "WARNING: pdo_pgsql extension not enabled on ${PHP_BIN}. Enable it in cPanel -> Select PHP Version / MultiPHP INI."
fi

echo "==> 2. Creating subdomain ${DOMAIN} pointing to ${APP_DIR}/public..."
uapi SubDomain addsubdomain domain="${SUB}" rootdomain="${ROOT_DOMAIN}" dir="nikah/public" || true

if [ -n "${PHP_EA_VERSION}" ]; then
    echo "==> 3. Setting PHP version ${PHP_EA_VERSION} on ${DOMAIN}..."
    uapi LangPHP php_set_vhost_versions vhost="${DOMAIN}" version="${PHP_EA_VERSION}" || true
fi

echo "==> 4. Creating PostgreSQL database (${DB_NAME}) and user (${DB_USER})..."
DB_PASS="$(openssl rand -hex 16)"
uapi Postgresql create_database name="${DB_NAME}" || true
uapi Postgresql create_user name="${DB_USER}" password="${DB_PASS}" || true
uapi Postgresql update_user_password name="${DB_USER}" password="${DB_PASS}" || true
uapi Postgresql grant_all_privileges user="${DB_USER}" database="${DB_NAME}" || true

echo "==> 5. Cloning/updating Laravel backend in ${APP_DIR}..."
if [ -d "${APP_DIR}/.git" ]; then
    git -C "${APP_DIR}" fetch origin main
    git -C "${APP_DIR}" reset --hard origin/main
else
    rm -rf "${APP_DIR}"
    git clone --branch main --depth 1 "${REPO_URL}" "${APP_DIR}"
fi

cd "${APP_DIR}"

echo "==> 6. Installing Composer dependencies..."
COMPOSER_BIN="$(command -v composer || true)"
if [ -z "${COMPOSER_BIN}" ]; then
    curl -sS https://getcomposer.org/installer | "${PHP_BIN}"
    COMPOSER_BIN="${APP_DIR}/composer.phar"
fi

"${PHP_BIN}" "${COMPOSER_BIN}" install --no-dev --optimize-autoloader --no-interaction --ignore-platform-req=ext-zip

echo "==> 7. Configuring production .env..."
cp -n .env.example .env || true

cat > .env <<EOF
APP_NAME=Nikah
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://${DOMAIN}

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=warning

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=${DB_NAME}
DB_USERNAME=${DB_USER}
DB_PASSWORD=${DB_PASS}

SESSION_DRIVER=database
SESSION_LIFETIME=120
CACHE_STORE=database
QUEUE_CONNECTION=database

SMS_DRIVER=log
EOF

"${PHP_BIN}" artisan key:generate --force --no-interaction

echo "==> 8. Running PostgreSQL migrations & seeding verified demo accounts..."
"${PHP_BIN}" artisan migrate --force --seed --no-interaction
"${PHP_BIN}" artisan storage:link || true
"${PHP_BIN}" artisan optimize

echo ""
echo "=========================================================="
echo " DEPLOYMENT COMPLETE!"
echo " API URL:   https://${DOMAIN}/api"
echo " Admin URL: https://${DOMAIN}/admin"
echo " DB Name:   ${DB_NAME}"
echo " DB User:   ${DB_USER}"
echo "=========================================================="
