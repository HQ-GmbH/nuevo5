#!/usr/bin/env bash
# Provenance check of a pull request (CONTRIBUTING.md, section 8; .github/PROGRAMMIERANWEISUNGEN.md):
# nothing in it may name or advertise a code assistant or AI tool, and it may not be created or commented
# through the GitHub App of such a tool (GitHub then shows "with <App>" next to the author for good).
# Checked: the pull request and its comments and reviews (created via an app other than the allowed ones),
# title, description, branch name, comments, commits (author, committer, message) and the changed files
# (paths and added lines).
# The tool names are assembled from parts so that this file does not contain them itself.
# Needs: gh (GH_TOKEN), jq. Environment: PROVENANCE_REPO (owner/name), PROVENANCE_PR (number).
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
set -euo pipefail

repo="${PROVENANCE_REPO:?PROVENANCE_REPO (owner/name) is not set}"
pr="${PROVENANCE_PR:?PROVENANCE_PR (pull request number) is not set}"

# Names of tools that must not appear (case-insensitive)
names=("cl""aude" "anth""ropic" "co""dex" "chat""gpt" "open""ai")
pattern="$(IFS='|'; echo "${names[*]}")"
# Apps that may create pull requests and comments (bots of GitHub itself)
allowed_apps='^(dependabot|github-actions)$'

failed=0
report() {
    echo "::error::$1"
    failed=$((failed + 1))
}
matches() {
    printf '%s' "$1" | grep -qiE "$pattern"
}

# Pull requests up to this number were opened before the check existed (decision of 2026-12-18: they stay
# as they are). For them only the app that created the pull request itself is not checked.
legacy_max=97

# Pull request: created via an app, title, description, branch
issue="$(gh api "repos/$repo/issues/$pr")"
app="$(jq -r '.performed_via_github_app.slug // empty' <<< "$issue")"
if [ "$pr" -le "$legacy_max" ]; then
    app=''
fi
if [ -n "$app" ] && ! [[ "$app" =~ $allowed_apps ]]; then
    report "Pull request #$pr was created via the GitHub App \"$app\". Close it and open it again with your own account (e.g. gh pr create)."
fi
pull="$(gh api "repos/$repo/pulls/$pr")"
head_ref="$(jq -r '.head.ref' <<< "$pull")"
if matches "$(jq -r '.title' <<< "$pull")"; then
    report "The title of pull request #$pr names a tool."
fi
if matches "$(jq -r '.body // ""' <<< "$pull")"; then
    report "The description of pull request #$pr names a tool or links to it."
fi
if matches "$head_ref"; then
    report "The branch name $head_ref names a tool."
fi

# Comments, reviews and review comments
while IFS=$'\t' read -r kind id slug body; do
    [ -z "$kind" ] && continue
    if [ -n "$slug" ] && ! [[ "$slug" =~ $allowed_apps ]]; then
        report "$kind $id was written via the GitHub App \"$slug\"."
    fi
    if matches "$body"; then
        report "$kind $id names a tool."
    fi
done < <(
    gh api --paginate "repos/$repo/issues/$pr/comments" --jq '.[] | ["Comment", (.id|tostring), (.performed_via_github_app.slug // ""), (.body // "" | @json)] | @tsv'
    gh api --paginate "repos/$repo/pulls/$pr/reviews" --jq '.[] | ["Review", (.id|tostring), "", (.body // "" | @json)] | @tsv'
    gh api --paginate "repos/$repo/pulls/$pr/comments" --jq '.[] | ["Review-comment", (.id|tostring), (.performed_via_github_app.slug // ""), (.body // "" | @json)] | @tsv'
)

# Commits: author, committer, message (trailers included)
while IFS=$'\t' read -r sha meta; do
    [ -z "$sha" ] && continue
    if matches "$meta"; then
        report "Commit ${sha:0:12}: author, committer or message names a tool (e.g. a Co-Authored-By trailer or \"Generated with\")."
    fi
done < <(gh api --paginate "repos/$repo/pulls/$pr/commits" --jq '.[] | [.sha, ([.commit.author.name, .commit.author.email, .commit.committer.name, .commit.committer.email, .commit.message] | join(" ") | @json)] | @tsv')

# Changed files: path and added lines
while IFS=$'\t' read -r path added; do
    [ -z "$path" ] && continue
    if matches "$path"; then
        report "File $path: the path names a tool."
    fi
    if matches "$added"; then
        report "File $path: an added line names a tool."
    fi
done < <(gh api --paginate "repos/$repo/pulls/$pr/files" --jq '.[] | [.filename, ((.patch // "") | split("\n") | map(select(startswith("+") and (startswith("+++") | not))) | join("\n") | @json)] | @tsv')

if [ "$failed" -ne 0 ]; then
    cat <<'TXT'

Provenance check failed / Herkunftsprüfung fehlgeschlagen.

Pull requests, commits, comments and files must not name or advertise code assistants or AI tools, and
pull requests and comments are written with your own GitHub account, not through the app of such a tool.
Pull Requests, Commits, Kommentare und Dateien nennen keine Code-Assistenten oder KI-Werkzeuge; geschrieben
wird mit dem eigenen GitHub-Konto, nicht über die App eines solchen Werkzeugs. Details: CONTRIBUTING.md, Abschnitt 8.
TXT
    exit 1
fi
echo "Provenance check passed for pull request #$pr."
