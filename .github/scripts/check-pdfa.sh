#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Checks ZUGFeRD/Factur-X PDFs for PDF/A conformance with veraPDF. The flavour (PDF/A-3b) is taken from the XMP
# metadata of each PDF; every PDF must declare PDF/A-3 and pass. Runs only in the CI, never in the shop.
#
# Tool: veraPDF greenfield 1.30.4 (GPL-3.0 or MPL-2.0, https://verapdf.org), fixed version from
# https://software.verapdf.org/rel/1.30/. The SHA-256 below was taken on 2026-12-19 after checking the GPG signature
# of the installer against the key of the veraPDF tech lead (fingerprint 13DD 102B 4DD6 9354 D12D E5A8 3184 8632
# 78B1 7FE7). A new version needs the same check before its SHA-256 is entered here.
#
# Usage: bash .github/scripts/check-pdfa.sh <directory with *.pdf>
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

curl -fsSL --retry 3 -o "$work/installer.zip" "$installer_url"
echo "${installer_sha256}  $work/installer.zip" | sha256sum -c -

python3 -c 'import sys, zipfile; zipfile.ZipFile(sys.argv[1]).extractall(sys.argv[2])' "$work/installer.zip" "$work/inst"
printf 'INSTALL_PATH=%s\n' "$work/verapdf" > "$work/install.properties"
(cd "$work/inst/verapdf-greenfield-${version}" && java -jar "verapdf-izpack-installer-${version}.jar" -options "$work/install.properties" >/dev/null)

java -version 2>&1 | head -n 1
"$work/verapdf/verapdf" --version | head -n 1
# The exit code of veraPDF is not used; the report decides.
"$work/verapdf/verapdf" --format mrr "${files[@]}" > "$work/report.xml" || true

python3 - "$work/report.xml" "${files[@]}" <<'PY'
import os
import sys
import xml.etree.ElementTree as ET

report, files = sys.argv[1], sys.argv[2:]
root = ET.parse(report).getroot()
results = {}
for job in root.iter("job"):
    item = job.find("item/name")
    name = os.path.basename(item.text) if item is not None and item.text else "?"
    results[name] = job
failed = False
for path in files:
    name = os.path.basename(path)
    job = results.get(name)
    validation = job.find("validationReport") if job is not None else None
    if validation is None:
        error = job.find("taskException/exceptionMessage") if job is not None else None
        detail = error.text if error is not None and error.text else "no validation report"
        print(f"::error file={path}::{detail}")
        failed = True
        continue
    profile = validation.get("profileName", "")
    compliant = validation.get("isCompliant") == "true"
    print(f"{name}: {'compliant' if compliant else 'NOT COMPLIANT'} ({profile})")
    if "PDF/A-3" not in profile:
        print(f"::error file={path}::expected a PDF/A-3 profile, got {profile or 'none'}")
        failed = True
    if not compliant:
        failed = True
        for rule in validation.iter("rule"):
            if rule.get("status") == "failed":
                description = rule.findtext("description", "").strip()
                print(f"::error file={path}::{rule.get('specification', '')} {rule.get('clause', '')}-{rule.get('testNumber', '')}: "
                      f"{description} ({rule.get('failedChecks', '?')}x)")
sys.exit(1 if failed else 0)
PY
