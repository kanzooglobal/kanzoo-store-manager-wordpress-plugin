#!/usr/bin/env bash
#
# Build the installable plugin archive.
#
# A WordPress plugin is installed by uploading a zip, and what goes in that zip
# is not the repository. The repository carries a test suite, a browser harness,
# developer tooling and a Composer `vendor/` directory of development
# dependencies — none of which a live store should ever receive, and which
# together are orders of magnitude larger than the plugin itself.
#
# So the contents are listed explicitly rather than filtered by exclusion: a new
# development directory added later cannot accidentally ship, because anything
# not named here simply is not copied.
#
# The archive is then checked before it is handed over. Building something that
# cannot be installed is worse than not building it, because the failure appears
# on the client's site rather than here.

set -euo pipefail

root="$( cd "$( dirname "${BASH_SOURCE[0]}" )/.." && pwd )"
slug="kanzoo-store-manager"
version="$( sed -n 's/^ \* Version: *\([0-9.]*\).*/\1/p' "$root/$slug.php" | head -1 )"

if [[ -z "$version" ]]; then
	echo "Could not read the version from the plugin header." >&2
	exit 1
fi

staging="$root/build/$slug"
archive="$root/build/$slug-$version.zip"

rm -rf "$root/build"
mkdir -p "$staging"

# Everything a running site needs, and nothing else.
ships=(
	"$slug.php"
	uninstall.php
	readme.txt
	includes
	integrations
	modules
	templates
	assets
	languages
	docs
)

for item in "${ships[@]}"; do
	if [[ ! -e "$root/$item" ]]; then
		echo "Missing from the working tree: $item" >&2
		exit 1
	fi

	cp -R "$root/$item" "$staging/"
done

# ---- Check the archive before anyone installs it ---------------------------

fail() { echo "  FAILED: $1" >&2; exit 1; }

echo "Checking the staged plugin"

[[ -f "$staging/$slug.php" ]] || fail "the plugin's entry point is missing"
[[ -f "$staging/uninstall.php" ]] || fail "uninstall.php is missing"
[[ -f "$staging/languages/$slug.pot" ]] || fail "the translation template is missing"

for unwanted in vendor tests bin node_modules composer.json composer.lock phpcs.xml.dist phpunit.xml.dist .github; do
	[[ -e "$staging/$unwanted" ]] && fail "$unwanted would be shipped to a live site"
done

echo "  ok: only the plugin itself is staged"

# Every PHP file has to at least parse, or activation is a white screen.
while IFS= read -r file; do
	php -l "$file" > /dev/null || fail "$file does not parse"
done < <( find "$staging" -name '*.php' )

echo "  ok: every PHP file parses"

# The autoloader resolves paths relative to the plugin directory, so it has to
# be exercised against the staged copy, not the working tree.
php -r '
	define( "ABSPATH", "/" );
	define( "KZSM_PLUGIN_DIR", $argv[1] . "/" );
	require KZSM_PLUGIN_DIR . "includes/Autoloader.php";
	Kanzoo\StoreManager\Autoloader::register();

	$missing = array();
	$files   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $argv[1] ) );

	foreach ( $files as $file ) {
		if ( $file->isDir() || "php" !== $file->getExtension() ) {
			continue;
		}

		$source = (string) file_get_contents( $file->getPathname() );

		if ( ! preg_match( "/^namespace\s+([^;]+);/m", $source, $ns ) ) {
			continue;
		}

		if ( ! preg_match( "/^(?:final\s+|abstract\s+)?(?:class|interface|trait)\s+(\w+)/m", $source, $name ) ) {
			continue;
		}

		$class = trim( $ns[1] ) . "\\" . $name[1];

		if ( ! class_exists( $class ) && ! interface_exists( $class ) && ! trait_exists( $class ) ) {
			$missing[] = $class;
		}
	}

	if ( $missing ) {
		fwrite( STDERR, "Classes the autoloader cannot find in the archive: " . implode( ", ", $missing ) . "\n" );
		exit( 1 );
	}
' "$staging" || fail "the archive contains classes the autoloader cannot find"

echo "  ok: every class loads from the archive"

# ---- Package ---------------------------------------------------------------

( cd "$root/build" && zip -rq "$archive" "$slug" -x '*.DS_Store' )

rm -rf "$staging"

printf '\n%s\n%s\n' "$archive" "$( du -h "$archive" | cut -f1 ) — upload this under Plugins → Add New → Upload Plugin."
