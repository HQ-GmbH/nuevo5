#!/usr/bin/env bash
# Checks that every embedded third-party directory is listed in THIRD-PARTY-NOTICES.md.
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
set -euo pipefail

notices="THIRD-PARTY-NOTICES.md"
vendors="themes/Frontend/Responsive/frontend/_public/vendors"
missing=0

check() {
    local needle="$1"
    if ! grep -qF "\`${needle}\`" "$notices"; then
        echo "::error file=${notices}::Missing entry for ${2}"
        missing=1
    fi
}

for dir in engine/Library/*/; do
    dir="${dir%/}"
    check "$dir" "$dir"
done

for dir in "$vendors"/*/*/; do
    dir="${dir%/}"
    rel="${dir#"$vendors"/}"
    check "$rel" "$dir"
done

if [ "$missing" -ne 0 ]; then
    echo "Every directory under engine/Library and ${vendors} needs an entry in ${notices}."
    exit 1
fi
echo "All embedded third-party directories are listed in ${notices}."
