#!/usr/bin/env bash
# Checks the Developer Certificate of Origin (DCO) of a pull request: every commit of DCO_HEAD that is not
# reachable from DCO_BASE or from the current target branch origin/DCO_BASE_REF (commits merged in from main
# are not part of the pull request) needs a line "Signed-off-by: Name <email>" whose email matches the
# author email of the commit. Merge commits are excluded. See CONTRIBUTING.md, section 8.
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

base="${DCO_BASE:?DCO_BASE (base commit of the pull request) is not set}"
head="${DCO_HEAD:?DCO_HEAD (head commit of the pull request) is not set}"

for commit in "$base" "$head"; do
    if ! git cat-file -e "${commit}^{commit}" 2>/dev/null; then
        echo "::error::Commit $commit is missing; the DCO check needs the full history (actions/checkout with fetch-depth: 0)."
        exit 1
    fi
done

# Commits already on the target branch (for example after merging main into the pull request) are excluded
exclude=("$base")
if [ -n "${DCO_BASE_REF:-}" ] && git rev-parse -q --verify "refs/remotes/origin/${DCO_BASE_REF}^{commit}" >/dev/null; then
    exclude+=("refs/remotes/origin/${DCO_BASE_REF}")
fi

lower() {
    printf '%s' "$1" | tr '[:upper:]' '[:lower:]'
}

checked=0
failed=0
while IFS= read -r sha; do
    [ -z "$sha" ] && continue
    checked=$((checked + 1))
    author_email="$(lower "$(git log -1 --format=%ae "$sha")")"
    subject="$(git log -1 --format=%s "$sha")"

    signed=0
    while IFS= read -r line; do
        # "Signed-off-by: Name <email>" with a non-empty name
        if [[ "$line" =~ ^Signed-off-by:[[:space:]]*([^[:space:]<][^<]*)[[:space:]]+\<([^<>[:space:]]+)\>[[:space:]]*$ ]]; then
            if [ "$(lower "${BASH_REMATCH[2]}")" = "$author_email" ]; then
                signed=1
            fi
        fi
    done < <(git log -1 --format=%B "$sha" | tr -d '\r')

    if [ "$signed" -eq 1 ]; then
        echo "OK      ${sha:0:12} $subject"
    else
        echo "::error::Commit ${sha:0:12} (\"$subject\") has no line \"Signed-off-by: Name <$author_email>\" matching its author email."
        failed=$((failed + 1))
    fi
done < <(git rev-list --no-merges --reverse "$head" --not "${exclude[@]}")

echo "Checked commits: $checked, without matching sign-off: $failed"

if [ "$failed" -ne 0 ]; then
    cat <<'EOF'

DCO check failed / DCO-Prüfung fehlgeschlagen.

Every commit needs a sign-off with the same email as its author (Developer Certificate of Origin 1.1):
    git commit -s                                  (new commits)
    git commit --amend -s --no-edit                (last commit)
    git rebase --signoff origin/main               (all commits of the branch), then git push --force-with-lease
Jeder Commit braucht einen Sign-off mit derselben E-Mail wie der Autor (Befehle wie oben).
Details: CONTRIBUTING.md, Abschnitt 8 / section 8.
EOF
    exit 1
fi
