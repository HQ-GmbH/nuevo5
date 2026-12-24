#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Runs checks of a CI job beside its other steps; every check keeps its own step with its own log and result.
#
#   background.sh start <name> <command>...   starts the command and returns at once. Commands run one after another in
#                                             the order of their start, with low priority, whatever their results are.
#   background.sh wait <name>                 waits for the command, prints its output and exits with its exit code;
#                                             a command that was never started or ended without a result is an error.
#
# The output appears in the log of the "wait" step. Files that GitHub reads at the end of a step (GITHUB_ENV,
# GITHUB_OUTPUT, GITHUB_STEP_SUMMARY) belong to the "start" step, so commands that write them must not run here.
set -euo pipefail

mode="${1:-}"
name="${2:-}"
[[ "$name" =~ ^[a-z0-9-]+$ ]] || { echo "usage: $0 start <name> <command>... | wait <name>" >&2; exit 2; }
dir="${BACKGROUND_DIR:-${RUNNER_TEMP:-/tmp}/background}"
mkdir -p "$dir"

running() { [[ -s "$dir/$1.pid" ]] && kill -0 "$(cat "$dir/$1.pid")" 2>/dev/null; }

case "$mode" in
    start)
        shift 2
        [[ $# -gt 0 ]] || { echo "No command for ${name}" >&2; exit 2; }
        [[ ! -e "$dir/$name.pid" ]] || { echo "${name} was already started" >&2; exit 2; }
        before="$(cat "$dir/last" 2>/dev/null || true)"
        echo "$name" >"$dir/last"
        # shellcheck disable=SC2016 # expanded by the inner shell
        nohup setsid nice -n 10 bash -c '
            dir="$1"; name="$2"; before="$3"; shift 3
            if [[ -n "$before" ]]; then
                while [[ ! -e "$dir/$before.exit" ]] && kill -0 "$(cat "$dir/$before.pid")" 2>/dev/null; do sleep 1; done
            fi
            SECONDS=0
            "$@"
            code=$?
            echo "[${SECONDS} s]"
            echo "$code" >"$dir/$name.exit.tmp" && mv "$dir/$name.exit.tmp" "$dir/$name.exit"
        ' bash "$dir" "$name" "$before" "$@" >"$dir/$name.log" 2>&1 </dev/null &
        echo $! >"$dir/$name.pid"
        ;;
    wait)
        while [[ ! -e "$dir/$name.exit" ]] && running "$name"; do sleep 1; done
        [[ -e "$dir/$name.log" ]] && cat "$dir/$name.log"
        if [[ ! -s "$dir/$name.exit" ]]; then
            echo "::error::${name}: no result (not started or ended early)"
            exit 1
        fi
        exit "$(cat "$dir/$name.exit")"
        ;;
    *)
        echo "usage: $0 start <name> <command>... | wait <name>" >&2
        exit 2
        ;;
esac
