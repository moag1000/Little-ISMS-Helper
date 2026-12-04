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
# Mails go to a catching SMTP server (smtp-sink.php, folder var/instance/mail) through the real Doctrine queue: the runtime
# probe consumes it like a worker would and reads what arrived. Nothing leaves the machine.
export MAILER_DSN="${MAILER_DSN:-smtp://127.0.0.1:${SINK_PORT:-2525}}" MESSENGER_TRANSPORT_DSN="${MESSENGER_TRANSPORT_DSN:-doctrine://default?queue_name=async&auto_setup=1}"

mkdir -p var/instance/results var/instance/mail
# The environment of the instance, for the runtime probe (console commands and kernel scenarios run with the same one).
{
    for name in DATABASE_URL APP_SECRET DEFAULT_URI MAILER_DSN MESSENGER_TRANSPORT_DSN; do printf '%s=%s\n' "$name" "${!name}"; done
} > var/instance/instance.env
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

# Real catalogues (about 2,300 requirements): with the 38 rows of the seed, every query per requirement stays invisible.
# The framework rows come from the seed; a loader whose framework is missing fails and is skipped.
for loader in app:load-iso27001-clauses app:load-iso27001-requirements app:load-iso27001-annexa-full \
    app:load-bsi-grundschutz-catalogue app:load-c5-2026-full-catalogue app:load-eu-ai-act-full app:load-eucs-full; do
    php bin/console "$loader" --no-interaction -q || echo "catalogue loader $loader skipped"
done

# The policy templates: a real install gets them from the seed migrations, schema:create skips those.
for seed in iso27001 nis2 dora bsi bcm c5 iso27701 kritis privacy soc2 tisax; do
    php bin/console "app:policy-wizard:seed-$seed" --no-interaction -q || echo "policy template seed $seed skipped"
done

# What the setup wizard looks at (a request that lands on /de/setup means one of these is missing).
ls -la config/setup_complete.lock var/setup_complete.lock 2>&1 | sed 's/^/lock: /' || true
php tests/Instance/bin/diagnose.php 2>&1 | sed 's/^/diagnose: /' || true

nohup php tests/Instance/bin/smtp-sink.php "${SINK_PORT:-2525}" > var/instance/sink.log 2>&1 &
echo $! > var/instance/sink.pid
PHP_CLI_SERVER_WORKERS="${WORKERS:-4}" nohup php -d variables_order=EGPCS -S "127.0.0.1:${PORT:-8000}" -t public docker/instance/router.php > var/instance/server.log 2>&1 &
echo $! > var/instance/server.pid
# The first request compiles nothing (cache was warmed by the seed) but may be slow; the login page needs no session.
for _ in $(seq 1 90); do curl -fs -o /dev/null "http://127.0.0.1:${PORT:-8000}/de/login" && { echo "instance up on port ${PORT:-8000}"; { curl -si "http://127.0.0.1:${PORT:-8000}/de/login" || true; } | sed -n 1,5p | sed 's/^/login: /'; tail -5 var/log/instance.log 2>/dev/null | cut -c1-300 | sed 's/^/log: /'; exit 0; }; sleep 1; done
echo "instance did not start:" >&2
curl -si "http://127.0.0.1:${PORT:-8000}/de/login" 2>&1 | head -20 >&2 || true
tail -30 var/instance/server.log >&2; tail -30 var/instance/../log/instance.log >&2 2>/dev/null || true
exit 1
