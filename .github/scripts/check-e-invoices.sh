#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Validates e-invoices (CII XML) with the KoSIT validator and the XRechnung configuration, which contains the
# schemas and schematron rules of EN 16931 (CEN) and XRechnung. Runs only in the CI, never in the shop.
#
# Tools (Apache-2.0, https://github.com/itplr-kosit), fixed versions, checked with the SHA-256 published by GitHub:
#   validator 1.6.3 (standalone jar), configuration xrechnung 3.0.2, release 2026-08-31
#
# Usage: bash .github/scripts/check-e-invoices.sh <directory with *.xml>
set -euo pipefail

dir="${1:?usage: check-e-invoices.sh <directory>}"
validator_url="https://github.com/itplr-kosit/validator/releases/download/v1.6.3/validator-1.6.3-standalone.jar"
validator_sha256="799e64befca97d4080e03608c80b85dd5a5ecc5f4ae4f35d1116ec2855b9a7c9"
config_url="https://github.com/itplr-kosit/validator-configuration-xrechnung/releases/download/v2026-08-31/xrechnung-3.0.2-validator-configuration-2026-08-31.zip"
config_sha256="2530cd107c414511c5d0462ec10f886910395abfca820db82e83d70bf01221a8"

shopt -s nullglob
files=("$dir"/*.xml)
if [ ${#files[@]} -eq 0 ]; then
    echo "::error::No e-invoices found in ${dir}"
    exit 1
fi

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

curl -fsSL --retry 3 -o "$work/validator.jar" "$validator_url"
curl -fsSL --retry 3 -o "$work/config.zip" "$config_url"
echo "${validator_sha256}  $work/validator.jar" | sha256sum -c -
echo "${config_sha256}  $work/config.zip" | sha256sum -c -

mkdir -p "$work/config" "$work/reports"
unzip -q "$work/config.zip" -d "$work/config"
scenarios="$(find "$work/config" -name scenarios.xml | head -n 1)"
if [ -z "$scenarios" ]; then
    echo "::error::scenarios.xml not found in the validator configuration"
    exit 1
fi
repository="$(dirname "$scenarios")"

java -version 2>&1 | head -n 1
# The exit code of the validator is not used; the reports decide.
java -jar "$work/validator.jar" -s "$scenarios" -r "$repository" -o "$work/reports" "${files[@]}" || true

python3 - "$work/reports" "${files[@]}" <<'PY'
import os
import sys
import xml.etree.ElementTree as ET

REP = "{http://www.xoev.de/de/validator/varl/1}"
reports, files = sys.argv[1], sys.argv[2:]
failed = False
for path in files:
    name = os.path.splitext(os.path.basename(path))[0]
    report = os.path.join(reports, name + "-report.xml")
    if not os.path.isfile(report):
        print(f"::error file={path}::no validation report")
        failed = True
        continue
    root = ET.parse(report).getroot()
    accepted = root.find(f"{REP}assessment/{REP}accept") is not None
    matched = root.find(f".//{REP}scenarioMatched")
    names = [e.text for e in matched.iter() if e.tag.endswith("}name") and e.text] if matched is not None else []
    scenario_name = names[0] if names else "no scenario matched"
    messages = root.iter(f"{REP}message")
    errors, warnings = [], []
    for message in messages:
        text = " ".join("".join(message.itertext()).split())
        level = message.get("level", "")
        code = message.get("code", "")
        (errors if level == "error" else warnings).append(f"{code} {text}".strip())
    status = "accepted" if accepted else "REJECTED"
    print(f"{os.path.basename(path)}: {status} ({scenario_name})")
    for warning in warnings:
        print(f"  warning: {warning}")
    for error in errors:
        print(f"::error file={path}::{error}")
    if not accepted:
        failed = True
sys.exit(1 if failed else 0)
PY
