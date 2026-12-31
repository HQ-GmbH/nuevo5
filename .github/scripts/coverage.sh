#!/usr/bin/env bash
# Test coverage of the PHP core: runs the unit tests and the functional tests (in parts) with Xdebug and prints the
# merged result (coverage-report.php). Used by the workflow "Testabdeckung"; whether the tests pass is checked by the CI,
# here only the reports count: Xdebug may crash when PHP ends, after the report has been written, and warnings of PHPUnit
# about @covers also set the exit code. A run that breaks off earlier leaves no report and fails.
#
# Usage: bash .github/scripts/coverage.sh <new directory for copies and reports>   (needs an installed shop, make init)
set -euo pipefail

work=${1:?directory missing}
root=$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)
parts=${COVERAGE_PARTS:-3}
cd "$root"
mkdir -p "$work"
php -r 'exit(extension_loaded("xdebug") ? 0 : 1);' || { echo "Xdebug fehlt." >&2; exit 2; }
export XDEBUG_MODE=coverage

php -d memory_limit=-1 tests/phpunit.php --config tests/phpunit_unit.xml.dist --coverage-clover "$work/unit.xml" > "$work/unit.log" 2>&1 || echo "Unit-Tests: Exit-Code $?"
grep -aE '^(OK|Tests:)' "$work/unit.log" || true
php tests/phpunit-parallel.php --parts="$parts" --php='php -d memory_limit=-1' --keep --work="$work/parts" -- --exclude-group=elasticSearch --coverage-clover coverage.xml > "$work/functional.log" 2>&1 || echo "Funktionstests: Exit-Code $?"
grep -aE '^(OK|Tests:|FEHLER: |Nicht gelaufen)' "$work/functional.log" || true

reports=("$work/unit.xml")
for part in $(seq "$parts"); do
    reports+=("$work/parts/part-$part/coverage.xml")
done
php -d memory_limit=-1 .github/scripts/coverage-report.php "${reports[@]}" || { tail -n 60 "$work/unit.log" "$work/functional.log"; exit 1; }
