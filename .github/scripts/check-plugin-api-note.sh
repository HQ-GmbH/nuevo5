#!/usr/bin/env bash
# A pull request that changes the public interface for plugins (snapshots in plugin-sdk/api/) tells the makers of plugins
# about it: a fragment in changelog.d/ with the word "Plugin-SDK". See plugin-sdk/api/README.md.
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

base="${NOTE_BASE:?NOTE_BASE (base commit of the pull request) is not set}"
head="${NOTE_HEAD:?NOTE_HEAD (head commit of the pull request) is not set}"

changed="$(git diff --name-only "${base}...${head}" -- plugin-sdk/api/php.json plugin-sdk/api/admin.json plugin-sdk/api/webhooks.json plugin-sdk/api/storefront.json)"
if [ -z "$changed" ]; then
    echo "The interface for plugins has not changed."
    exit 0
fi

# CHANGELOG.md: the fragments may be transferred in the same pull request. Read into a variable: with pipefail, grep -q
# would end git early. Without the lines "+++ b/<file>", a file name is no note.
added="$(git diff --unified=0 "${base}...${head}" -- 'changelog.d/*.md' CHANGELOG.md ':!changelog.d/README.md' | grep -E '^\+([^+]|$)' || true)"
if grep -q 'Plugin-SDK' <<<"$added"; then
    echo "The interface for plugins has changed, and the changelog says so."
    exit 0
fi

echo "The public interface for plugins has changed:"
while IFS= read -r file; do
    echo "  ${file}"
done <<<"$changed"
cat <<'TEXT'

Please tell the makers of plugins about it. Add an entry to changelog.d/<name>.md (format: changelog.d/README.md) that
contains the word "Plugin-SDK" and says what has changed and what they have to do, for example:

  ## CHANGELOG: Geändert
  - **Plugin-SDK: `ListColumn` hat keinen Parameter `slowSort` mehr** (2027-01-15; `engine/Nuevo5/…`): Ersatzlos streichen.

More about it: plugin-sdk/api/README.md
TEXT
echo "::error title=Plugin SDK::The interface for plugins has changed, but no entry in changelog.d/ mentions \"Plugin-SDK\". What to do is in the log of this step."
exit 1
