#!/usr/bin/env python3
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
"""Measures pages of a test shop: database queries, memory, transferred sizes, requests, HTTP cache (see README.md).

Counts and sizes do not depend on the load of the server; times are only recorded with --times.
Only for test shops: it logs in, fills a basket and switches on the slow query log of the database server.

Usage: measure.py run <shop.json> --out result.json [--group storefront] [--times]
       measure.py compare <before.json> <after.json>
       measure.py queries <result.json> <page> [--all]
stdin of "run", one line each: password of the customer, password of the backend user, key of the REST API.
Python 3.9+, standard library only.
"""
import argparse
import base64
import gzip
import html
import html.parser
import http.client
import json
import os
import pathlib
import re
import statistics
import subprocess
import sys
import time
import urllib.parse
import uuid

MARK = '/* nuevo5-measure */'
HERE = pathlib.Path(__file__).resolve().parent


def fill(value, values):
    """Puts the values into the placeholders {name} of the payload of a page."""
    if isinstance(value, dict):
        return {key: fill(entry, values) for key, entry in value.items()}
    return re.sub(r'\{(\w+)\}', lambda match: str(values[match[1]]), value) if isinstance(value, str) else value


def shape(sql):
    """Query without its values, so that the same query in a loop is recognised."""
    sql = re.sub(r"'(?:[^'\\]|\\.|'')*'", '?', sql)
    sql = re.sub(r'\b\d+(?:\.\d+)?\b', '?', sql)
    sql = re.sub(r'\s+', ' ', sql).strip()
    return re.sub(r'\(\s*\?(?:\s*,\s*\?)+\s*\)', '(?)', sql)


class Database:
    """Reads the queries of one request from the table mysql.slow_log."""

    SETTINGS = ('slow_query_log', 'log_output', 'long_query_time', 'min_examined_row_limit', 'log_slow_filter')

    def __init__(self, command, schema):
        self.command, self.schema, self.before = command, schema, {}

    def query(self, sql):
        # The own connection never reaches the log: its limit is far above the duration of a query.
        done = subprocess.run([*self.command, '--batch', '--skip-column-names',
                               '--init-command=SET SESSION long_query_time=3600 ' + MARK],
                              input=sql, capture_output=True, text=True)
        if done.returncode:
            raise SystemExit('Database: ' + done.stderr.strip())
        return [line.split('\t') for line in done.stdout.splitlines()]

    def start(self):
        names = ','.join(f"'{name}'" for name in self.SETTINGS)
        self.before = dict(self.query(f'SHOW GLOBAL VARIABLES WHERE Variable_name IN ({names})'))
        self.query("SET GLOBAL log_output='TABLE'; SET GLOBAL min_examined_row_limit=0; SET GLOBAL long_query_time=0;"
                   + ("SET GLOBAL log_slow_filter='';" if 'log_slow_filter' in self.before else '')
                   + 'SET GLOBAL slow_query_log=1')

    def stop(self):
        for name, value in self.before.items():
            number = re.fullmatch(r'[\d.]+', value)
            self.query(f'SET GLOBAL {name}=' + (value if number else f"'{value}'"))
        self.query('TRUNCATE mysql.slow_log')

    def clear(self):
        self.query('TRUNCATE mysql.slow_log')

    def read(self):
        rows = self.query('SELECT rows_examined, rows_sent, TIME_TO_SEC(query_time) * 1000, HEX(sql_text) FROM mysql.slow_log '
                          f"WHERE db='{self.schema}' ORDER BY start_time, thread_id")
        result = []
        for examined, sent, duration, text in rows:
            sql = re.sub(r'\s+', ' ', bytes.fromhex(text).decode('utf-8', 'replace')).strip()
            caller = re.search(r'\s*/\*@ (.*?) \*/', sql)
            sql = re.sub(r'\s*/\*@ .*? \*/', '', sql)
            # Sessions and users contain access data; the values of a session also differ in every request.
            if 's_core_sessions' in sql or 's_core_auth' in sql:
                sql = shape(sql)
            if MARK not in sql and re.match(r'\(?\s*(select|insert|update|delete|replace|show|with|truncate)\b', sql, re.I):
                result.append({'examined': int(examined), 'sent': int(sent), 'ms': round(float(duration), 2), 'sql': sql, **({'caller': caller[1]} if caller else {})})
        return result


class Answer:
    def __init__(self, response, body, duration):
        self.status, self.headers, self.body, self.duration = response.status, response.headers, body, duration
        self.transferred = len(body)
        if response.headers.get('Content-Encoding') == 'gzip':
            self.body = gzip.decompress(body)

    @property
    def text(self):
        return self.body.decode('utf-8', 'replace')


class Session:
    """One visitor with cookies."""

    def __init__(self, base):
        self.base = urllib.parse.urlparse(base.rstrip('/'))
        self.cookies, self.extra = {}, {}

    def call(self, path, form=None, payload=None, headers=None, redirects=5, method=None):
        data, send = None, {'Host': self.base.netloc, 'User-Agent': 'nuevo5-measure', 'Accept-Encoding': 'gzip',
                            'Accept': '*/*', **self.extra, **(headers or {})}
        if self.cookies:
            send['Cookie'] = '; '.join(f'{name}={value}' for name, value in self.cookies.items())
        if form is not None:
            data = urllib.parse.urlencode(form).encode()
            send['Content-Type'] = 'application/x-www-form-urlencoded'
        elif payload is not None:
            data = json.dumps(payload).encode()
            send['Content-Type'] = 'application/json'
        kind = http.client.HTTPSConnection if self.base.scheme == 'https' else http.client.HTTPConnection
        connection = kind(self.base.netloc, timeout=300)
        started = time.perf_counter()
        connection.request(method or ('GET' if data is None else 'POST'), self.base.path + path, data, send)
        response = connection.getresponse()
        answer = Answer(response, response.read(), time.perf_counter() - started)
        connection.close()
        for cookie in answer.headers.get_all('Set-Cookie') or []:
            name, value = cookie.split(';')[0].split('=', 1)
            self.cookies.pop(name, None)
            if value and value != 'deleted':
                self.cookies[name] = value
        if redirects and answer.status in (301, 302, 303, 307):
            target = urllib.parse.urlparse(urllib.parse.urljoin(self.base.geturl() + path, answer.headers['Location']))
            return self.call(target.path + ('?' + target.query if target.query else ''), headers=headers, redirects=redirects - 1)
        return answer

    def shop_token(self):
        token = self.call('/csrftoken').headers.get('X-CSRF-Token') or ''
        self.cookies['__csrf_token-1'] = token
        return token


class Assets(html.parser.HTMLParser):
    """Files a browser loads with the page: styles, scripts and images (first candidate, the size for a simple display)."""

    def __init__(self, text):
        super().__init__()
        self.styles, self.scripts, self.images, self.lazy, self.ajax = [], [], [], [], []
        self.without_size, self.priority, self.picture, self.chosen, self.noscript = 0, 0, False, False, 0
        self.feed(text)

    @staticmethod
    def first(srcset):
        return (srcset or '').split(',')[0].strip().split(' ')[0]

    def handle_starttag(self, tag, attributes):
        data = dict(attributes)
        if data.get('data-controllerurl'):
            self.ajax.append(data['data-controllerurl'])
        if tag == 'noscript':
            self.noscript += 1
        elif self.noscript:
            return
        elif tag == 'link' and 'stylesheet' in (data.get('rel') or ''):
            self.styles.append(data.get('href'))
        elif tag == 'script' and data.get('src'):
            self.scripts.append(data['src'])
        elif tag == 'picture':
            self.picture, self.chosen = True, None
        elif tag == 'source' and self.picture and not self.chosen:
            self.chosen = self.first(data.get('srcset'))
        elif tag == 'img':
            address = (self.chosen if self.picture else None) or self.first(data.get('srcset')) or data.get('src')
            if not address or address.startswith('data:'):
                return
            self.without_size += not (data.get('width') and data.get('height'))
            self.priority += data.get('fetchpriority') == 'high'
            (self.lazy if data.get('loading') == 'lazy' else self.images).append(address)

    def handle_startendtag(self, tag, attributes):
        self.handle_starttag(tag, attributes)
        self.handle_endtag(tag)

    def handle_endtag(self, tag):
        if tag == 'noscript':
            self.noscript = max(0, self.noscript - 1)
        elif tag == 'picture':
            self.picture = False


class Measurement:
    def __init__(self, shop, passwords, repeat, times, warm_up=5):
        self.shop, self.repeat, self.times, self.warm_up = shop, repeat, times, warm_up
        self.customer_password, self.backend_password, self.api_key = (passwords + ['', '', ''])[:3]
        self.database = Database(shop['database'], shop['schema'])
        self.memory_log = pathlib.Path(shop['memory_log'])
        self.sessions, self.files, self.calls = {}, {}, 0

    def session(self, kind):
        if kind == 'login':
            # Every sign-in is one of a new visitor and ends the other session of the user
            self.sessions.pop('admin', None)
            return Session(self.shop['url'])
        if kind not in self.sessions:
            session = Session(self.shop['url'])
            getattr(self, 'open_' + kind)(session)
            self.sessions[kind] = session
        return self.sessions[kind]

    def payload(self, page):
        self.calls += 1
        return fill(page.get('payload'), {**self.shop['values'], 'backend_user': self.shop['backend_user'],
                                          'backend_password': self.backend_password, 'call': self.calls})

    def open_guest(self, session):
        session.call('/')

    def open_basket(self, session):
        session.call('/')
        token = session.shop_token()
        for number, quantity in self.shop['basket']:
            session.call('/checkout/ajaxAddArticleCart', {'sAdd': number, 'sQuantity': quantity, '__csrf_token': token})

    def open_customer(self, session):
        self.open_basket(session)
        answer = session.call('/account/login/sTarget/account/sTargetAction/index', {
            'email': self.shop['customer'], 'password': self.customer_password, '__csrf_token': session.cookies['__csrf_token-1']})
        if 'account--menu' not in answer.text and '/account/logout' not in answer.text:
            raise SystemExit(f"Customer {self.shop['customer']}: login failed")
        session.shop_token()

    def open_admin(self, session):
        answer = session.call('/admin-api/v1/auth/login', payload={'username': self.shop['backend_user'], 'password': self.backend_password})
        if answer.status != 200:
            raise SystemExit(f'Admin API: login failed ({answer.status})')
        session.extra['X-CSRF-Token'] = json.loads(answer.text)['csrfToken']

    def open_rest(self, session):
        key = base64.b64encode(f"{self.shop['backend_user']}:{self.api_key}".encode()).decode()
        session.extra['Authorization'] = 'Basic ' + key

    def file(self, address):
        """Raw and transferred size of a file of the shop; None if it lies elsewhere."""
        target = urllib.parse.urlparse(urllib.parse.urljoin(self.shop['url'] + '/', html.unescape(address)))
        if target.netloc != urllib.parse.urlparse(self.shop['url']).netloc:
            return None
        path = target.path + ('?' + target.query if target.query else '')
        if path not in self.files:
            answer = Session(f'{target.scheme}://{target.netloc}').call(path)
            self.files[path] = {'raw': len(answer.body), 'transferred': answer.transferred} if answer.status == 200 else None
        return self.files[path]

    def memory(self, identifier):
        """The request writes its line at the very end; nothing of it follows after that."""
        for _ in range(200):
            for line in reversed(self.memory_log.read_text().splitlines() if self.memory_log.exists() else []):
                entry = json.loads(line)
                if entry['id'] == identifier:
                    return entry
            time.sleep(0.02)
        return None

    def once(self, page):
        session, identifier = self.session(page['session']), uuid.uuid4().hex
        self.database.clear()
        answer = session.call(page['path'], payload=self.payload(page), headers={'X-Measure-Id': identifier}, redirects=0, method=page.get('method'))
        memory = self.memory(identifier)
        queries = self.database.read()
        return answer, memory, queries

    def page(self, page):
        for _ in range(self.warm_up):
            self.once(page)
        runs = [self.once(page) for _ in range(self.repeat)]
        # A statistic or a cleanup may add queries to a single run: the run in the middle counts.
        runs.sort(key=lambda run: len(run[2]))
        answer, _, queries = runs[len(runs) // 2]
        # Compiling a template or filling a cache only ever adds memory: the smallest value is the one of the page.
        memory = min((run[1] for run in runs if run[1]), key=lambda entry: entry['peak'], default=None)
        reads = [entry['sql'] for entry in queries if re.match(r'\(?\s*(select|show|with)', entry['sql'], re.I)]
        shapes = [shape(sql) for sql in reads]
        result = {
            'status': answer.status,
            'queries': len(queries),
            'writes': len(queries) - len(reads),
            'identical': len(reads) - len(set(reads)),
            'similar': len(shapes) - len(set(shapes)),
            'rows_examined': sum(entry['examined'] for entry in queries),
            'query_range': [len(runs[0][2]), len(runs[-1][2])],
            'memory': memory and memory['peak'],
            'php_files': memory and memory['files'],
            'body': {'raw': len(answer.body), 'transferred': answer.transferred},
            'cache': {name: answer.headers.get(name) for name in ('Cache-Control', 'Age', 'X-Shopware-Cache-Id', 'ETag') if answer.headers.get(name)},
            'sets_cookie': bool(answer.headers.get_all('Set-Cookie')),
            'statements': queries,
        }
        if self.times:
            result['time_ms'] = round(statistics.median(run[0].duration for run in runs) * 1000, 1)
        if 'text/html' in (answer.headers.get('Content-Type') or ''):
            assets = Assets(answer.text)
            for name in ('styles', 'scripts', 'images', 'lazy'):
                files = [self.file(address) for address in dict.fromkeys(getattr(assets, name)) if address]
                files = [entry for entry in files if entry]
                result[name] = {'count': len(files), 'raw': sum(entry['raw'] for entry in files),
                                'transferred': sum(entry['transferred'] for entry in files)}
            result['images_without_size'] = assets.without_size
            result['images_with_priority'] = assets.priority
            result['later_requests'] = len(set(assets.ajax))
        return result

    def run(self, pages):
        result = {'shop': self.shop['name'], 'url': self.shop['url'], 'pages': {}}
        self.database.start()
        try:
            for page in pages:
                try:
                    measured = self.page(page)
                except (OSError, http.client.HTTPException) as error:
                    measured = {'status': 0, 'error': str(error)}
                measured['title'], measured['group'] = page['title'], page['group']
                result['pages'][page['id']] = measured
                print(f"{measured['status']:>4} {page['id']:<28} {measured.get('queries', '-'):>5} queries, "
                      f"{measured.get('identical', '-'):>3} identical, {measured.get('similar', '-'):>4} similar", file=sys.stderr)
        finally:
            self.database.stop()
        return result


def size(value):
    return '–' if value is None else f'{value / 1024:.0f}'


ROWS = (
    ('Abfragen', lambda page: page['queries'], str),
    ('gleiche', lambda page: page['identical'], str),
    ('ähnliche', lambda page: page['similar'], str),
    ('Zeilen gelesen', lambda page: page['rows_examined'], str),
    ('Speicher KB', lambda page: page['memory'], size),
    ('HTML KB', lambda page: page['body']['raw'], size),
    ('HTML KB komprimiert', lambda page: page['body']['transferred'], size),
    ('CSS KB', lambda page: page.get('styles', {}).get('transferred'), size),
    ('JS KB', lambda page: page.get('scripts', {}).get('transferred'), size),
    ('Bilder sofort', lambda page: page.get('images', {}).get('count'), lambda value: '–' if value is None else str(value)),
    ('Bilder sofort KB', lambda page: page.get('images', {}).get('transferred'), size),
    ('ms', lambda page: page.get('time_ms'), lambda value: '–' if value is None else str(value)),
)


def compare(before, after):
    timed = any('time_ms' in page for page in [*before['pages'].values(), *after['pages'].values()])
    rows = [row for row in ROWS if timed or row[0] != 'ms']
    print(f"A = {before['shop']}, B = {after['shop']}; je Zelle A → B, gleiche Werte einmal, * = B höher\n")
    print('| Seite | ' + ' | '.join(row[0] for row in rows) + ' |')
    print('|---' * (len(rows) + 1) + '|')
    for name in dict.fromkeys([*before['pages'], *after['pages']]):
        one, two = (data['pages'].get(name) for data in (before, after))
        one, two = (page if page and page.get('status') == 200 else None for page in (one, two))
        if not one and not two:
            continue
        cells = []
        for _, read, show in rows:
            values = [None if page is None else read(page) for page in (one, two)]
            texts = ['–' if page is None else show(value) for page, value in zip((one, two), values)]
            higher = None not in values and values[1] > values[0]
            cells.append(texts[0] if texts[0] == texts[1] else f"{texts[0]} → {texts[1]}{'*' if higher else ''}")
        print(f"| {(two or one)['title']} | " + ' | '.join(cells) + ' |')


def show_queries(result, name, everything, callers):
    count, examined, duration, places = {}, {}, {}, {}
    for entry in result['pages'][name]['statements']:
        key = shape(entry['sql'])
        count.setdefault(key, []).append(entry['sql'])
        examined[key] = examined.get(key, 0) + entry['examined']
        duration[key] = duration.get(key, 0) + entry.get('ms', 0)
        places.setdefault(key, []).append(entry.get('caller', '?'))
    for key, texts in sorted(count.items(), key=lambda item: (-len(item[1]), -examined[item[0]])):
        if everything or len(texts) > 1:
            print(f'{len(texts):>4}x, {len(texts) - len(set(texts))} identical, {examined[key]} rows, {duration[key]:.1f} ms: {key[:400]}')
            for place in dict.fromkeys(places[key]) if callers else ():
                print(f'        {places[key].count(place)}x {place}')


def main():
    parser = argparse.ArgumentParser(description='Measures pages of a test shop')
    commands = parser.add_subparsers(dest='command', required=True)
    run = commands.add_parser('run')
    run.add_argument('shop')
    run.add_argument('--out', required=True)
    run.add_argument('--pages', default=str(HERE / 'pages.json'))
    run.add_argument('--group', action='append', help='only this group of pages, may be repeated')
    run.add_argument('--page', action='append', help='only this page, may be repeated')
    run.add_argument('--repeat', type=int, default=3)
    run.add_argument('--warm-up', type=int, default=5, help='calls of each page that do not count')
    run.add_argument('--times', action='store_true', help='record times, only on a quiet server')
    both = commands.add_parser('compare')
    both.add_argument('before')
    both.add_argument('after')
    queries = commands.add_parser('queries')
    queries.add_argument('result')
    queries.add_argument('page')
    queries.add_argument('--all', action='store_true', help='also queries that occur once')
    queries.add_argument('--callers', action='store_true', help='with the calling places (needs trace.php)')
    args = parser.parse_args()
    if args.command == 'compare':
        compare(*(json.loads(pathlib.Path(path).read_text()) for path in (args.before, args.after)))
        return
    if args.command == 'queries':
        show_queries(json.loads(pathlib.Path(args.result).read_text()), args.page, args.all, args.callers)
        return
    shop = json.loads(pathlib.Path(args.shop).read_text())
    pages = [page for page in json.loads(pathlib.Path(args.pages).read_text())
             if page['group'] in shop['groups'] and (not args.group or page['group'] in args.group)
             and (not args.page or page['id'] in args.page)]
    for page in pages:
        page['path'] = re.sub(r'\{(\w+)\}', lambda match: urllib.parse.quote(str(shop['values'][match[1]])), page['path']).replace('[', '%5B').replace(']', '%5D')
    passwords = [] if sys.stdin.isatty() else sys.stdin.read().splitlines()
    result = Measurement(shop, passwords, args.repeat, args.times, args.warm_up).run(pages)
    result['load'] = os.getloadavg()[0] if args.times else None
    pathlib.Path(args.out).write_text(json.dumps(result, ensure_ascii=False, indent=1))


if __name__ == '__main__':
    main()
