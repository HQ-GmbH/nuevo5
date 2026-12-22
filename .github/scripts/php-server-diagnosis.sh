#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# To be sourced by the accessibility scripts: detects and reports crashes of the PHP built-in web server that runs
# with several workers (PHP_CLI_SERVER_WORKERS). A crashed PHP process leaves nothing in the PHP error log.

# php_server_crashed <pid> <expected workers>: true if the server or one of its workers is gone. "kill -0" also
# succeeds for a terminated child that has not been reaped yet (state Z), so the process state is checked.
php_server_crashed() {
    local state workers
    state="$(ps -o stat= -p "$1" 2> /dev/null | tr -d ' ' || true)"
    [[ -z "$state" || "$state" == Z* ]] && return 0
    workers="$(ps -o stat= --ppid "$1" 2> /dev/null | grep -vc '^Z' || true)"
    [[ "$workers" -lt "$2" ]]
}

# php_server_report <pid> <expected workers> <request log of tests/accessibility/router.php>
php_server_report() {
    local status
    sleep 1 # a crashing process is still listed as running for a moment
    if ! php_server_crashed "$1" "$2"; then
        echo "Eingebauter Webserver (PID $1) läuft noch, alle $2 Kindprozesse auch."
        return 0
    fi
    echo "::error::Eingebauter Webserver (PID $1) oder ein Kindprozess ist abgestürzt"
    ps -o pid=,stat=,args= -p "$1" --ppid "$1" 2> /dev/null | cut -c1-100 || true
    if ! kill -0 "$1" 2> /dev/null || [[ "$(ps -o stat= -p "$1" 2> /dev/null)" == Z* ]]; then
        wait "$1" 2> /dev/null && status=0 || status=$?
        echo "Exit-Code des Hauptprozesses: $status (ab 128: Signal = Exit-Code minus 128, 139 = SIGSEGV)"
    fi
    echo "--- Anfragen ohne Ende (Prozess, Methode, Pfad): dabei ist der jeweilige Prozess abgestürzt"
    awk '$1 == "start" { open[$2] = $3 " " $4 } $1 == "end" { delete open[$2] }
        END { for (pid in open) print pid, open[pid] }' "$3" 2> /dev/null || true
    echo "--- Kernel-Meldungen zu PHP"
    { sudo -n dmesg 2> /dev/null || dmesg 2> /dev/null; } | grep -iE 'segfault|php|oom|killed process' | tail -n 10 || true
}
