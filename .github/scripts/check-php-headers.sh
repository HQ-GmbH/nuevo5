#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: AGPL-3.0-only
#
# Checks the license headers of PHP files (CONTRIBUTING.md, sections 5.2 and 5.4):
#  - files added since the upstream base carry the project header with an SPDX identifier,
#  - upstream files changed since the base carry the modification notice (AGPLv3 section 5 a).
# Replaces the php-cs-fixer rule "header_comment", which enforced the unmodified upstream header.
set -euo pipefail

# The root commit of this repository is the unchanged import of Shopware 5.7.20 (tag v5.7.20).
base="${HEADER_CHECK_BASE:-$(git rev-list --max-parents=0 HEAD | tail -n 1)}"
paths=(_sql/migrations engine/Nuevo5 engine/Shopware tests recovery themes/Frontend)
notice="Modified by the nuevo5 project"
spdx="SPDX-License-Identifier: AGPL-3.0-only"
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

if [ "$failed" -ne 0 ]; then
    exit 1
fi
echo "PHP license headers OK (base ${base})."
