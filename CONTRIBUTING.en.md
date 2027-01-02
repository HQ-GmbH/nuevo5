# Contributing – ground rules

*German version: [CONTRIBUTING.md](./CONTRIBUTING.md)*

If the two versions differ, the German version applies.

> **Public presentation:** The project always presents itself as an *“open-source further development based on Shopware 5, initiated and independently maintained by HQ GmbH”*, open to contributions from the community (German: **„von der HQ GmbH initiierte und unabhängig betreute Open-Source-Fortentwicklung auf Basis von Shopware 5“**). Subtitle: **“Independent open-source further development based on Shopware 5”**.
> - HQ GmbH is clearly named as the initiator and current maintainer; its actual work may be described in concrete terms.
> - The project is free of charge; using it does not depend on paid services. Services offered by HQ GmbH are separate from it and optional (section 9).
> - As long as there are no external maintainers, it is not a project run by a community: wording such as “community-driven” or “developed by the community” must not be used.
> - The project is **not an official product of shopware AG** and must not look like one (section 5.7).
> - People are named only with their actual role and with their consent.
>
> This applies to the README, SECURITY.md, `composer.json`, release texts, issues and PRs.

These rules apply **to everyone who works on this repository**, internal and external. They are binding. If you want to change a rule, open a pull request for this file.

## 1. Required reading before any work

| File | Purpose |
|---|---|
| [CHANGELOG.md](./CHANGELOG.md) (in German) | All changes compared with upstream 5.7.20, with dates |
| [changelog.d/](./changelog.d/README.md) (in German) | Entries for the changelog, feature list and manual that have not been transferred yet |
| [THIRD-PARTY-NOTICES.md](./THIRD-PARTY-NOTICES.md) (in German) | Embedded libraries with origin and licence |
| [license.txt](./license.txt) | Licence text including the additional permission of shopware AG for plugins (AGPLv3 section 7) and an explanation of it |
| [`LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`](./LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt) | nuevo5 Plugin Exception (AGPLv3 section 7) for plugins and themes, for the contributions to nuevo5, with its scope |
| [`LICENSES/MIT-0.txt`](./LICENSES/MIT-0.txt) | Licence for the project's own standalone code examples (section 5.4a) |
| [`LICENSES/MIT.txt`](./LICENSES/MIT.txt) | Licence for the types and helpers of the plugin SDK that vendors copy into their plugins and programs (section 5.4a) |
| [SECURITY.md](./SECURITY.md) (in German, with an English summary) | How security vulnerabilities are handled. Never report them publicly in issues or PRs. |

## 2. Sources and accuracy

- **The authoritative source is the source code of [shopware5/shopware](https://github.com/shopware5/shopware) at tag `v5.7.20`** and the developer documentation [shopware5/devdocs](https://github.com/shopware5/devdocs). For libraries, their official documentation or `UPGRADE` file for the version in question applies.
- **Do not implement anything from memory.** References (file:line, link to a tag or commit) belong in the code comment or the PR.
- **No invented facts:** give CVE numbers, API behaviour, version details and support dates only with a source. Mark anything that is not proven as “zu verifizieren” (to be verified).
- **No new outbound connections** (CDN, APIs, telemetry, update servers) without approval from the maintainers. Only the nuevo5.de news feed for the dashboard and, once switched on, updates of nuevo5 from the releases on GitHub are approved (conditions: `.github/PROGRAMMIERANWEISUNGEN.md`, section 8, in German), plus the exception in section 9.

## 3. Commits, branches, pull requests

- **Always commit as the person who is currently signed in to GitHub.**
  - Your Git name and email must match the signed-in account: `gh api user` shows the account; you find the noreply address under GitHub → Settings → Emails.
  - Set them per repository:
    ```bash
    git config user.name "<GitHub-Name>"
    git config user.email "<ID>+<login>@users.noreply.github.com"
    ```
  - No identities of other people, and no author details or trailers generated automatically by tools (e.g. additional `Co-Authored-By` lines or “Generated with …”).
  - **Write pull requests, comments, reviews and issues only with your own GitHub account** (web interface or `gh` with your own token), never through the GitHub App of a code assistant or AI tool. Otherwise GitHub permanently shows “with \<App>” next to the name, and this cannot be removed later.
  - No advertising for such tools and no references to them anywhere in the repository or on GitHub: not in commits, commit messages, branch names, PR titles and descriptions, comments, files or file names. This is checked by the workflow “Herkunft” (provenance) (`.github/workflows/provenance.yml`, `.github/scripts/check-provenance.sh`).
- **Never work directly on `main`.** All work happens on a branch (`feature/…`, `fix/…`, `docs/…`, `ci/…`) with a **draft PR opened immediately**.
- **Push work in progress** so that someone else can take over at any time.
- **Tests for new functionality:** Major new functionality gets automated tests in the same PR, the server part under `tests/` (PHPUnit), the new backend under `admin-app/tests/`. Bug fixes get a test that shows the bug without the fix, as far as this is possible with reasonable effort. If a test is missing, the PR states the reason. For security vulnerabilities, section 7 applies as well.
- **Merge only when CI is green** (`.github/workflows/ci.yml`). Findings are fixed, not suppressed. Merges use a merge commit `Merge PR #<n>: …`.
- **Commit messages:** German, in the present tense, with a subject line of at most 72 characters. Code comments in English.

## 4. Changelog and releases

- Every change gets a changelog entry in the same PR, not directly in `CHANGELOG.md` but as a fragment `changelog.d/<modul>.md` (structure: [`changelog.d/README.md`](./changelog.d/README.md), in German). This way, parallel PRs do not get in each other's way. After merging, the project lead transfers the fragments with `php tools/changelog/transfer.php` to `[Unreleased]` in [CHANGELOG.md](./CHANGELOG.md) (in German); format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). The entry carries the date and names the affected files or areas so that the change can be found; this is part of the duty to mark changes (section 5.2).
- Every change that affects users also contains, in the same fragment, the lines for [`FEATURELISTE.md`](./FEATURELISTE.md) (feature list, in German) and the manual notes for [`docs/handbuch/STICHPUNKTE.md`](./docs/handbuch/STICHPUNKTE.md) (in German). Details: `.github/PROGRAMMIERANWEISUNGEN.md`, section 11 (in German).
- `CHANGELOG.md`, `FEATURELISTE.md` and `STICHPUNKTE.md` are now edited directly only during the transfer and to correct existing texts in ways a fragment cannot express (e.g. references).
- **Texts in German and English:** These five texts exist in both languages. If you change the content of one version, change the other in the same PR. The German version is authoritative.
  - Contribution rules: [German](./CONTRIBUTING.md), [English](./CONTRIBUTING.en.md)
  - System requirements: [German](./docs/SYSTEMANFORDERUNGEN.md), [English](./docs/SYSTEMANFORDERUNGEN.en.md)
  - Migrating from Shopware 5: [German](./docs/handbuch/umstieg-von-shopware-5.md), [English](./docs/handbuch/umstieg-von-shopware-5.en.md)
  - Test version: [German](./docs/BETA.md), [English](./docs/BETA.en.md)
  - Developing plugins: [German](./docs/plugins/README.md), [English](./docs/plugins/README.en.md)
- If a PR changes the interface for plugins (classes with `#[PluginApi]`, service tags, `plugin-sdk/admin/index.d.ts`, webhooks, storefront events), CI reports it. In that case, rewrite the snapshot with `php tools/plugin-api/php.php --write` and `npm run plugin-api -- --write` (in `admin-app/`), and state in the fragment, using the word “Plugin-SDK”, what vendors have to do. Details: [`plugin-sdk/api/README.md`](./plugin-sdk/api/README.md) (in German).
- Migrations (`_sql/migrations`) get the next free number in the branch. The project lead assigns the final number when merging, in sequence. Number ranges are never reserved: the updater skips every migration with a number below the highest one already applied. From the first version tag on, every new migration therefore needs a higher number than all released ones, and released ones are no longer changed or deleted (checked in the CI with `.github/scripts/check-migrations.sh`).
- Before a release, all fragments have been transferred (`php tools/changelog/transfer.php --none`, [release checklist](./docs/RELEASE-CHECKLISTE.md), in German).
- Releases are created **only from a public, annotated tag** of this repository (section 5.6). The version scheme and naming are defined before the first release; they must not look like an official upstream release (e.g. not “5.8”).

## 5. Licence obligations for changes (mandatory)

This repository is a **modified version** of a work by shopware AG. The following obligations arise from the GNU Affero General Public License, version 3 (AGPLv3), the text in [`license.txt`](./license.txt) and the licences of the embedded libraries. They apply to **every** change, however small. A PR that does not meet them is not merged.

> These rules put the licence terms into practice for work on the project. They are not legal advice. If in doubt, ask the project lead before merging.

### 5.1 Licence of the project and of contributions

- The project is licensed under **`AGPL-3.0-only`**, as the file headers of the upstream code provide (“version 3”, without “or any later version”). Do not add “or later”, and do not state a different or additional licence (only exception: standalone code examples under MIT-0 and the files of the plugin SDK under MIT according to section 5.4a).
- The **proprietary licence** of shopware AG does not apply to this repository and cannot be granted by anyone in the project. Wording such as “dual license” or “proprietary” does not belong in the project's own texts or in `composer.json`.
- **Two separate plugin permissions (AGPLv3 section 7):**
  - The **additional permission of shopware AG** for plugins written entirely by you is contained in `license.txt`, unchanged in its original wording. It applies within its original conditions and does not create any additional licensing option for changes to the Shopware core (explanation in `license.txt`). It is not extended to contributions to nuevo5.
  - The **nuevo5 Plugin Exception** (German: *nuevo5-Plugin-Erlaubnis*) is granted by HQ GmbH and the contributors, each for their own contributions. It applies to plugins written entirely by you and, since 13 December 2026, also to themes (decision of the project lead); the name and SPDX identifier remain unchanged despite the extension. The wording and scope are in [`LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`](./LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt); it does not apply to material of shopware AG or to material of third parties. For contributions, it is based on the contribution declaration (section 8).
- **Every contribution is submitted under `AGPL-3.0-only`**; the additional nuevo5 Plugin Exception for the contribution results from the contribution declaration (section 8), not from the additional permission of shopware AG.
- **Exception – files with their own licence:** Changes to embedded libraries (`engine/Library/*`, `themes/Frontend/Responsive/frontend/_public/vendors/*`) and to files with their own licence header are under the licence of the file in question. In particular, changes to code that is based on **Ext JS** or modifies it (backend) are under **GPL-3.0** (the licence of Ext JS, see `engine/Library/ExtJs/license.txt`). How far the plugin permissions reach for such files is still to be verified (`docs/ROADMAP.md`, “Lizenz von Backend-Erweiterungen” (licence of backend extensions), in German).
- There is **no transfer of exclusive rights of use and no CLA**, neither to HQ GmbH nor to shopware AG. The origin of each contribution is confirmed by DCO, the licence of the contribution by the contribution declaration (both in section 8).

### 5.2 Marking changes (AGPLv3 section 5(a))

Modified versions must be clearly marked as modified, with a date. The project does this in three ways:

1. **File header:** Every file that is modified compared with upstream gets a notice the **first** time it is changed, directly below the existing header comment or as its last line. The existing header is kept in full. For PHP:

   ```php
    * Modified by the nuevo5 project (HQ GmbH and contributors)
    * since YYYY-MM-DD; see CHANGELOG.md and the Git history for details.
   ```

   The same applies to JavaScript, Smarty, Less, XML and SQL, in the comment syntax of the file. Files that cannot contain comments (e.g. JSON, images) are marked only in the changelog. Later changes to the same file do not need a new notice; they are dated by the changelog and the Git history.
2. **Changelog:** An entry in [CHANGELOG.md](./CHANGELOG.md) (in German) with the date (release date or `[Unreleased]`) and the affected areas; until it is transferred, as a fragment in `changelog.d/` (section 4). Fragments that have not been transferred yet are part of the archives.
3. **Git history:** Every change can be traced as a separate commit with author and date. The history is not rewritten, except to remove confidential data (section 7).

### 5.3 Keeping existing notices (AGPLv3 sections 4, 5, 7)

- **Never remove or change:** copyright lines, licence headers and the trademark notice of shopware AG in the file headers, `license.txt` (including the additional permission of shopware AG under section 7 and the explanation of it), `LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt` and the licence files of embedded libraries (e.g. `engine/Library/ExtJs/license.txt`, `engine/Library/TinyMce/license.txt`, `engine/Library/Doctrine/LICENSE`).
- If code is moved from one file to another, the copyright and licence notices move with it.
- If a file is deleted, the note on its origin remains in the changelog entry.
- **No further restrictions (AGPLv3 section 10):** No terms of use, licence keys, confidentiality obligations, copy protection or technical locks that restrict the rights granted by the AGPL.

### 5.4 New files

New files created entirely within the project get their own header with the SPDX identifier `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception` (AGPL-3.0-only with the nuevo5 Plugin Exception). There is no `WITH` expression because the exception is not on the SPDX list. For PHP:

```php
<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) YYYY HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */
```

Contributors may add their own copyright lines (e.g. `Copyright (c) YYYY Name`). For other file types (JavaScript, Shell, Smarty, XML …), the header applies accordingly in their comment syntax. The former identifier `AGPL-3.0-only` in the project header is no longer permitted for new files; `.github/scripts/check-php-headers.sh` reports it as an error.

Not affected: upstream files of shopware AG keep their header (only the modification notice according to 5.2); the nuevo5 Plugin Exception for the nuevo5 changes in them results from the scope stated in the licence file. Files under their own licence (embedded libraries, themes under MIT, Ext JS backend under GPL-3.0) keep their licence; for new files in the Ext JS backend, see `.github/PROGRAMMIERANWEISUNGEN.md`, section 3 (in German).

### 5.4a Code examples (MIT-0 or AGPL-3.0) and plugin SDK (MIT)

The following rule separates the licences for code examples and the files of the plugin SDK:

- **MIT-0** (`LICENSES/MIT-0.txt`): only standalone code examples created by HQ GmbH or authorised contributors (documentation and manual, example plugins, plugin templates).
- **MIT** (`LICENSES/MIT.txt`): only the project's own files in `plugin-sdk/admin/` and `plugin-sdk/webhook/`. [`plugin-sdk/README.md`](./plugin-sdk/README.md) (in German) states which licence applies in which folder of `plugin-sdk/`.
- **AGPL-3.0:** code taken or derived from Shopware.
- **Mixed examples:** MIT-0 only for the project's own parts that can be clearly separated; Shopware parts stay marked and under the AGPL.

This is done by marking, without assessing each example individually:
- In the documentation, a note stands directly next to the code block, e.g. “MIT-0: frei kopierbarer eigener Beispielcode” (our own example code, free to copy) or “AGPL-3.0: Shopware-basierter Code, bleibt unter der AGPL” (code based on Shopware, stays under the AGPL).
- Files carry the SPDX identifier `MIT-0`, `MIT` or their respective identifier.
- **Not retroactive:** Existing examples remain unmarked and therefore under the AGPL until Shopware code fragments in them have been identified (open item in `docs/ROADMAP.md`, C4, in German).

### 5.5 Legal notices in user interfaces (AGPLv3 section 5(d))

Interactive user interfaces must display the legal notices (copyright, disclaimer of warranty, licence, how to view the licence text) if the work has displayed them so far. Therefore:

- The dialog **“About nuevo5”** (German: „Über nuevo5“) in the backend (`themes/Backend/ExtJs/backend/index/controller/main.js`) and the **licence step of the installer** (`recovery/install`) are not removed and not changed in such a way that licence, copyright or warranty notices are missing.
- Before a release is published, these interfaces must make the modified version recognisable (project name, version, link to this repository) so that they do not appear to be an official Shopware release.

### 5.6 Providing the source code (AGPLv3 sections 6, 13)

- Every release is created **only from a public tag** of this repository. All scripts needed to build and install it are in the repository; there are no secret build steps and no files in the release that cannot be generated from the tag.
- Release packages contain `license.txt`, the licence files under `LICENSES/`, `CHANGELOG.md`, `THIRD-PARTY-NOTICES.md` and a note on where to find the source code for the tag.
- Mechanisms through which users can obtain the source code must not be removed. Operators who modify the code themselves and run it as a shop are themselves obliged under section 13 to offer the source code of their version; the README points this out.

### 5.7 Trademarks

- The AGPL grants **no rights to trademarks** of shopware AG. No Shopware logo, no design that gives an official impression, no description as an “official” or “certified” release or one “supported by Shopware”.
- Neither claim that the project has no connection whatsoever to Shopware (it is based on Shopware 5), nor suggest endorsement, support or certification by shopware AG. Business relationships between HQ GmbH and shopware AG are not mentioned in project texts.
- “Shopware” is used only descriptively for the origin and, where proven, for compatibility. Project, package and version names do not contain the trademark as part of their own name.

### 5.8 Checks during review

Reviewers check and explicitly confirm in the PR:
- [ ] Modification notice in every newly modified upstream file (5.2)
- [ ] Changelog entry with the affected areas as a fragment in `changelog.d/` (4, 5.2)
- [ ] Interface for plugins unchanged, or new snapshot in `plugin-sdk/api/` and note “Plugin-SDK” in the fragment (4)
- [ ] no copyright, licence or trademark notices removed or changed (5.3)
- [ ] Header with the SPDX identifier `LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception` in new files (5.4)
- [ ] Contribution declaration made (section 8)
- [ ] Third-party code only with a permitted licence and fully documented (section 6)
- [ ] DCO sign-off in all commits (section 8)

## 6. Third-party code and licences (mandatory)

Code that was not written in the project itself may only be used if its licence permits this **and** its use is documented correctly. This applies to copied, adapted or translated parts as well as to bundled libraries, Composer dependencies, schemas, images, fonts and texts.

**Permitted**, because compatible with AGPL-3.0 (in each case, keep the licence and copyright notices):
- AGPL-3.0, GPL-3.0 or GPL-3.0-or-later (combination under section 13 of AGPLv3 and GPLv3), GPL-2.0-or-later, LGPL-2.1-or-later, LGPL-3.0
- permissive licences such as MIT, BSD-2-Clause, BSD-3-Clause, ISC, Apache-2.0
- MPL-2.0, provided the code is not marked as “Incompatible With Secondary Licenses”
- fonts under OFL-1.1 or Apache-2.0

**Special sources:**
- **Later commits from `shopware5/shopware`** (AGPL-3.0): permitted; state the upstream commit and link in the changelog and in the commit.
- **Code from Shopware 6** (`shopware/shopware`, MIT): permitted if the MIT notice is kept and an entry is made in THIRD-PARTY-NOTICES.md.
- **Code of shopware AG under a proprietary licence** (commercial plugins, Enterprise or Professional editions, store plugins): **not permitted**.

**Only with explicit approval from the maintainers:** any licence not named above.

**Not permitted:**
- **proprietary code**, meaning code without an open source licence: from commercial plugins or products, from customer projects, from contracts or internal sources
- code **without a recognisable licence**, e.g. from forums, blogs, Stack Overflow answers without licence information or gists without a licence
- licences incompatible with AGPL-3.0, e.g. GPL-2.0-only, CC-BY-NC, SSPL, licences with restrictions on use (e.g. the JSON licence with the clause “shall be used for Good, not Evil”) or “for viewing only”

**Documentation each time third-party code is used:**
1. State the origin in the file or next to the copied block: project, file, version or commit and link, original copyright, SPDX licence identifier. Original licence headers are kept.
2. Add an entry to [THIRD-PARTY-NOTICES.md](./THIRD-PARTY-NOTICES.md) (in German). If the licence requires it, include the full licence text as well.
3. Mention the use of the code explicitly in the PR.
4. New or upgraded Composer dependencies only with a permitted licence; `composer licenses` helps with checking. If an update changes the licence of a dependency, this belongs in the PR.

Anything that is only **read as a reference** is not copied but cited with its source.

## 7. Security and confidential information

- **Test only with harmless markers.** No code, examples or issues with working exploits.
- **Every fix gets a regression test** where technically possible.
- **No secrets in the repository:** no credentials, tokens or personal data in code, logs, issues or PRs. CI uses only throwaway credentials.

**All branches, pull requests and the entire commit history must be free of internal or confidential information.** This also applies to commit messages, deleted files, branch names, PR titles, PR descriptions, comments, issues, release texts and CI logs.

In particular, the following do not belong in the repository:
- credentials, passwords, tokens, API keys, private keys, contents of `.env`/`config.php`
- internal host names, server and IP addresses, internal URLs, paths on local machines (e.g. `/Users/<name>/…`)
- personal data: names, private or personal email addresses, telephone numbers, customer and order data, log excerpts containing such data
- customer and project names, contents of contracts (e.g. partner contracts), prices, quotes, internal agreements
- unpublished security vulnerabilities with details on how to exploit them (see [SECURITY.md](./SECURITY.md), in German, with an English summary)

The public company details from the legal notice (Impressum) and README are approved, as is `security@hqgmbh.de`.

**How to check:**
1. **Before every push**, look at the diff. The search for suspicious patterns must return nothing; any matches are assessed individually:

   ```bash
   git diff origin/main...HEAD | grep -inE 'password|passwort|secret|token|api[_-]?key|BEGIN .*PRIVATE KEY|/Users/|/home/|[0-9]{1,3}(\.[0-9]{1,3}){3}|@[a-z0-9.-]+\.(de|com|eu)'
   ```

   The upstream code contains many harmless matches (e.g. `password` fields); only matches in your own changes are assessed.
2. **Before opening and before merging a PR**, check the entire branch history (`git log -p origin/main..HEAD`), plus the PR title, description and comments.
3. **Before every release tag**, check the history since the last tag.
4. **If something is found:** stop work, do not “overwrite” the finding in a new commit, inform the people responsible immediately (not publicly) and revoke affected credentials immediately. The person responsible decides on cleaning up the history; a force push to `main` happens only after explicit approval.

## 8. External contributions

Contributions from outside HQ GmbH are welcome. Until further maintainers join, HQ GmbH reviews and merges as the maintainer.

The [Code of Conduct](./CODE_OF_CONDUCT.md) (in German, with an English summary) applies to how we treat each other.

- **What goes where:** Questions and ideas → [GitHub Discussions](https://github.com/HQ-GmbH/nuevo5/discussions) (questions in the category [Q&A](https://github.com/HQ-GmbH/nuevo5/discussions/categories/q-a)); bugs → [Issues](https://github.com/HQ-GmbH/nuevo5/issues); security vulnerabilities → never publicly, but as described in [SECURITY.md](./SECURITY.md) (in German, with an English summary).
- **Procedure:** Create a fork, name the branch according to section 3, open a pull request against `main`. Discuss larger changes in an issue first.
- **No security vulnerabilities in public issues or PRs:** report them only as described in [SECURITY.md](./SECURITY.md) (in German, with an English summary).
- **Contribution declaration (licence of contributions):** By submitting a contribution (pull request, patch or by other means), you declare:
  1. The contribution is submitted under **`AGPL-3.0-only`**; the contributor grants the rights required for this. For files with their own licence, that licence applies, in particular GPL-3.0 for code based on Ext JS (section 5.1).
  2. For their own contribution, the contributor additionally grants the **nuevo5 Plugin Exception** (for plugins and themes) according to [`LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt`](./LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt) **or** expressly grants HQ GmbH the right to grant this exception for their contribution. The exception applies only within the scope defined there and not to third-party components.
  3. The contributor confirms that they hold the rights required for this.
  4. No rights to trademarks of shopware AG (“Shopware”) or to third-party components are transferred.
  5. Accepting a contribution does not create any right to relicense it under proprietary terms.
  6. The contributor rules and the Contributor License Agreement of shopware AG from the upstream repository do not apply to nuevo5.
- **Relationship to the DCO:** The contribution declaration applies in addition to the confirmation of origin by DCO. The DCO confirms the origin of the contribution and the right to submit it; it does not transfer any exclusive rights of use and is not a basis for the nuevo5 Plugin Exception. This is why the explicit contribution declaration is necessary.
- **How to make the contribution declaration:** The pull request template (`.github/PULL_REQUEST_TEMPLATE.md`, in German) contains it as a checkbox; by ticking it, you make the declaration explicitly. Submitting a pull request or patch includes the declaration. If the checkbox is not ticked, the maintainers ask before merging. There are no CLA bots and no external services for this.
- **Confirmation of origin (DCO):**
  - With every commit, the contributor confirms the [Developer Certificate of Origin 1.1](https://developercertificate.org/): they created the contribution themselves or may submit it under the project licence.
  - You confirm this with `git commit -s`; this adds the line `Signed-off-by: Name <email>`.
  - The name and email must match the GitHub account used to submit the PR. The GitHub noreply address is allowed.
  - CI checks this in every PR (job “DCO”): every commit except merge commits needs a `Signed-off-by` line with the same email as the author of the commit. If it is missing, `git commit --amend -s --no-edit` (last commit) or `git rebase --signoff origin/main` (all commits of the branch) adds the sign-off; then upload with `git push --force-with-lease`.
  - PRs without a sign-off are not merged.
- **The same rules apply as internally**, in particular the licence obligations (section 5), third-party code (section 6) and confidential information (section 7).
- **Checks before merging:** CI must be green; for first-time contributors, the maintainers approve the workflows after looking through the code. At least one maintainer reviews the PR and ticks off the checklist in section 5.8.
- **Credit:** Contributors remain visible as authors through the Git history; their own copyright lines are permitted in new files (section 5.4).

## 9. Free of charge and without a paid version (project rule)

The project remains free of charge. The following applies to everyone who works on it:

- **No paid version:** no “Enterprise” or “Pro” version of the core, and no features, releases or security updates that are available only in return for payment, registration or a donation.
- **Equal access:** Source code, releases and security updates are published for everyone at the same time in the public repository.
- **Services kept separate:** Consulting, installation, maintenance or support, whether from HQ GmbH or others, are optional, separate offers. They are neither built into the software (no advertising, no licence check, no connection to a service provider) nor made a condition for updates. The project's news feed in the dashboard therefore contains only project news, no advertising for services.
  - **Only exception – setting up the store connection with one click** (decided on 13 December 2026): The plugin manager may offer an entry “nuevo5-Store einrichten” (set up the nuevo5 store). Only when the operator clicks it does the core download the optional plugin “nuevo5-Store-Anbindung” (nuevo5 store connection), check its signature and install it. Before that, the core does not open any connection, not even for update checks or statistics. The release package contains no code of the store plugin. The entry can be hidden. Advertising, a licence check in the core and automatic connections remain ruled out.
- **Donations** are possible but must never be a condition for access to code or updates.

**Reason:** Under the Cyber Resilience Act (Regulation (EU) 2024/2847), free software is considered to be supplied “in the course of a commercial activity” only if it is monetised. According to the Commission guidance of 27 July 2026, optional services offered separately do not fall under this (recitals 15 and 18; guidance, examples 17, 18 and 30). The rule is a precondition for HQ GmbH to be classified as an “open-source software steward” (Article 3(14), Article 24) for the project and not as a manufacturer; there are good arguments for this classification, but it is not guaranteed. Any change to this rule requires a decision by the project lead.
