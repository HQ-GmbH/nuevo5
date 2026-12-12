#!/usr/bin/env bash
# Checks that every XML schema of the core (plugin.xml, config.xml, cronjob.xml, menu.xml, content types)
# compiles with the libxml2 version of the given xmllint, and that the plugin.xml examples of the unit
# tests that contain only known elements validate. libxml2 2.15 rejects non-deterministic content models
# that 2.9 accepted (see CHANGELOG, B1), so this is meant to run with a current libxml2.
# Usage: check-xsd-schemas.sh [path-to-xmllint]   (default: xmllint from PATH)
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"
xmllint="${1:-xmllint}"

version=$("$xmllint" --version 2>&1 | head -n 1)
echo "$version"
if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
    echo "xmllint: $version" >> "$GITHUB_STEP_SUMMARY"
fi

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
echo '<check/>' > "$tmp/instance.xml"

failed=0
while IFS= read -r xsd; do
    # Exit code 5 = the schema itself does not compile; 3 = the dummy instance does not validate (expected).
    set +e
    out=$("$xmllint" --noout --schema "$xsd" "$tmp/instance.xml" 2>&1)
    rc=$?
    set -e
    if [ "$rc" -eq 5 ]; then
        echo "::error file=$xsd::Schema does not compile: $out"
        failed=1
    else
        echo "OK  $xsd"
    fi
done < <(git ls-files '*.xsd' ':!vendor')

examples=tests/Unit/Components/Plugin/XmlReader/examples/plugin
for xml in "$examples/plugin_minimal.xml" "$examples/plugin_any_order.xml" "$examples/plugin_version_twice.xml"; do
    [ -f "$xml" ] || continue
    if "$xmllint" --noout --schema engine/Shopware/Components/Plugin/schema/plugin.xsd "$xml" 2>"$tmp/err"; then
        echo "OK  $xml"
    else
        echo "::error file=$xml::$(cat "$tmp/err")"
        failed=1
    fi
done

exit "$failed"
