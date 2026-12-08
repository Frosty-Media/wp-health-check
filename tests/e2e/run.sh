#!/usr/bin/env bash
# End-to-end checks against a real WordPress install served by `php -S` (see .github/workflows/main.yml).
# Requires: curl, jq; WordPress in ./wordpress with health-check.php generated (composer health-check:install).
# MYSQL_CONTAINER: the MySQL container ID, stopped at the end to test a database outage.
set -euo pipefail

URL="${URL:-http://127.0.0.1:8080}"
WP="$(cd "$(dirname "$0")/../.." && pwd)/wordpress"
ENDPOINT="$URL/health-check.php"
failures=0

# check NAME EXPECTED_HTTP JQ_EXPRESSION [curl args...]: the JSON body must satisfy the jq expression.
check() {
  local name="$1" expected_http="$2" expression="$3"
  shift 3
  local body http
  body="$(curl -s -w '\n%{http_code}' "$@")"
  http="${body##*$'\n'}"
  body="${body%$'\n'*}"
  if [[ "$http" == "$expected_http" ]] && jq -e "$expression" <<<"$body" > /dev/null 2>&1; then
    echo "ok   $name"
  else
    echo "FAIL $name: HTTP $http (expected $expected_http), jq '$expression' on:"
    echo "     $body"
    failures=$((failures + 1))
  fi
}

check "live answers without WordPress" 200 '.status == "OK" and .checks == {}' "$ENDPOINT?live"
check "readiness OK" 200 '.status == "OK" and .checks.database.status == "OK" and .checks.schema.status == "OK" and .checks.object_cache.status == "OK"' "$ENDPOINT"
check "live=0 runs the checks" 200 '.checks | has("database")' "$ENDPOINT?live=0"

head_body="$(curl -s -I -o /dev/null -w '%{http_code} %{content_type}' "$ENDPOINT")"
[[ "$head_body" == "200 application/json; charset=utf-8" ]] && echo "ok   HEAD" || { echo "FAIL HEAD: $head_body"; failures=$((failures + 1)); }

# A plugin that fatals takes the site down, but not the health check: plugins aren't loaded.
mkdir -p "$WP/wp-content/mu-plugins"
echo '<?php throw new RuntimeException("broken mu-plugin");' > "$WP/wp-content/mu-plugins/broken.php"
site_http="$(curl -s -o /dev/null -w '%{http_code}' "$URL/")"
[[ "$site_http" == "500" ]] && echo "ok   broken mu-plugin takes the site down (500)" || { echo "FAIL site with broken mu-plugin: HTTP $site_http"; failures=$((failures + 1)); }
check "health check unaffected by a broken mu-plugin" 200 '.status == "OK"' "$ENDPOINT"
rm "$WP/wp-content/mu-plugins/broken.php"

php "$(dirname "$0")/set-db-version.php" 1000
check "pending database upgrade is a WARN" 200 '.status == "WARN" and (.checks.schema.message | startswith("Database upgrade required"))' "$ENDPOINT"
php "$(dirname "$0")/set-db-version.php"

check "verbose without a token" 200 '(.details | type) == "string"' "$ENDPOINT?verbose"
check "verbose with a wrong token" 200 '(.details | type) == "string"' -H "X-Health-Check-Token: wrong" "$ENDPOINT?verbose"
check "verbose with the token" 200 '.details.database.server_version != null and .details.wordpress.version != null' -H "X-Health-Check-Token: $WP_HEALTH_CHECK_TOKEN" "$ENDPOINT?verbose"

echo '<?php $upgrading = time();' > "$WP/.maintenance"
check "maintenance mode is a 503" 503 '.status == "FAIL" and .checks.bootstrap.message == "WordPress is in maintenance mode."' "$ENDPOINT"
check "live still answers in maintenance" 200 '.status == "OK"' "$ENDPOINT?live"
rm "$WP/.maintenance"

echo '<?php undefined_function_call();' > "$WP/wp-content/object-cache.php"
check "fatal in a drop-in is a 503 without paths" 503 '(.checks.bootstrap.message | startswith("Fatal error during bootstrap: Uncaught Error: Call to undefined function undefined_function_call() in object-cache.php:1")) and (.checks.bootstrap.message | contains("/") | not)' "$ENDPOINT"
rm "$WP/wp-content/object-cache.php"

check "recovered" 200 '.status == "OK"' "$ENDPOINT"

if [[ -n "${MYSQL_CONTAINER:-}" ]]; then
  docker stop "$MYSQL_CONTAINER" > /dev/null
  check "database down is a 503" 503 '.status == "FAIL" and (.checks.bootstrap.message | test("database"; "i"))' "$ENDPOINT"
  check "live still answers with the database down" 200 '.status == "OK"' "$ENDPOINT?live"
fi

if [[ "$failures" -gt 0 ]]; then
  echo "$failures check(s) failed."
  exit 1
fi
echo "All checks passed."
