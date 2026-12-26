#!/usr/bin/env python3
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
"""Compares the times of pages between test shops on the same server (see README.md).

Calls the shops strictly alternating in random order and records per call the time to the first byte
and the CPU time of PHP and of the database. Shops with the same name are copies of each other: the difference
between them is the noise, and a difference between two names only counts if it is larger.
Only for test shops: it logs in and fills a basket.

Usage: times.py run <shop.json> <shop.json> … --out calls.jsonl [--rounds 50] [--seconds 570] [--lock file]
       times.py report <calls.jsonl> <name A> <name B> [--metric first_byte] [--json]
stdin of "run", one line each: password of the customer, password of the backend user, key of the REST API.
Linux, Python 3.9+, standard library only.
"""
import argparse
import http.client
import json
import os
import pathlib
import random
import re
import signal
import statistics
import sys
import time
import urllib.parse

import measure

METRICS = {'first_byte': 'Zeit bis zum ersten Byte', 'php': 'CPU-Zeit PHP', 'database': 'CPU-Zeit Datenbank'}
TICK = os.sysconf('SC_CLK_TCK')


def cpu_time(pid):
    """CPU time of a process with all its threads, also ended ones, in seconds (clock_getcpuclockid)."""
    return time.clock_gettime((~pid << 3) | 2)


def busy():
    """CPU time of the whole machine in seconds, including time taken by the host (steal)."""
    values = [int(value) for value in pathlib.Path('/proc/stat').read_text().split('\n', 1)[0].split()[1:9]]
    return (sum(values) - values[3] - values[4]) / TICK


class Processes:
    def __init__(self, shop):
        self.php = int(pathlib.Path(shop['php_pid']).read_text())
        self.database = int(pathlib.Path(shop['database_pid']).read_text())

    def read(self):
        workers = pathlib.Path(f'/proc/{self.php}/task/{self.php}/children').read_text().split()
        return {'php': {pid: cpu_time(int(pid)) for pid in workers}, 'database': {'0': cpu_time(self.database)}}

    def settled(self):
        """Work after the answer belongs to the page, too: waits until nothing moves any more."""
        before = self.read()
        for _ in range(400):
            time.sleep(0.004)
            now = self.read()
            if sum(sum(now[key].values()) - sum(before[key].values()) for key in now) < 0.0002:
                return now
            before = now
        return before


class TimedSession(measure.Session):
    def timed(self, path, method=None, payload=None):
        """Without redirects; the connection is new for every call."""
        headers = {'Host': self.base.netloc, 'User-Agent': 'nuevo5-measure', 'Accept-Encoding': 'gzip', 'Accept': '*/*', **self.extra}
        if self.cookies:
            headers['Cookie'] = '; '.join(f'{name}={value}' for name, value in self.cookies.items())
        data = None if payload is None else json.dumps(payload).encode()
        if data is not None:
            headers['Content-Type'] = 'application/json'
        connection = http.client.HTTPConnection(self.base.netloc, timeout=300)
        started = time.perf_counter()
        connection.request(method or 'GET', self.base.path + path, data, headers)
        response = connection.getresponse()
        first = time.perf_counter() - started
        size = len(response.read())
        connection.close()
        return response.status, first, size


class Shop(measure.Measurement):
    def __init__(self, path, passwords, pages):
        self.shop = json.loads(pathlib.Path(path).read_text())
        self.customer_password, self.backend_password, self.api_key = (passwords + ['', '', ''])[:3]
        self.sessions, self.processes, self.calls = {}, Processes(self.shop), 0
        self.pages = {page['id']: page for page in pages if page['group'] in self.shop['groups']}
        self.paths = {page['id']: re.sub(r'\{(\w+)\}', lambda match: urllib.parse.quote(str(self.shop['values'][match[1]])), page['path']).replace('[', '%5B').replace(']', '%5D')
                      for page in pages if page['id'] in self.pages}

    def session(self, kind):
        if kind == 'login':
            # Every sign-in is one of a new visitor and ends the other session of the user
            self.sessions.pop('admin', None)
            return TimedSession(self.shop['url'])
        if kind not in self.sessions:
            session = TimedSession(self.shop['url'])
            getattr(self, 'open_' + kind)(session)
            self.sessions[kind] = session
        return self.sessions[kind]

    def request(self, page):
        """The call alone, e.g. to fill the caches."""
        definition = self.pages[page]
        return self.session(definition['session']).timed(self.paths[page], definition.get('method'), self.payload(definition))

    def call(self, page):
        self.session(self.pages[page]['session'])
        before = self.processes.settled()
        status, first, size = self.request(page)
        after = self.processes.settled()
        same = before['php'].keys() == after['php'].keys()
        return {'status': status, 'size': size, 'first_byte': first * 1000,
                'php': sum(after['php'].values()) - sum(before['php'].values()) if same else None,
                'database': after['database']['0'] - before['database']['0']}


def usable(block, limit):
    return block['foreign'] <= limit and all(call['status'] == 200 and call['php'] is not None for call in block['calls'].values())


def read_blocks(path):
    file = pathlib.Path(path)
    return [json.loads(line) for line in file.read_text().splitlines()] if file.exists() else []


def foreign_load(seconds):
    started, used = time.perf_counter(), busy()
    time.sleep(seconds)
    return (busy() - used) / (time.perf_counter() - started)


def run(args, passwords):
    pages = [page for page in json.loads(pathlib.Path(args.pages).read_text())
             if (not args.group or page['group'] in args.group) and (not args.page or page['id'] in args.page)]
    names = [str(pathlib.Path(path).stem) for path in args.shops]
    done = {}
    for block in read_blocks(args.out):
        done[block['page']] = done.get(block['page'], 0) + usable(block, args.foreign)
    lock = pathlib.Path(args.lock) if args.lock else None
    if lock and lock.exists() and time.time() - lock.stat().st_mtime < 900:
        raise SystemExit('Another measurement is running')
    signal.signal(signal.SIGTERM, lambda *_: sys.exit(1))
    signal.signal(signal.SIGHUP, lambda *_: sys.exit(1))
    window, ends = time.strftime('%Y-%m-%d %H:%M:%S'), time.monotonic() + args.seconds
    try:
        if lock:
            lock.touch()
            time.sleep(args.settle)
        load = foreign_load(5)
        if load > args.foreign:
            print(f'Not quiet: {load:.1f} cores in use by others', file=sys.stderr)
            return 3
        shops = {name: Shop(path, passwords, pages) for name, path in zip(names, args.shops)}
        pages = [page for page in pages if any(page['id'] in shop.pages for shop in shops.values())]
        for _ in range(args.warm_up):
            for page in pages:
                if time.monotonic() >= ends:
                    break
                for shop in shops.values():
                    if page['id'] in shop.pages and done.get(page['id'], 0) < args.rounds:
                        shop.request(page['id'])
        blocks, loads = 0, []
        with open(args.out, 'a') as out:
            while time.monotonic() < ends:
                left = [page['id'] for page in pages if done.get(page['id'], 0) < args.rounds]
                if not left:
                    break
                random.shuffle(left)
                for page in left:
                    order = [name for name in names if page in shops[name].pages]
                    random.shuffle(order)
                    started, used, own = time.perf_counter(), busy(), time.process_time()
                    before = [shops[name].processes.read() for name in order]
                    calls = {name: shops[name].call(page) for name in order}
                    after = [shops[name].processes.read() for name in order]
                    elapsed = time.perf_counter() - started
                    mine = time.process_time() - own + sum(
                        sum(end[key].values()) - sum(start[key].values()) for start, end in zip(before, after) for key in end)
                    block = {'window': window, 'page': page, 'order': order, 'calls': calls,
                             'names': {name: shops[name].shop['name'] for name in order},
                             'foreign': round(max(0.0, (busy() - used - mine) / elapsed), 2)}
                    out.write(json.dumps(block) + '\n')
                    done[page] = done.get(page, 0) + usable(block, args.foreign)
                    blocks += 1
                    loads.append(block['foreign'])
                    if time.monotonic() >= ends:
                        break
        missing = {page['id']: args.rounds - done.get(page['id'], 0) for page in pages if done.get(page['id'], 0) < args.rounds}
        print(f"{window}: {blocks} blocks, others used {statistics.mean(loads or [0]):.2f} cores on average, "
              f"{sum(load > args.foreign for load in loads)} blocks discarded, missing: {missing or 'nothing'}")
        return 0 if not missing else 2
    finally:
        if lock:
            lock.unlink(missing_ok=True)


def percentile(values, share):
    values = sorted(values)
    return values[min(len(values) - 1, int(share * len(values)))]


def interval(one, two):
    """95 % range of the difference of the medians, by drawing whole rounds again; same draws in every report."""
    draw, differences, rounds = random.Random(5), [], range(len(one))
    for _ in range(1000):
        chosen = [draw.randrange(len(one)) for _ in rounds]
        differences.append(statistics.median(x for i in chosen for x in two[i]) - statistics.median(x for i in chosen for x in one[i]))
    return percentile(differences, 0.025), percentile(differences, 0.975)


def evaluate(blocks, first, second, metric, limit):
    """Rows of one metric: medians and 95th percentiles of both names, noise and verdict."""
    pages = {}
    for block in blocks:
        if usable(block, limit) and {first, second} <= set(block['names'].values()):
            pages.setdefault(block['page'], []).append(block)
    scale = 1 if metric == 'first_byte' else 1000

    def values(block, name):
        return [call[metric] * scale for shop, call in block['calls'].items() if block['names'][shop] == name]

    def copies(rounds, name):
        shops = sorted(shop for shop, label in rounds[0]['names'].items() if label == name)
        return [statistics.median(block['calls'][shop][metric] * scale for block in rounds) for shop in shops]

    noise = {}
    for page, rounds in pages.items():
        medians = [found for found in (copies(rounds, first), copies(rounds, second)) if len(found) > 1]
        if medians:
            noise[page] = max((max(found) - min(found)) / (statistics.mean(found) or 1) for found in medians)
    # One control per page is a single draw: no page counts as quieter than most pages are.
    general = percentile(noise.values(), 0.9) if noise else None
    rows = {}
    for page, rounds in pages.items():
        one, two = [values(block, first) for block in rounds], [values(block, second) for block in rounds]
        flat = [[value for entry in side for value in entry] for side in (one, two)]
        medians = [statistics.median(side) for side in flat]
        change = (medians[1] - medians[0]) / (medians[0] or medians[1] or 1)
        low, high = interval(one, two)
        threshold = max(noise.get(page, 0), general or 0)
        verdict = 'unbekannt' if general is None else 'gleich' if abs(change) <= threshold or low <= 0 <= high \
            else 'schneller' if change < 0 else 'langsamer'
        rows[page] = {'rounds': len(rounds), 'median': medians, 'p95': [percentile(side, 0.95) for side in flat],
                      'change': change, 'interval': [low, high], 'noise': threshold, 'verdict': verdict}
    return rows


def report(args):
    blocks = [block for path in args.results for block in read_blocks(path)]
    titles = {page['id']: page['title'] for page in json.loads(pathlib.Path(args.pages).read_text())}
    result = {metric: evaluate(blocks, args.a, args.b, metric, args.foreign) for metric in args.metric or METRICS}
    if args.json:
        print(json.dumps(result, ensure_ascii=False, indent=1))
        return
    number = lambda value: f'{value:.1f}'.replace('.', ',')
    for metric, rows in result.items():
        print(f'\n**{METRICS[metric]} in ms: A = {args.a}, B = {args.b}**\n')
        print('| Seite | A Median | B Median | A 95 % | B 95 % | Unterschied | Rauschen | Ergebnis B | Runden |')
        print('|---' * 9 + '|')
        for page in [page for page in titles if page in rows]:
            row = rows[page]
            print(f"| {titles[page]} | {number(row['median'][0])} | {number(row['median'][1])} | {number(row['p95'][0])} | {number(row['p95'][1])} | "
                  f"{number(row['change'] * 100)} % | ± {number(row['noise'] * 100)} % | {row['verdict']} | {row['rounds']} |")


def main():
    parser = argparse.ArgumentParser(description='Compares times of test shops')
    commands = parser.add_subparsers(dest='command', required=True)
    runs = commands.add_parser('run')
    runs.add_argument('shops', nargs='+')
    runs.add_argument('--out', required=True, help='raw values, one line per page and round; further windows are added')
    runs.add_argument('--group', action='append')
    runs.add_argument('--page', action='append')
    runs.add_argument('--rounds', type=int, default=50, help='usable rounds per page, counted over all windows')
    runs.add_argument('--seconds', type=int, default=570, help='length of the window, with --settle and the warm-up')
    runs.add_argument('--warm-up', type=int, default=4)
    runs.add_argument('--lock', help='file that tells other work to wait; removed at the end')
    runs.add_argument('--settle', type=int, default=0, help='seconds between creating the lock and the first call')
    reports = commands.add_parser('report')
    reports.add_argument('results', nargs='+', help='one or more files, then the two names')
    reports.add_argument('a')
    reports.add_argument('b')
    reports.add_argument('--metric', action='append', choices=METRICS)
    reports.add_argument('--json', action='store_true')
    for command in (runs, reports):
        command.add_argument('--pages', default=str(measure.HERE / 'pages.json'))
        command.add_argument('--foreign', type=float, default=1.5, help='rounds with more cores in use by others do not count')
    args = parser.parse_args()
    if args.command == 'report':
        report(args)
        return 0
    return run(args, [] if sys.stdin.isatty() else sys.stdin.read().splitlines())


if __name__ == '__main__':
    sys.exit(main())
