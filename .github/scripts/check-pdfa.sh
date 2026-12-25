#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Checks the PDFs of demo orders with veraPDF: every PDF must declare PDF/UA-1 (structure for screen readers), a
# ZUGFeRD/Factur-X PDF also PDF/A-3. veraPDF reads the declared standards from the XMP metadata and writes one report
# for each; all of them must pass. veraPDF covers only what a program can check: whether the reading order or an
# alternative text makes sense, only people can tell. Runs only in the CI, never in the shop.
#
# Tool: veraPDF greenfield 1.30.4 (GPL-3.0 or MPL-2.0, https://verapdf.org), fixed version from
# https://software.verapdf.org/rel/1.30/. The SHA-256 below was taken on 2026-12-19 after checking the GPG signature
# of the installer against the key of the veraPDF tech lead (fingerprint 13DD 102B 4DD6 9354 D12D E5A8 3184 8632
# 78B1 7FE7). A new version needs the same check before its SHA-256 is entered here.
#
# Usage: bash .github/scripts/check-pdfa.sh <directory with *.pdf>
# VERAPDF=<path of an installed veraPDF> uses that one instead of the download.
set -euo pipefail

dir="${1:?usage: check-pdfa.sh <directory>}"
version="1.30.4"
installer_url="https://software.verapdf.org/rel/1.30/verapdf-greenfield-${version}-installer.zip"
installer_sha256="04415ef3f149526a3048b9889723e81320ddf013bd891bcc7f0f297f3eadcc23"

shopt -s nullglob
files=("$dir"/*.pdf)
if [ ${#files[@]} -eq 0 ]; then
    echo "::error::No PDFs found in ${dir}"
    exit 1
fi

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

verapdf="${VERAPDF:-}"
if [ -z "$verapdf" ]; then
    curl -fsSL --retry 3 -o "$work/installer.zip" "$installer_url"
    echo "${installer_sha256}  $work/installer.zip" | sha256sum -c -

    python3 -c 'import sys, zipfile; zipfile.ZipFile(sys.argv[1]).extractall(sys.argv[2])' "$work/installer.zip" "$work/inst"
    printf 'INSTALL_PATH=%s\n' "$work/verapdf" > "$work/install.properties"
    (cd "$work/inst/verapdf-greenfield-${version}" && java -jar "verapdf-izpack-installer-${version}.jar" -options "$work/install.properties" >/dev/null)
    verapdf="$work/verapdf/verapdf"
fi

java -version 2>&1 | head -n 1
"$verapdf" --version | head -n 1
# The exit code of veraPDF is not used; the report decides.
"$verapdf" --format mrr "${files[@]}" > "$work/report.xml" || true

python3 - "$work/report.xml" "${files[@]}" <<'PY'
import os
import re
import sys
import xml.etree.ElementTree as ET

PDF_A = "PDF/A-3"
PDF_UA = "PDF/UA-1"

report, files = sys.argv[1], sys.argv[2:]
results = {}
for job in ET.parse(report).getroot().iter("job"):
    results[os.path.basename(job.findtext("item/name", "?"))] = job
failed = False


def error(path, text):
    global failed
    failed = True
    print(f"::error file={path}::{text}")


for path in files:
    name = os.path.basename(path)
    job = results.get(name)
    reports = job.findall("validationReport") if job is not None else []
    if not reports:
        detail = job.findtext("taskException/exceptionMessage") if job is not None else None
        error(path, detail or "no validation report")
        continue

    with open(path, "rb") as file:
        content = file.read()
    expected = {PDF_UA}
    if b"factur-x.xml" in content or b"/EmbeddedFile" in content:
        expected.add(PDF_A)
    # The metadata of a PDF/A or PDF/UA are not compressed
    declared = set()
    if re.search(rb"<pdfuaid:part>1</pdfuaid:part>|pdfuaid:part=[\"']1[\"']", content):
        declared.add(PDF_UA)
    if re.search(rb"<pdfaid:part>3</pdfaid:part>|pdfaid:part=[\"']3[\"']", content):
        declared.add(PDF_A)
    for standard in sorted(expected - declared):
        error(path, f"{standard} is not declared in the metadata")

    checked = set()
    for validation in reports:
        profile = validation.get("profileName", "")
        compliant = validation.get("isCompliant") == "true"
        checked.update(standard for standard in (PDF_A, PDF_UA) if standard in profile)
        print(f"{name}: {'compliant' if compliant else 'NOT COMPLIANT'} ({profile})")
        if compliant:
            continue
        error(path, f"does not conform to {profile or 'an unknown profile'}")
        for rule in validation.iter("rule"):
            if rule.get("status") == "failed":
                description = rule.findtext("description", "").strip()
                error(path, f"{rule.get('specification', '')} {rule.get('clause', '')}-{rule.get('testNumber', '')}: "
                            f"{description} ({rule.get('failedChecks', '?')}x)")
    for standard in sorted((declared | expected) - checked):
        error(path, f"no report for {standard}")
sys.exit(1 if failed else 0)
PY
