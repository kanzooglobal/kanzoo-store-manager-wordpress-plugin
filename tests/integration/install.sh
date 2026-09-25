#!/usr/bin/env bash
#
# Build a disposable WordPress site with WooCommerce and ACF, and install the
# plugin on it from the same zip a store owner would upload.
#
# The unit tests and the browser harness stand in for WordPress. This does not:
# it is real WordPress, real WooCommerce and real ACF, running on SQLite so that
# no database server is needed, with the plugin installed from
# `bin/build-zip.sh`'s archive rather than from the working tree. What is tested
# here is what ships.
#
# Everything is fetched from GitHub (WordPress's own mirror, WooCommerce's
# release assets, ACF's public repository and the SQLite integration), so the
# same script runs on a laptop, in CI, and on a network that cannot reach
# wordpress.org.
#
# Usage:
#   WP_VERSION=7.1.2 WC_VERSION=11.1.2 ACF_VERSION=6.8.10 HPOS=on tests/integration/install.sh
#
# Prints the site directory on the last line.

set -euo pipefail

WP_VERSION="${WP_VERSION:-7.1.2}"
WC_VERSION="${WC_VERSION:-11.1.2}"
ACF_VERSION="${ACF_VERSION:-6.8.10}"
SQLITE_VERSION="${SQLITE_VERSION:-v3.0.2}"
HPOS="${HPOS:-on}"
PORT="${KZSM_IT_PORT:-8890}"

root="$( cd "$( dirname "${BASH_SOURCE[0]}" )/../.." && pwd )"
cache="${KZSM_IT_CACHE:-$root/tests/integration/.cache}"
site="${KZSM_IT_SITE:-$cache/sites/wp-$WP_VERSION-wc-$WC_VERSION-hpos-$HPOS}"

mkdir -p "$cache/downloads" "$cache/sites"

say() { printf '%s\n' "$*" >&2; }

# ---- Downloads, each fetched once ---------------------------------------------

fetch_git() {
	local url="$1" ref="$2" into="$3"

	if [[ ! -d "$into" ]]; then
		say "Fetching $url at $ref"
		git -c advice.detachedHead=false clone -q --depth 1 --branch "$ref" "$url" "$into"
	fi
}

wpcli="$cache/downloads/wp-cli.phar"

if [[ ! -f "$wpcli" ]]; then
	say "Fetching WP-CLI"
	curl -fsSL -o "$wpcli" https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
fi

fetch_git https://github.com/WordPress/WordPress.git "$WP_VERSION" "$cache/downloads/wordpress-$WP_VERSION"
fetch_git https://github.com/AdvancedCustomFields/acf.git "$ACF_VERSION" "$cache/downloads/acf-$ACF_VERSION"
fetch_git https://github.com/WordPress/sqlite-database-integration.git "$SQLITE_VERSION" "$cache/downloads/sqlite-$SQLITE_VERSION"

wc_zip="$cache/downloads/woocommerce-$WC_VERSION.zip"

if [[ ! -f "$wc_zip" ]]; then
	say "Fetching WooCommerce $WC_VERSION"
	curl -fsSL -o "$wc_zip" "https://github.com/woocommerce/woocommerce/releases/download/$WC_VERSION/woocommerce.zip"
fi

# ---- The plugin, as it ships --------------------------------------------------

"$root/bin/build-zip.sh" > /dev/null
plugin_zip="$( ls "$root"/build/kanzoo-store-manager-*.zip )"

# ---- A fresh site -------------------------------------------------------------

if [[ -z "$site" || "$site" != "$cache"/sites/* ]]; then
	say "Refusing to build a site outside $cache/sites: $site"
	exit 1
fi

rm -rf "$site"
mkdir -p "$site"

say "Building WordPress $WP_VERSION in $site"
( cd "$cache/downloads/wordpress-$WP_VERSION" && git archive HEAD ) | tar -x -C "$site"

# SQLite in place of MySQL: the plugin, its query translator, and the drop-in
# that makes WordPress use them.
sqlite_src="$cache/downloads/sqlite-$SQLITE_VERSION"
sqlite_plugin="$site/wp-content/plugins/sqlite-database-integration"

if [[ -d "$sqlite_src/packages/plugin-sqlite-database-integration" ]]; then
	cp -RL "$sqlite_src/packages/plugin-sqlite-database-integration" "$sqlite_plugin"
else
	cp -RL "$sqlite_src" "$sqlite_plugin"
fi

sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$sqlite_plugin#" -e 's#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#' \
	"$sqlite_plugin/db.copy" > "$site/wp-content/db.php"

wp() { php -d memory_limit=512M "$wpcli" --path="$site" --allow-root "$@"; }

wp config create --dbname=wordpress --dbuser=wordpress --dbpass=wordpress --skip-check --quiet --extra-php <<PHP
define( 'DB_DIR', __DIR__ . '/wp-content/database/' );
define( 'DB_FILE', 'site.sqlite' );
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', __DIR__ . '/wp-content/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'DISABLE_WP_CRON', true );
define( 'AUTOMATIC_UPDATER_DISABLED', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
PHP

wp core install --url="http://127.0.0.1:$PORT" --title="Kanzoo Test Shop" --admin_user=admin \
	--admin_password=admin-password --admin_email=admin@example.test --skip-email --quiet
wp rewrite structure '/%postname%/' --quiet

# ---- WooCommerce and ACF ------------------------------------------------------

unzip -q "$wc_zip" -d "$site/wp-content/plugins"
( cd "$cache/downloads/acf-$ACF_VERSION" && git archive HEAD ) | ( mkdir -p "$site/wp-content/plugins/advanced-custom-fields" && tar -x -C "$site/wp-content/plugins/advanced-custom-fields" )

wp plugin activate woocommerce advanced-custom-fields --quiet

wp option update woocommerce_store_address '1 Test Street' --quiet
wp option update woocommerce_store_city 'London' --quiet
wp option update woocommerce_default_country 'GB' --quiet
wp option update woocommerce_store_postcode 'SW1A 1AA' --quiet
wp option update woocommerce_currency 'GBP' --quiet
wp option update woocommerce_calc_taxes 'no' --quiet
wp option update woocommerce_coming_soon 'no' --quiet
wp option update woocommerce_onboarding_profile '{"skipped":true}' --format=json --quiet
wp option update woocommerce_cod_settings '{"enabled":"yes","title":"Cash on delivery"}' --format=json --quiet
wp eval 'WC_Install::create_pages();'

# A new WooCommerce sends the first administrator into wp-admin within 30
# seconds of activation to its setup wizard. This store is already set up,
# as a store owner's would be, so that one-off redirect is dismissed: on a
# fast machine the HTTP suite reaches wp-admin inside the 30 seconds.
wp transient delete _wc_activation_redirect --quiet

# Orders in WooCommerce's own tables, or in posts. New installs default to the
# tables; "off" moves this store back to posts, with nothing left to sync.
# Before 8.2 HPOS was an experimental feature with a switch of its own, and
# without it WooCommerce kept storing orders in posts whatever the second
# option said. Both are set; on later versions the first is ignored.
if [[ "$HPOS" == "off" ]]; then
	wp eval '
		update_option( "woocommerce_custom_orders_table_data_sync_enabled", "no" );
		update_option( "woocommerce_custom_orders_table_enabled", "no" );
	'
else
	wp eval '
		update_option( "woocommerce_feature_custom_order_tables_enabled", "yes" );
		$sync = wc_get_container()->get( Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class );
		if ( ! $sync->check_orders_table_exists() ) { $sync->create_database_tables(); }
		update_option( "woocommerce_custom_orders_table_data_sync_enabled", "no" );
		update_option( "woocommerce_custom_orders_table_enabled", "yes" );
	'
fi

# Where a new order actually goes. A run asked for HPOS that is really
# storing orders as posts would pass itself off as an HPOS test, so it stops.
stored_in="$( wp eval '
	$order = wc_create_order();
	global $wpdb;
	$table = $wpdb->prefix . "wc_orders";
	$found = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table ) ) && $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE id = %d", $order->get_id() ) );
	echo $found ? "tables" : "posts";
	$order->delete( true );
' 2> /dev/null | tail -1 )"

if [[ "$HPOS" != "off" && "$stored_in" != "tables" ]]; then
	say "HPOS was asked for, but WooCommerce $WC_VERSION stores new orders as posts here. Not testing."
	exit 1
fi

# ---- The plugin ---------------------------------------------------------------

wp plugin install "$plugin_zip" --activate --quiet
wp rewrite flush --quiet

say "WordPress $( wp core version ), WooCommerce $( wp plugin get woocommerce --field=version ), ACF $( wp plugin get advanced-custom-fields --field=version ), orders in $( wp eval 'echo Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? "HPOS tables" : "posts";' ), PHP $( php -r 'echo PHP_VERSION;' )"

echo "$site"
