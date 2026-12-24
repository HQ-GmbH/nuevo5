#!/usr/bin/env bash
# Checks the release archive (git archive, .gitattributes export-ignore): the top-level build/
# folder stays out, while nested build/ folders that are source code (e.g. admin-app/build/) stay in,
# every script composer.json runs is included, and so are the files of the Admin API modules and the open
# change notices (changelog.d/); relative links lead to files of the archive.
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

# Admin API: the service file and the guide page of every module; change notices not yet in CHANGELOG.md.
while IFS= read -r file; do
    if ! grep -qxF "${file}" "$list"; then
        echo "::error::${file} is missing from the release archive; check the export-ignore rules in .gitattributes."
        failed=1
    fi
done < <(git ls-files 'engine/Shopware/Components/DependencyInjection/admin-api/*.xml' 'docs/admin-api/*.md' 'changelog.d/*.md' | grep -vxF 'changelog.d/README.md')

# Tools that work on files outside of the archive, and descriptions for the development.
if grep -qE '^(tools/(admin-api|changelog|plugin-api)|docs/(backend|plugins))/.' "$list"; then
    echo "::error::tools/admin-api/, tools/changelog/, tools/plugin-api/, docs/backend/ and docs/plugins/ must not be part of the release archive."
    failed=1
fi

# Plugin SDK: only the types admin-app/ needs for its build, and their license.
if [ "$(grep '^plugin-sdk/.*[^/]$' "$list" | LC_ALL=C sort)" != "$(printf 'plugin-sdk/admin/LICENSE\nplugin-sdk/admin/index.d.ts')" ]; then
    echo "::error::The release archive must contain plugin-sdk/admin/index.d.ts and plugin-sdk/admin/LICENSE and nothing else of plugin-sdk/ (.gitattributes)."
    failed=1
fi

# Relative links must lead to a file of the archive, all others to the repository (https://github.com/...). Not checked:
# docs/admin-api/ (its README says so), CHANGELOG.md (old entries) and READMEs of included libraries.
while IFS= read -r file; do
    grep -qxF "${file}" "$list" || continue
    while IFS= read -r target; do
        path="$(dirname "$file")/${target%%#*}"
        while [[ "$path" =~ (^|/)\./ ]]; do path="${path/"${BASH_REMATCH[0]}"/${BASH_REMATCH[1]}}"; done
        while [[ "$path" =~ [^/]+/\.\./ ]]; do path="${path/"${BASH_REMATCH[0]}"/}"; done
        if ! grep -qxF -e "${path%/}" -e "${path%/}/" "$list"; then
            echo "::error::${file} links to ${target}, which is missing from the release archive; use the address in the repository."
            failed=1
        fi
    done < <(git show "HEAD:${file}" | grep -oE '\]\([^) ]+\)' | sed -E 's/^\]\((.*)\)$/\1/' | grep -vE '^([a-z]+:|#)' | sort -u)
done < <(git ls-files '*.md' | grep -vE '^(docs/admin-api/|CHANGELOG\.md$|themes/.*/vendors/)')

if [ "$failed" -ne 0 ]; then
    exit 1
fi
echo "Release archive: contents as expected."
