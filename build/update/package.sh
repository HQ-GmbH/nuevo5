#!/usr/bin/env bash
# Builds the package nuevo5-<version>.zip for the migration from Shopware 5.7.20 and for updates, the package
# nuevo5-<version>-installation.zip for new shops, plus the description for updates from the backend (update.json), the
# migration assistant, the list of the libraries with their licences and the checksums:
#
#     bash build/update/package.sh <version> <earlier version>[:<earlier version>…] <target directory>
#
# An earlier version is the vendor directory of Shopware 5.7.20 ("composer install --no-dev" of the first commit of this
# repository), always needed, or the directory of an unpacked package of nuevo5, one for each version that can be
# updated. The updater removes the files of theirs that are gone. A version like 1.0.0-beta.1 is a pre-release.
# build/update/release.json has to be for this version: its notes are what shops show before the update.
# Needs a clone with the whole history without local changes, PHP 8.3 (PHP_BIN), Composer, zip and the version of Node.js
# in admin-app/.nvmrc. NUEVO5_TRIAL_BUILD=1 accepts another one, for packages that are not published.
# Builds from the commit that is checked out, in a temporary directory; nothing in the clone is changed.
# Without network: COMPOSER_DISABLE_NETWORK=1 npm_config_offline=true, with filled caches of Composer and npm.
# Nothing is built if the libraries have known vulnerabilities or if that cannot be checked (SECURITY.md, section 7.2);
# without network NUEVO5_AUDIT_EVIDENCE names the proof of a check of the same commit. Only NUEVO5_TRIAL_BUILD=1 skips it.
set -euo pipefail
umask 022

[ $# -eq 3 ] || { sed -n '2,17p' "$0"; exit 2; }
version=$1
IFS=: read -r -a earlier <<< "$2"
mkdir -p "$3"
target=$(cd "$3" && pwd)
repository=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
php=${PHP_BIN:-php}
composer=${COMPOSER_BIN:-$(command -v composer)}
zip=$target/nuevo5-$version.zip
install_zip=$target/nuevo5-$version-installation.zip
# The version that plugins check (compatibility in plugin.xml, assertMinimumVersion), not the one of nuevo5
base_version=5.7.20

# The same rule as in the shop
"$php" -r 'require $argv[1]; exit(Nuevo5\Components\Update\Nuevo5Version::isValid($argv[2]) ? 0 : 1);' \
    "$repository/engine/Nuevo5/Components/Update/Nuevo5Version.php" "$version" || { echo "Not a version of nuevo5: $version"; exit 2; }
for i in "${!earlier[@]}"; do
    earlier[i]=$(cd "${earlier[i]}" && pwd)
    [ -f "${earlier[i]}/autoload.php" ] || { echo "${earlier[i]} is neither a vendor directory nor a package"; exit 2; }
done
audit=$target/nuevo5-$version.audit.json
release=$repository/build/update/release.json
for file in "$zip" "$install_zip" "$audit" "$target/update.json"; do
    [ ! -e "$file" ] || { echo "$file exists already, every version needs a target directory of its own"; exit 2; }
done
[ "$(git -C "$repository" rev-parse --is-shallow-repository)" = false ] || { echo "Needs the whole history: git fetch --unshallow"; exit 2; }
[ -z "$(git -C "$repository" status --porcelain)" ] || { echo "The clone has local changes"; exit 2; }
[ "${NUEVO5_TRIAL_BUILD:-}" = 1 ] || "$php" -r 'exit((json_decode((string) file_get_contents($argv[1]), true)["version"] ?? null) === $argv[2] ? 0 : 1);' "$release" "$version" \
    || { echo "build/update/release.json is not for version $version"; exit 2; }
node_version=$(tr -d 'v[:space:]' < "$repository/admin-app/.nvmrc")
case "$(node --version)" in
    "v$node_version" | "v$node_version".*) ;;
    *)
        echo "Needs Node.js $node_version (admin-app/.nvmrc), found $(node --version)"
        [ "${NUEVO5_TRIAL_BUILD:-}" = 1 ] || exit 2
        ;;
esac

work=$(mktemp -d "${TMPDIR:-/tmp}/nuevo5-package.XXXXXX")
trap 'rm -rf "$work"' EXIT

echo "== Known vulnerabilities in the libraries"
if [ "${NUEVO5_TRIAL_BUILD:-}" = 1 ]; then
    echo "Not checked: trial build, gets no update.json and must not be published"
else
    COMPOSER_BIN=$composer "$php" "$repository/.github/scripts/dependency-audit.php" --evidence="$work/audit.json"
fi

package=$work/package
sources=$work/sources
mkdir "$package"

git clone -q "$repository" "$sources"
git -C "$sources" checkout -q --detach "$(git -C "$repository" rev-parse HEAD)"
git -C "$sources" archive HEAD | tar -x -C "$package"

echo "== Libraries"
(cd "$package" && "$php" "$composer" install --quiet --no-interaction --no-dev --optimize-autoloader)
[ -f "$package/recovery/common/vendor/autoload.php" ] || "$php" "$composer" install --quiet --no-interaction --no-dev --optimize-autoloader -d "$package/recovery/common"
# Only for the development of the libraries: settings and certificates of their tests, instructions for editors
find "$package/vendor" "$package/recovery/common/vendor" -type d \( -name .ci -o -name .github \) -prune -exec rm -rf {} +
find "$package/vendor" "$package/recovery/common/vendor" -type f -name AGENTS.md -delete

echo "== Backend and scripts of the themes"
(cd "$sources/admin-app" && npm ci --no-audit --no-fund --loglevel=error && npm run --silent build)
rm -rf "$package/web/admin"
cp -R "$sources/web/admin" "$package/web/admin"
# Minified copies of the scripts of the themes: built, not in Git
(cd "$sources" && git ls-files --others --ignored --exclude-standard themes) | while IFS= read -r file; do
    mkdir -p "$package/$(dirname "$file")"
    cp "$sources/$file" "$package/$file"
done

echo "== Version, migrations, texts"
revision=$(TZ=UTC git -C "$sources" show -s --format=%cd --date=format-local:%Y%m%d%H%M HEAD)
replace() { # file, placeholder, value
    grep -q "$2" "$package/$1" || { echo "$1 does not contain $2"; exit 1; }
    sed -i.bak "s/$2/$3/" "$package/$1"
    rm "$package/$1.bak"
}
replace engine/Nuevo5/Components/Update/Nuevo5Version.php ___NUEVO5_VERSION___ "$version"
replace engine/Shopware/Kernel.php ___VERSION___ "$base_version"
replace engine/Shopware/Kernel.php ___VERSION_TEXT___ ""
replace engine/Shopware/Kernel.php ___REVISION___ "$revision"
printf '%s\n' "$version" > "$package/recovery/install/data/version"
assets=$package/update-assets
mkdir "$assets"
printf '%s\n' "$version" > "$assets/version"
cp -R "$package/_sql/migrations" "$assets/migrations"
(cd "$package" && "$php" bin/console sw:snippets:to:sql --include-default-plugins -f "$assets/snippets.sql" > /dev/null)
[ -s "$assets/snippets.sql" ] || { echo "No texts were exported"; exit 1; }
(cd "$package" && find var/cache -mindepth 1 -maxdepth 1 -type d -exec rm -rf {} +)

echo "== Licences and checksums"
cp -R "$package/vendor/." "$sources/vendor/"
"$php" "$sources/.github/scripts/sbom.php" notices "$package/THIRD-PARTY-LICENSES.txt"
# The shop compares its files with them before an update (FileIntegrity): only code, which nobody has to change
(cd "$package" && find shopware.php autoload.php bin engine themes vendor web/admin -type f -exec "$php" -r '
    foreach (array_slice($argv, 1) as $file) { echo md5_file($file), "  ", $file, "\n"; }' {} + | LC_ALL=C sort -k 2) > "$work/md5sums"
mv "$work/md5sums" "$package/engine/Shopware/Components/Check/Data/Files.md5sums"

echo "== Deleted files"
(cd "$package" && find . -type f | sed 's|^\./||' | LC_ALL=C sort) > "$work/files.txt"
{
    "$php" "$sources/.github/deleted_files.php" --input="$sources"
    for directory in "${earlier[@]}"; do
        if [ -f "$directory/shopware.php" ]; then
            # Data of the operator never belongs into the list, even if a package had placeholders there
            (cd "$directory" && find . -type f | sed 's|^\./||' | grep -vE '^(\.htaccess$|config[^/]*\.php$|(custom|files|media|var|update-assets|_sql/migrations|engine/Shopware/Plugins/(Community|Local))/)')
        else
            (cd "$directory" && find . -type f | sed 's|^\./|vendor/|')
        fi
    done
} | LC_ALL=C sort -u | LC_ALL=C comm -23 - "$work/files.txt" > "$assets/cleanup.txt"

echo "== Archive"
(cd "$package" && zip -q -r -X "$zip" .)
# New shops: without the files of the updater, which would show the maintenance page, but with the texts for the installer
cp "$assets/snippets.sql" "$package/recovery/install/data/sql/snippets.sql"
rm -r "$assets"
# Neither belongs into the other package, which would replace the ones of the shop. The installer fills config.php.
cp "$package/.htaccess.dist" "$package/.htaccess"
: > "$package/config.php"
(cd "$package" && zip -q -r -X "$install_zip" .)
for file in .htaccess config.php; do
    unzip -Z1 "$install_zip" "$file" > /dev/null || { echo "$file is missing in $install_zip"; exit 1; }
    ! unzip -Z1 "$zip" "$file" > /dev/null 2>&1 || { echo "$file must not be in $zip"; exit 1; }
done
if [ -f "$work/audit.json" ]; then
    "$php" "$repository/.github/scripts/dependency-audit.php" --bind="$work/audit.json" "$zip" "$install_zip"
    cp "$work/audit.json" "$audit"
    "$php" "$repository/build/update/update.php" describe "$zip" "$release"
fi
cp "$sources/sbom/composer.cdx.json" "$package/THIRD-PARTY-LICENSES.txt" "$target/"
cp "$sources/tools/umstieg/nuevo5-umstieg.php" "$sources/tools/umstiegs-check/nuevo5-umstiegs-check.php" "$target/"
# The assistant applies the same checks to the package before it changes anything
"$php" -r 'require $argv[1]; print_r(Nuevo5\Umstieg\Package::check($argv[2]));' "$target/nuevo5-umstieg.php" "$zip"
(
    cd "$target"
    files=("nuevo5-$version.zip" "nuevo5-$version-installation.zip" nuevo5-umstieg.php nuevo5-umstiegs-check.php composer.cdx.json THIRD-PARTY-LICENSES.txt)
    [ ! -f update.json ] || files+=(update.json)
    if command -v sha256sum > /dev/null; then sha256sum "${files[@]}"; else shasum -a 256 "${files[@]}"; fi | tee "nuevo5-$version.sha256"
)
