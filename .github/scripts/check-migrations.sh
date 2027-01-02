#!/usr/bin/env bash
# Checks _sql/migrations against the latest release of nuevo5: shops run only migrations with a higher number than the
# last one they have run (Shopware\Components\Migrations\Manager::getMigrationsForVersion). A new migration therefore
# needs a higher number than all released ones, and a released one must neither change nor disappear. Of two migrations
# with the same number the updater runs only one, without a message.
# A release is a tag that HEAD contains, named like the version (1.0.0-beta.1, v1.0.0, nuevo5-1.0.0). Tags of Shopware 5
# do not count: their commits do not contain nuevo5.
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
set -euo pipefail

# Names with umlauts as they are, not quoted
git() { command git -c core.quotePath=false "$@"; }
# Numbers of the migrations of a commit or tag, in ascending order
numbers() { git ls-tree --name-only "$1:_sql/migrations" | sed -nE 's/^0*([0-9]+)-.+\.php$/\1/p' | sort -n; }

cd "$(git rev-parse --show-toplevel)"

if [ "$(git rev-parse --is-shallow-repository)" != false ]; then
    echo "::error::The check of the migrations needs the whole history with tags (actions/checkout with fetch-depth: 0)."
    exit 1
fi

failed=0
while IFS= read -r number; do
    echo "::error::Several migrations have the number ${number}: shops would run only one of them"
    failed=1
done < <(numbers HEAD | uniq -d)

release=""
while IFS= read -r tag; do
    if [[ "$tag" =~ ^(nuevo5-)?v?[0-9]+(\.[0-9]+){1,3}(-(alpha|beta|rc)\.?[0-9]+)?$ ]] \
        && git cat-file -e "refs/tags/$tag:engine/Nuevo5/Components/Update/Nuevo5Version.php" 2>/dev/null; then
        release="$tag"
        break
    fi
done < <(git tag --list --merged HEAD --sort=-creatordate)

if [ -z "$release" ]; then
    echo "Migrations not compared: there is no version tag of nuevo5 yet."
    exit "$failed"
fi

highest=$(numbers "refs/tags/$release" | tail -n 1)
while IFS=$'\t' read -r status file; do
    [[ "$file" =~ ^_sql/migrations/0*([0-9]+)-[^/]+\.php$ ]] || continue
    if [ "$status" != A ]; then
        echo "::error file=${file}::Released with ${release}: change nothing here, add a new migration"
        failed=1
    elif [ "${BASH_REMATCH[1]}" -le "$highest" ]; then
        echo "::error file=${file}::Shops with ${release} would skip this migration: it needs a number above ${highest}"
        failed=1
    fi
done < <(git diff --name-status --no-renames "refs/tags/$release" HEAD -- _sql/migrations)

[ "$failed" -eq 0 ] || exit 1
echo "Migrations OK (release ${release}, highest number ${highest})."
