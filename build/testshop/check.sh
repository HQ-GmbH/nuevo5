#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Runs the storefront and the backend check against one test shop (see README.md in this folder).
# Usage: check.sh <base-url> <product-number> <backend-user>
# The backend password is read from stdin (first line), e.g.: check.sh … < password-file
set -uo pipefail

if [ $# -ne 3 ]; then
    echo "Aufruf: $0 <basis-url> <bestellnummer-artikel> <backend-benutzer>  (Passwort über stdin)" >&2
    exit 2
fi
base=$1; product=$2; user=$3
dir="$(cd -- "$(dirname "$0")" && pwd)"
IFS= read -r password

storefront="$(python3 -I "$dir/storefront.py" "$base" "$product")"
storefront_status=$?
printf '%s\n' "$storefront"
order="$(printf '%s\n' "$storefront" | sed -n 's/^BESTELLNUMMER //p')"

if [ -n "$order" ]; then
    printf '%s\n' "$password" | python3 -I "$dir/admin.py" "$base" --user "$user" --order "$order"
else
    printf '%s\n' "$password" | python3 -I "$dir/admin.py" "$base" --user "$user"
fi
admin_status=$?

[ "$storefront_status" -eq 0 ] && [ "$admin_status" -eq 0 ]
