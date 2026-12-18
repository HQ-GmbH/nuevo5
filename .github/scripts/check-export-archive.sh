#!/usr/bin/env bash
# Checks the release archive (git archive, .gitattributes export-ignore): the top-level build/
# folder stays out, while nested build/ folders that are source code (e.g. admin-app/build/) stay in,
# and every script composer.json runs is included.
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

list="$(mktemp)"
trap 'rm -f "$list"' EXIT
git archive --format=tar HEAD | tar -tf - > "$list"

failed=0
if grep -q '^build/' "$list"; then
    echo "::error::The top-level build/ folder must not be part of the release archive (.gitattributes: /build/ export-ignore)."
    failed=1
fi

# Every tracked build/ folder below the top level must reach the archive.
while IFS= read -r dir; do
    if ! grep -q "^${dir}/" "$list"; then
        echo "::error::${dir}/ is missing from the release archive; check the export-ignore rules in .gitattributes."
        failed=1
    fi
done < <(git ls-files | grep -E '^.+/build/' | grep -vE '^(vendor|tests)/|/tests/' | sed -E 's#^(.+/build)/.*#\1#' | sort -u)

# Every script that composer.json runs (scripts section) must reach the archive, because
# composer install runs in the unpacked archive too.
while IFS= read -r script; do
    if ! grep -qx "${script}" "$list"; then
        echo "::error::${script} is run by composer.json but missing from the release archive."
        failed=1
    fi
done < <(grep -oE '"\./[^" ]+\.sh' composer.json | sed 's#^"\./##' | sort -u)

if [ "$failed" -ne 0 ]; then
    exit 1
fi
echo "Release archive: build/ folders as expected."
