#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
#
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Licensed under the GNU Affero General Public License, version 3, with the
# nuevo5 plugin exception; see
# LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
# This program is distributed WITHOUT ANY WARRANTY; see license.txt.
#
# "Shopware" is a registered trademark of shopware AG. This project is
# not an official product of shopware AG.

# What the project makes itself is called nuevo5, not Shopware (.github/PROGRAMMIERANWEISUNGEN.md, section 7).
# Checks the committed and staged files for the old name in
#  1. access data and names of the test and CI environment,
#  2. demo data and sample values of the tests,
#  3. texts in the new backend, the bundled plugins and messages of PHP code.
# Snippets, the classic backend, installer, updater, console and installed data are checked by
# tests/Unit/NeutralBrandingTest.php and tests/Functional/NeutralBranding/InstallDataTest.php.
#
# Technical names stay (namespaces, services, events, tables, SHOPWARE_*, x-shopware-*, shopware.php), as do
# statements about Shopware 5 itself and notices of origin.
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

# Allowed on purpose: start of the path, a space, part of the line
exceptions=(
    # Old values that the code under test replaces or removes
    "tests/Functional/_sql/migrations/ "
    "tests/Functional/NeutralBranding/ "
    "tests/Unit/NeutralBrandingTest.php "
    "tests/Unit/LegalNoticesTest.php "
    # Login realm: signed digest requests of existing API clients depend on it
    "tests/Functional/Api/AuthenticationTest.php Shopware REST-API"
    # Author of the default plugins (notice of origin)
    "tests/Functional/Commands/PluginListCommandTest.php shopware AG"
    # Delivered .htaccess files of earlier versions, recognised by their checksums
    "tests/Functional/Recovery/Update/UpdateHtaccessTest.php shopware.in"
    # Folder and class names
    "tests/Unit/AdminApi/PluginPackageInspectorTest.php 'Shopware'"
)

failed=0

# report <what> <pattern> <phrases to ignore (sed -E)> <pathspec>…
report() {
    local what="$1" pattern="$2" ignore="$3" file line text exception path part
    shift 3
    while IFS=: read -r file line text; do
        [ -n "$file" ] || continue
        if ! sed -E "s~${ignore}~~g" <<< "$text" | grep -qE "$pattern"; then
            continue
        fi
        for exception in "${exceptions[@]}"; do
            path="${exception%% *}"
            part="${exception#* }"
            if [[ "$file" == "$path"* && "$text" == *"$part"* ]]; then
                continue 2
            fi
        done
        echo "::error file=${file},line=${line}::${what}: use nuevo5 instead of Shopware (.github/PROGRAMMIERANWEISUNGEN.md, section 7): $(sed -E 's/^[[:space:]]+//' <<< "$text" | cut -c1-120)"
        failed=1
    done < <(git grep --cached -InE "$pattern" -- "$@" || true)
}

name='[Ss][Hh][Oo][Pp][Ww][Aa][Rr][Ee]'
quote="[\"']"
hash_of_old_password='a256a310bc1e5db755fd392c524028a8'

# 1. Test and CI environment: the old name does not occur at all in lower case …
report 'Test environment' 'shopware' 'shopware\.php|/shopware5?/' \
    .github/workflows .github/actions .github/check-mysql.sh .env.dist '*docker*' 'tests/Mink/*.dist'
# … and elsewhere not as database, user or password
report 'Access data' "(MYSQL|MARIADB|DB)_[A-Z_]*[\"']?[[:space:]]*[:=][[:space:]]*[\"']?shopware|(user|username|dbname|password)${quote}[[:space:]]*(=>|:|,)[[:space:]]*${quote}shopware[0-9]*${quote}|(password|passwd)=shopware|(password|Passwort) ${quote}shopware[0-9]*${quote}|${hash_of_old_password}" \
    '^$' .github build tests recovery tools Makefile _sql/demo ':(exclude).github/scripts/check-project-name.sh'

# 2. Demo data and sample values
report 'Demo data' "$name" 'shopware\.php' _sql/demo
report 'Sample value' "${quote}shopware (AG|Bank|State|Demo)|@([a-z]+\.)?shopware\.|shopware\.(in|local|example)([^a-z]|$)|${name}[ 0-9.]* Demo|Shopware Order|fixtures/shopware" \
    '^$' tests recovery/tests recovery/install/data '*.dist'

# 3. Texts; "Shopware.apps" and "Shopware-Plugin:" stay names, "Shopware." and "Shopware-Shop" are texts
after="([^a-zA-Z_\\\\.:(-]|\\.([[:space:]\"'<]|\$)|-[A-Z][a-z]|\$)"
report 'Text' "(^|[^a-zA-Z_./\\$-])Shopware${after}" \
    'Shopware 5|(©|&copy;) shopware AG|("|&quot;)Shopware("|&quot;) is a registered.*|^[[:space:]]*(//|/?\*|<!--|;).*|^[[:space:]]*import .*|^[[:space:]]*export .* from .*' \
    admin-app/src custom/project engine/Nuevo5/DemoData '*/Resources/snippets/*' ':(exclude)custom/project/*/plugin.xml' ':(exclude)*.md' ':(exclude)*.test.ts'
report 'Message' "(Exception|sprintf|setDescription|setHelp|writeln|->error|->warning|->info|->success|->comment|->note)\(${quote}([^\"']*[^a-zA-Z_./\\$\"'-])?Shopware${after}" \
    'Shopware 5' engine/Nuevo5 engine/Shopware recovery bin custom/project ':(exclude)recovery/tests'

if [ "$failed" -ne 0 ]; then
    echo "Technical names, notices of origin and statements about Shopware 5 itself stay; list a reason in .github/scripts/check-project-name.sh." >&2
    exit 1
fi
echo "Project name OK."
