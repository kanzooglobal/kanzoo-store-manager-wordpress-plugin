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
# The whole version, a release candidate's suffix included: a candidate
# named as the release it leads to would be mistaken for it.
version="$( sed -n 's/^ \* Version: *\([0-9A-Za-z.-]*\).*/\1/p' "$root/$slug.php" | head -1 )"

if [[ -z "$version" ]]; then
	echo "Could not read the version from the plugin header." >&2
	exit 1
fi

staging="$root/build/$slug"
archive="$root/build/$slug-$version.zip"

rm -rf "$root/build"
mkdir -p "$staging"

# Everything a running site needs, and nothing else.
#
# Only the two guides written for the people running the site ship. The rest
# of docs/ is for whoever works on the plugin: the developer guide, the test
# plan, the roadmap and the pre-build architecture report, which is an
# internal record and describes the plugin's risks in detail.
ships=(
	"$slug.php"
	uninstall.php
	readme.txt
	includes
	integrations/Acf
	modules
	templates
	assets
	languages
	docs/ADMINISTRATOR.md
	docs/ACF-SUPPORT.md
)

for item in "${ships[@]}"; do
	if [[ ! -e "$root/$item" ]]; then
		echo "Missing from the working tree: $item" >&2
		exit 1
	fi

	mkdir -p "$staging/$( dirname "$item" )"
	cp -R "$root/$item" "$staging/$item"
done

# ---- Check the archive before anyone installs it ---------------------------

fail() { echo "  FAILED: $1" >&2; exit 1; }

echo "Checking the staged plugin"

[[ -f "$staging/$slug.php" ]] || fail "the plugin's entry point is missing"
[[ -f "$staging/uninstall.php" ]] || fail "uninstall.php is missing"
[[ -f "$staging/languages/$slug.pot" ]] || fail "the translation template is missing"

for unwanted in vendor tests bin node_modules composer.json composer.lock phpcs.xml.dist phpunit.xml.dist .github .git build \
	docs/DEVELOPER.md docs/TESTING.md docs/ROADMAP.md docs/ARCHITECTURE-REPORT.md; do
	[[ -e "$staging/$unwanted" ]] && fail "$unwanted would be shipped to a live site"
done

# Files that have no business on a live site whatever directory they end up
# in: version control, editor and OS litter, environment files, database
# dumps, logs, archives, screenshots, and notes written for developers.
stray="$( find "$staging" \( -name '.*' -o -name '*.zip' -o -name 'README.md' -o -name '*.sql' -o -name '*.sql.gz' -o -name '*.log' \
	-o -name '*.png' -o -name '*.jpg' -o -name '*.jpeg' -o -name '*.bak' -o -name '*.orig' -o -name '*.swp' \
	-o -name 'Thumbs.db' -o -name '*.map' \) -print )"
[[ -z "$stray" ]] || fail "these would be shipped to a live site: $stray"

# And only the kinds of file a plugin is made of. Anything else — an archive,
# a video, a design file, an image format the plugin has no use for — fails
# the build rather than being shipped, and has to be let in here on purpose.
unexpected="$( find "$staging" -type f ! \( -name '*.php' -o -name '*.js' -o -name '*.css' -o -name '*.svg' \
	-o -name '*.pot' -o -name '*.po' -o -name '*.mo' -o -name '*.json' -o -name '*.txt' -o -name '*.md' \) -print )"
[[ -z "$unexpected" ]] || fail "these are not a kind of file the plugin ships: $unexpected"

# Anything shaped like a credential. None should exist anywhere in the
# repository; this is the last place one could be stopped on its way out.
if grep -rIlE -- '-----BEGIN [A-Z ]*PRIVATE KEY-----|\b(ck|cs)_[0-9a-f]{40}\b|AKIA[0-9A-Z]{16}|gh[pousr]_[A-Za-z0-9]{36}|xox[baprs]-[A-Za-z0-9-]{10,}' "$staging"; then
	fail "the files above contain something shaped like a credential"
fi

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

# The same commit always builds the same zip, byte for byte, so anyone holding
# a release can rebuild it from its tag and compare checksums. A zip records
# each file's time and permissions, so both are fixed: every file carries the
# time of the commit being built, files are 644 and directories 755, entries
# are added in sorted order, and nothing specific to this machine (owner,
# extra timestamps) is stored.
stamp="${SOURCE_DATE_EPOCH:-$( git -C "$root" log -1 --format=%ct 2> /dev/null || echo 315532800 )}"

find "$staging" -type d -exec chmod 755 {} +
find "$staging" -type f -exec chmod 644 {} +
find "$staging" -exec touch -h -d "@$stamp" {} +

( cd "$root/build" && find "$slug" -print | LC_ALL=C sort | TZ=UTC zip -qX -@ "$archive" )

rm -rf "$staging"

printf '\n%s\n%s\n%s\n' "$archive" "$( du -h "$archive" | cut -f1 ) — upload this under Plugins → Add New Plugin → Upload Plugin." "SHA-256 $( sha256sum "$archive" | cut -d' ' -f1 )"
