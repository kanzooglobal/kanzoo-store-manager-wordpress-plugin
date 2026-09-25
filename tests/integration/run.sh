#!/usr/bin/env bash
#
# Build a fresh site with install.sh and run every integration suite on it.
#
# Usage:
#   WP_VERSION=7.1.2 WC_VERSION=11.1.2 ACF_VERSION=6.8.10 HPOS=on tests/integration/run.sh
#
# Prints one line per suite and a total, and exits non-zero if any check
# failed or any suite did not finish.

set -uo pipefail

here="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
root="$( cd "$here/../.." && pwd )"
cache="${KZSM_IT_CACHE:-$root/tests/integration/.cache}"
export KZSM_IT_CACHE="$cache"

site="$( "$here/install.sh" | tail -1 )" || { echo "The site could not be built." >&2; exit 1; }
wpcli="$cache/downloads/wp-cli.phar"
port="${KZSM_IT_PORT:-8890}"

wp() { php -d memory_limit=512M "$wpcli" --path="$site" --allow-root "$@"; }

passed=0
total=0
skipped=0
failed_suites=()

record() {
	local name="$1" output="$2" status="$3"
	local summary

	printf '%s\n' "$output" | grep -E '^  FAIL ' || true
	printf '%s\n' "$output" | grep -E '^  SKIP ' || true
	printf '%s\n' "$output" | grep -E '^  (portal page|other sites)' || true
	summary="$( printf '%s\n' "$output" | grep -E '^[^ ].*: [0-9]+/[0-9]+ checks passed(, [0-9]+ skipped)?$' | tail -1 )"

	if [[ -z "$summary" ]]; then
		printf '%s\n' "$output" | tail -20
		echo "$name: did not finish"
		failed_suites+=( "$name" )
		return
	fi

	echo "$summary"

	local counts="${summary##*: }"
	passed=$(( passed + ${counts%%/*} ))
	counts="${counts#*/}"
	total=$(( total + ${counts%% *} ))

	if [[ "$summary" =~ ,\ ([0-9]+)\ skipped$ ]]; then
		skipped=$(( skipped + BASH_REMATCH[1] ))
	fi

	[[ "$status" -eq 0 ]] || failed_suites+=( "$name" )
}

run_wp_suite() {
	local file="$1"; shift
	local output status

	output="$( wp eval-file "$here/suites/$file" "$@" 2>&1 )"
	status=$?
	record "$file $*" "$output" "$status"
}

run_wp_suite install.php
run_wp_suite products.php
run_wp_suite acf.php setup
run_wp_suite acf.php before
run_wp_suite acf.php after
run_wp_suite acf.php reach
run_wp_suite orders.php
run_wp_suite coupons.php
run_wp_suite inventory.php
run_wp_suite reports.php
run_wp_suite routes.php

# Over HTTP, through a real web server: sign-in, nonces, wp-admin, uploads and
# checkout are request-level behaviour that a call inside WordPress skips.
server_log="$site/wp-content/server.log"

# KZSM_IT_SERVER_GDB runs the server under gdb, so that if PHP crashes the
# log ends with where, in PHP's own code, it did.
if [[ -n "${KZSM_IT_SERVER_GDB:-}" ]] && command -v gdb > /dev/null; then
	gdb -q -batch -ex run -ex 'bt 40' -ex 'info symbol $pc' --args "$( command -v php )" -S "127.0.0.1:$port" -t "$site" "$here/router.php" > "$server_log" 2>&1 &
else
	php -S "127.0.0.1:$port" -t "$site" "$here/router.php" > "$server_log" 2>&1 &
fi
server=$!
trap 'kill "$server" 2> /dev/null' EXIT

for _ in $( seq 1 50 ); do
	curl -sf -o /dev/null "http://127.0.0.1:$port/wp-login.php" && break
	sleep 0.2
done

output="$( KZSM_IT_URL="http://127.0.0.1:$port" KZSM_IT_SITE="$site" php "$here/suites/http.php" 2>&1 )"
record http.php "$output" $?

# PHP's built-in web server can itself crash. Every check after that fails
# with no answer at all, which would otherwise read as the plugin failing.
if ! kill -0 "$server" 2> /dev/null; then
	echo "The web server stopped during the HTTP suite. The end of its log:"
	grep -v -E '^\[.*\] 127\.0\.0\.1:[0-9]+ (Accepted|Closing)$' "$server_log" | tail -60
	failed_suites+=( "web server" )
fi

if [[ -n "${KZSM_IT_BROWSER:-}" ]]; then
	output="$( cd "$root/tests/browser" && KZSM_IT_URL="http://127.0.0.1:$port" node "$here/suites/browser.js" 2>&1 )"
	record browser.js "$output" $?
fi

# Anything that went wrong in the plugin's own code while the suites ran:
# an error raised in one of its files, or a database error from a query it
# made. An error elsewhere that merely has the plugin further up its call
# stack — WooCommerce sending an email after the portal changed an order's
# status, say — is WooCommerce's, and is not counted here.
plugin_log="$( php "$here/plugin-log.php" "$site/wp-content/debug.log" )"

if [[ -n "$plugin_log" ]]; then
	echo "The plugin wrote to the PHP error log:"
	printf '%s\n' "$plugin_log" | head -20
	failed_suites+=( "debug.log" )
fi

echo
echo "Integration ($( wp core version ) / WooCommerce $( wp plugin get woocommerce --field=version ) / ACF $( wp plugin get advanced-custom-fields --field=version ) / HPOS ${HPOS:-on} / PHP $( php -r 'echo PHP_VERSION;' )): $passed/$total checks passed$( [[ $skipped -gt 0 ]] && echo ", $skipped skipped" )"

if [[ ${#failed_suites[@]} -gt 0 ]]; then
	echo "Failed: ${failed_suites[*]}"
	exit 1
fi
