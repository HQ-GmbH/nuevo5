#!/bin/bash
DIR="$(cd "$(dirname "$0")" && pwd)"

## Guard against empty $DIR
if [[ "$DIR" != */cache ]]; then
    echo "Could not detect working directory."
    exit 1
fi

## By name, not with "..": this directory may be a link
ROOT="$(dirname "$(dirname "$DIR")")"

echo "Clearing caches"

## A directory of its own for each call: an interrupted call or one at the same time must not get in the way
OLD="$(mktemp -d "$DIR/delete.XXXXXX")" || exit 1
OWNER=""

## True for a mount point and for a directory with one below it
has_mount() {
    local MOUNT REAL
    REAL="$(cd "$1" && pwd -P)" || return 1
    while read -r _ _ _ _ MOUNT _; do
        [[ "$(printf '%b' "$MOUNT")/" == "$REAL/"* ]] && return 0
    done < <(cat /proc/self/mountinfo 2> /dev/null)
    return 1
}

while IFS= read -r -d '' ENTRY; do
    [[ "$ENTRY" == *.sw_bak ]] || OWNER="$(stat -L -c '%u:%g' "$ENTRY" 2> /dev/null || stat -L -f '%u:%g' "$ENTRY" 2> /dev/null || echo "$OWNER")"
    if [[ -L "$ENTRY" ]] || has_mount "$ENTRY"; then
        ## A link or mount point stays, only its content is deleted
        find "$ENTRY/" -mindepth 1 -delete 2> /dev/null
    else
        mv "$ENTRY" "$OLD/"
    fi
done < <(find "$DIR" -mindepth 1 -maxdepth 1 \( -type d -o -type l \) ! -name delete ! -name 'delete.*' ! -name phpstan -print0)

rm -f "$ROOT"/web/cache/*.js
rm -f "$ROOT"/web/cache/*.css
rm -f "$ROOT"/web/cache/*.txt

"$ROOT/bin/console" sw:generate:attributes
STATUS=$?

## Called as root: the web server must be able to write to the new cache
if [[ "$(id -u)" == 0 && -n "$OWNER" ]]; then
    find "$DIR" -mindepth 1 -maxdepth 1 \( -type d -o -type l \) ! -name delete ! -name 'delete.*' ! -name phpstan -exec chown -RH "$OWNER" {} +
fi

rm -Rf "$OLD" "$DIR/delete"
find "$DIR" -mindepth 1 -maxdepth 1 -type d -name 'delete.*' -mmin +60 -exec rm -Rf {} +

exit $STATUS
