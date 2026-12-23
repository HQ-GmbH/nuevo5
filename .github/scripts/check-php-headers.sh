#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Checks the license headers (CONTRIBUTING.md, sections 5.2 and 5.4):
#  - PHP files added since the upstream base carry the project header with the SPDX identifier
#    LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception (or an unchanged upstream header),
#  - upstream PHP files changed since the base carry the modification notice (AGPLv3 section 5 a),
#  - no file of any type added since the base carries the project header with the former
#    identifier AGPL-3.0-only (replaced on 2026-12-12, see license.txt and LICENSES/),
#  - every file below plugin-sdk/ names the license of its folder and no other one (plugin-sdk/README.md).
# Replaces the php-cs-fixer rule "header_comment", which enforced the unmodified upstream header.
set -euo pipefail

# The root commit of this repository is the unchanged import of Shopware 5.7.20 (tag v5.7.20).
base="${HEADER_CHECK_BASE:-$(git rev-list --max-parents=0 HEAD | tail -n 1)}"
paths=(_sql/migrations engine/Nuevo5 engine/Shopware tests recovery themes/Frontend tools)
notice="Modified by the nuevo5 project"
spdx="SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception"
# Assembled from two parts so that this script does not match its own pattern.
old_spdx="SPDX-License-Identifier: ""AGPL-3.0-only"
project="HQ GmbH and contributors"
upstream="Copyright (c) shopware AG"
failed=0

# Only the leading comment block matters: the first 40 lines are enough for every header.
head_of() { head -n 40 "$1"; }

while IFS=$'\t' read -r status file; do
    case "$file" in
        *.php) ;;
        *) continue ;;
    esac
    case "$file" in
        */Plugins/Community/*|*/Plugins/Local/*|*/vendor/*|*/install/templates/*|*/update/templates/*) continue ;;
    esac
    [ -f "$file" ] || continue

    if [ "$status" = "A" ]; then
        if ! head_of "$file" | grep -qF "$spdx" && ! head_of "$file" | grep -qF "$upstream"; then
            echo "::error file=${file}::New file without project header (${spdx}), see CONTRIBUTING.md 5.4"
            failed=1
        fi
    elif head_of "$file" | grep -qF "$upstream" && ! head_of "$file" | grep -qF "$notice"; then
        echo "::error file=${file}::Changed upstream file without modification notice, see CONTRIBUTING.md 5.2"
        failed=1
    fi
done < <(git diff --name-status --no-renames --diff-filter=AM "$base" -- "${paths[@]}")

# Project headers of all file types (PHP, JavaScript, shell, Smarty, XML, Markdown …) added since the base
# must not use the former identifier. Plain "AGPL-3.0-only" without the project header (e.g. third-party
# files under their own license) is not affected.
while IFS= read -r file; do
    case "$file" in
        vendor/*|*/vendor/*|*/node_modules/*|*/Plugins/Community/*|*/Plugins/Local/*) continue ;;
    esac
    [ -f "$file" ] || continue
    if head_of "$file" | grep -qF "$project" && head_of "$file" | grep -qE "${old_spdx}([^-]|$)"; then
        echo "::error file=${file}::New file with the former identifier AGPL-3.0-only; use ${spdx#SPDX-License-Identifier: }, see CONTRIBUTING.md 5.4"
        failed=1
    fi
done < <(git diff --name-only --no-renames --diff-filter=A "$base")

# Plugin SDK: folders with their own license, so that vendors may copy the files. Files without comments are left out,
# package.json names the license in its field.
while IFS= read -r file; do
    [ -f "$file" ] || continue
    case "$file" in
        plugin-sdk/admin/*|plugin-sdk/webhook/*) license=MIT ;;
        plugin-sdk/templates/*|plugin-sdk/examples/*) license=MIT-0 ;;
        plugin-sdk/api/*|plugin-sdk/README.md) license="${spdx#SPDX-License-Identifier: }" ;;
        *)
            echo "::error file=${file}::No license is set for this place, see plugin-sdk/README.md"
            failed=1
            continue
            ;;
    esac
    case "$file" in
        */package.json)
            if ! grep -qE "^ *\"license\": \"${license}\",?$" "$file"; then
                echo "::error file=${file}::The field license must be ${license}, see plugin-sdk/README.md"
                failed=1
            fi
            continue
            ;;
        */LICENSE|*.json|*.svg|*.png|*.webp|*.jpg|*.woff2) continue ;;
    esac
    found="$(head_of "$file" | sed -nE 's/.*SPDX-License-Identifier: ([A-Za-z0-9.-]+).*/\1/p')"
    if [ "$found" != "$license" ]; then
        echo "::error file=${file}::Needs exactly one line SPDX-License-Identifier: ${license}, see plugin-sdk/README.md"
        failed=1
    fi
done < <(git ls-files plugin-sdk)

if [ "$failed" -ne 0 ]; then
    exit 1
fi
echo "License headers OK (base ${base})."
