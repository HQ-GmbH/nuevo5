#!/usr/bin/env bash
# Checks all lock files of the repository for known vulnerabilities: composer.lock, recovery/common,
# vendor-bin/cs-fixer (composer audit), the theme build tools, the new backend in admin-app/ and the accessibility test
# tools in tests/accessibility/ (npm audit). Installs nothing.
# The report lists every finding. Exit code 1 if composer audit reports an advisory or npm audit reports one of
# severity high or critical; lower npm findings are report only (see SECURITY.md, section 7.1). Unlike the theme
# tools, the runtime packages of admin-app/ end up in the built backend; their findings are reviewed with each report.
# Usage: dependency-audit.sh   (needs composer, npm and network access to the advisory databases)
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
set -uo pipefail

cd "$(git rev-parse --show-toplevel)" || exit 2
summary="${GITHUB_STEP_SUMMARY:-/dev/null}"
failed=0

# report <title> <command...>: runs the command, prints its output and adds it to the job summary
report() {
    local title="$1" output status
    shift
    output=$("$@" 2>&1)
    status=$?
    printf '== %s\n%s\n\n' "$title" "$output"
    printf '### %s\n```\n%s\n```\n' "$title" "$output" >> "$summary"
    return "$status"
}

for directory in . recovery/common vendor-bin/cs-fixer; do
    report "composer audit: $directory" \
        composer audit --locked --abandoned=report --format=plain --no-interaction -d "$directory" || failed=1
done

for directory in themes themes/Frontend/Responsive admin-app tests/accessibility; do
    report "npm audit: $directory" \
        npm audit --package-lock-only --audit-level=high --prefix "$directory" || failed=1
done

if [ "$failed" -ne 0 ]; then
    echo "::error::Known vulnerabilities in dependencies or an audit that could not run, see the report."
fi
exit "$failed"
