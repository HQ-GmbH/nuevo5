#!/usr/bin/env bash
# Builds the package nuevo5-<version>.zip for the migration from Shopware 5.7.20 and for updates, plus the migration
# assistant and the checksums:
#
#     bash build/update/package.sh <version> <vendor directory of the previous release> <target directory>
#
# The previous release of the first package is Shopware 5.7.20 ("composer install --no-dev" of the first commit of this
# repository). Needs a clone with the whole history without local changes, PHP 8.3 (PHP_BIN), Composer, Node.js and zip.
# Builds from the commit that is checked out, in a temporary directory; nothing in the clone is changed.
# Without network: COMPOSER_DISABLE_NETWORK=1 npm_config_offline=true, with filled caches of Composer and npm.
set -euo pipefail
umask 022

[ $# -eq 3 ] || { sed -n '2,12p' "$0"; exit 2; }
version=$1
previous=$(cd "$2" && pwd)
mkdir -p "$3"
target=$(cd "$3" && pwd)
repository=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
php=${PHP_BIN:-php}
composer=${COMPOSER_BIN:-$(command -v composer)}
zip=$target/nuevo5-$version.zip

[[ $version =~ ^[0-9]+(\.[0-9]+){1,3}(-(alpha|beta|rc)\.?[0-9]+)?$ ]] || { echo "Not a version of nuevo5: $version"; exit 2; }
[ -f "$previous/autoload.php" ] || { echo "$previous is no vendor directory"; exit 2; }
[ ! -e "$zip" ] || { echo "$zip exists already"; exit 2; }
[ "$(git -C "$repository" rev-parse --is-shallow-repository)" = false ] || { echo "Needs the whole history: git fetch --unshallow"; exit 2; }
[ -z "$(git -C "$repository" status --porcelain)" ] || { echo "The clone has local changes"; exit 2; }

work=$(mktemp -d "${TMPDIR:-/tmp}/nuevo5-package.XXXXXX")
trap 'rm -rf "$work"' EXIT
package=$work/package
sources=$work/sources
mkdir "$package"

git clone -q "$repository" "$sources"
git -C "$sources" checkout -q --detach "$(git -C "$repository" rev-parse HEAD)"
git -C "$sources" archive HEAD | tar -x -C "$package"

echo "== Libraries"
(cd "$package" && "$php" "$composer" install --quiet --no-interaction --no-dev --optimize-autoloader)
[ -f "$package/recovery/common/vendor/autoload.php" ] || "$php" "$composer" install --quiet --no-interaction --no-dev --optimize-autoloader -d "$package/recovery/common"

echo "== Backend and scripts of the themes"
(cd "$sources/admin-app" && npm ci --no-audit --no-fund --loglevel=error && npm run --silent build)
rm -rf "$package/web/admin"
cp -R "$sources/web/admin" "$package/web/admin"
# Minified copies of the scripts of the themes: built, not in Git
(cd "$sources" && git ls-files --others --ignored --exclude-standard themes) | while IFS= read -r file; do
    mkdir -p "$package/$(dirname "$file")"
    cp "$sources/$file" "$package/$file"
done

echo "== Version, migrations, texts, deleted files"
sed -i.bak "s/___NUEVO5_VERSION___/$version/" "$package/engine/Nuevo5/Components/Update/Nuevo5Version.php"
rm "$package/engine/Nuevo5/Components/Update/Nuevo5Version.php.bak"
assets=$package/update-assets
mkdir "$assets"
printf '%s\n' "$version" > "$assets/version"
cp -R "$package/_sql/migrations" "$assets/migrations"
(cd "$package" && "$php" bin/console sw:snippets:to:sql --include-default-plugins -f "$assets/snippets.sql" > /dev/null)
[ -s "$assets/snippets.sql" ] || { echo "No texts were exported"; exit 1; }
find "$package/var/cache" -mindepth 1 -maxdepth 1 -type d -exec rm -rf {} +
(cd "$package" && find . -type f | sed 's|^\./||' | LC_ALL=C sort) > "$work/files.txt"
{
    "$php" "$sources/.github/deleted_files.php" --input="$sources"
    (cd "$(dirname "$previous")" && find "$(basename "$previous")" -type f | sed 's|^[^/]*/|vendor/|')
} | LC_ALL=C sort -u | LC_ALL=C comm -23 - "$work/files.txt" > "$assets/cleanup.txt"

echo "== Archive"
(cd "$package" && zip -q -r -X "$zip" .)
cp "$sources/tools/umstieg/nuevo5-umstieg.php" "$sources/tools/umstiegs-check/nuevo5-umstiegs-check.php" "$target/"
# The assistant applies the same checks to the package before it changes anything
"$php" -r 'require $argv[1]; print_r(Nuevo5\Umstieg\Package::check($argv[2]));' "$target/nuevo5-umstieg.php" "$zip"
(cd "$target" && { command -v sha256sum > /dev/null && sha256sum "nuevo5-$version.zip" ./*.php || shasum -a 256 "nuevo5-$version.zip" ./*.php; } | sed 's|\./||' | tee "nuevo5-$version.sha256")
