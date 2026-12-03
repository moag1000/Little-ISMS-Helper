#!/usr/bin/env bash
# Builds and starts the test instance (APP_ENV=instance) — see tests/Instance/README.md.
#   DATABASE_URL=... tests/Instance/bin/up.sh [--scale=0.1]
# Needs a reachable empty database (docker compose -f docker-compose.instance.yml up -d db) and `composer install`.
# Result: schema, all modules active, accounts + tokens + records in var/instance/, server on 127.0.0.1:${PORT:-8000}.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../../.."

: "${DATABASE_URL:?set DATABASE_URL to an empty database}"
export APP_ENV=instance APP_DEBUG=0
export APP_SECRET="${APP_SECRET:-instance-secret-not-for-production}"
export DEFAULT_URI="${DEFAULT_URI:-http://127.0.0.1:${PORT:-8000}}"
export MAILER_DSN="${MAILER_DSN:-null://null}" MESSENGER_TRANSPORT_DSN="${MESSENGER_TRANSPORT_DSN:-sync://}"

mkdir -p var/instance/results
php bin/console doctrine:schema:drop --force --full-database -q
php bin/console doctrine:schema:create -q
php bin/console doctrine:migrations:sync-metadata-storage -n -q
php bin/console doctrine:migrations:version --add --all -n -q
php -r 'require "vendor/autoload.php"; use Symfony\Component\Yaml\Yaml;
file_put_contents("config/active_modules.yaml", Yaml::dump(["active_modules" => array_keys(Yaml::parseFile("config/modules.yaml")["modules"])]));'
touch config/setup_complete.lock
php bin/console asset-map:compile -q || true
php bin/console cache:clear -q
php bin/console instance:seed "$@"

PHP_CLI_SERVER_WORKERS="${WORKERS:-4}" nohup php -S "127.0.0.1:${PORT:-8000}" -t public docker/instance/router.php > var/instance/server.log 2>&1 &
echo $! > var/instance/server.pid
for _ in $(seq 1 30); do curl -fs "http://127.0.0.1:${PORT:-8000}/health" >/dev/null && { echo "instance up on port ${PORT:-8000}"; exit 0; }; sleep 1; done
echo "instance did not start, see var/instance/server.log" >&2; exit 1
