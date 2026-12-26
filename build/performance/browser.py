#!/usr/bin/env python3
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
"""Lab values of pages in a headless Chrome: LCP, CLS, TBT, transferred bytes, time until usable (see README.md).

Starts its own Chrome with an empty profile, throttles network and CPU the same way for all shops and
calls the shops alternating in random order. Shops with the same name are copies of each other: the difference
between them is the noise. Only for test shops: it logs in and fills a basket.

Usage: browser.py run <shop.json> <shop.json> … --out loads.jsonl [--runs 9] [--chrome /path/to/chrome]
       browser.py report <loads.jsonl> <name A> <name B>
stdin of "run", one line each: password of the customer, password of the backend user, key of the REST API.
Python 3.9+, standard library only.
"""
import argparse
import base64
import json
import os
import pathlib
import random
import re
import shutil
import socket
import statistics
import struct
import subprocess
import sys
import tempfile
import time
import urllib.parse
import urllib.request

import measure
import times

PAGES = (
    # id, title, session, path; pages of the new backend also: selector of what the user waits for, and a step of the user
    # after that (what to do, when it is done)
    ('home', 'Startseite', 'guest', '/'),
    ('category', 'Kategorie', 'guest', '/cat/index/sCategory/{category}'),
    ('product', 'Artikel', 'guest', '/detail/index/sArticle/{variant_product}'),
    ('search', 'Suche', 'guest', '/search?sSearch={search}'),
    ('basket', 'Warenkorb', 'basket', '/checkout/cart'),
    ('confirm', 'Kasse, Bestätigung', 'customer', '/checkout/confirm'),
    ('admin-login', 'Backend: Anmeldung', 'guest', '/admin/login', 'input[type=password]'),
    ('admin-home', 'Backend: Startseite', 'admin', '/admin/', '#main .tiles section'),
    ('admin-products', 'Backend: Artikel, Liste', 'admin', '/admin/articles', '#main tbody a'),
    ('admin-products-search', 'Backend: Artikel, Suche in der Liste', 'admin', '/admin/articles', '#main tbody a', (
        'type(document.querySelector("#main input[type=search]"), "{search}")',
        '[...document.querySelectorAll("#main tbody a")].some(link => link.textContent.includes("{search}"))')),
    ('admin-product', 'Backend: Artikel, Detail', 'admin', '/admin/articles/{variant_product}', '#main input'),
    ('admin-product-save', 'Backend: Artikel, Speichern', 'admin', '/admin/articles/{variant_product}', '#main input', (
        'type(labelled("Keywords"), "Messung " + Date.now()); await frame(); start = performance.now(); button(/^(Speichern|Save)$/).click()',
        '[...document.querySelectorAll("#main .v-alert")].some(message => /gespeichert|saved/i.test(message.textContent))')),
    ('admin-orders', 'Backend: Bestellungen, Liste', 'admin', '/admin/orders', '#main tbody a'),
    ('admin-order', 'Backend: Bestellung, Detail', 'admin', '/admin/orders/{order}', '#main table tbody td'),
    ('admin-customers', 'Backend: Kunden, Liste', 'admin', '/admin/customers', '#main tbody a'),
    ('admin-customer', 'Backend: Kunde, Detail', 'admin', '/admin/customers/{customer_id}', '#main input'),
    ('admin-settings', 'Backend: Einstellungen', 'admin', '/admin/settings', '#main a[href*="/settings/"]'),
)
# Round trip in ms, bits per second down and up, factor for the CPU: the values Lighthouse uses for slow 4G and desktop.
DEVICES = {
    'mobil': {'size': (412, 823, 1.75, True), 'network': (562.5, 1474560, 675000), 'cpu': 4},
    'desktop': {'size': (1350, 940, 1, False), 'network': (40, 10240000, 10240000), 'cpu': 1},
}
# Second visit, the files of the first are in the browser
CACHED = 'desktop, 2. Aufruf'
METRICS = (('usable', 'Benutzbar nach ms', 0), ('step', 'Schritt des Benutzers in ms', 0), ('lcp', 'LCP in ms', 0), ('cls', 'CLS', 3), ('tbt', 'TBT in ms', 0), ('kb', 'Übertragen in KB', 0), ('js', 'JavaScript übertragen in KB', 0), ('long', 'Lange Aufgaben', 0), ('requests', 'Anfragen', 0), ('fcp', 'FCP in ms', 0))
OBSERVER = """(() => {
  const found = window.__lab = {lcp: 0, element: '', cls: 0, shifts: [], tasks: [], fcp: 0};
  const watch = (type, use) => new PerformanceObserver(list => list.getEntries().forEach(use)).observe({type, buffered: true});
  const name = node => node && node.nodeType === 1 ? node.tagName.toLowerCase() + '.' + String(node.className).trim().split(/\\s+/).join('.') : '';
  watch('largest-contentful-paint', entry => { found.lcp = entry.startTime; found.element = name(entry.element); });
  watch('paint', entry => { if (entry.name === 'first-contentful-paint') found.fcp = entry.startTime; });
  // Usable: what the user waits for is there and nothing in the page is loading any more; the last such moment counts
  let usable = false;
  const check = () => {
    const now = !!window.__labReady && !!document.querySelector(window.__labReady) && ![...document.querySelectorAll('#main [role=progressbar]:not([aria-hidden=true], [aria-valuenow])')].some(bar => bar.checkVisibility());
    if (now && !usable) found.usable = performance.now();
    usable = now;
  };
  new MutationObserver(check).observe(document, {childList: true, subtree: true, attributes: true, attributeFilter: ['aria-hidden', 'aria-valuenow']});
  watch('longtask', entry => found.tasks.push([entry.startTime, entry.duration]));
  let first = 0, last = 0, sum = 0;
  watch('layout-shift', entry => {
    if (entry.hadRecentInput) return;
    if (entry.startTime - last > 1000 || entry.startTime - first > 5000) { first = entry.startTime; sum = 0; }
    last = entry.startTime; sum += entry.value; found.cls = Math.max(found.cls, sum);
    found.shifts.push([entry.startTime, entry.value, entry.sources.map(source => name(source.node))]);
  });
})()"""


class DevTools:
    """WebSocket to one page of Chrome."""

    def __init__(self, address):
        target = urllib.parse.urlsplit(address)
        self.socket, self.number, self.events = socket.create_connection((target.hostname, target.port), 60), 0, []
        self.socket.sendall((f'GET {target.path} HTTP/1.1\r\nHost: {target.netloc}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n'
                             f'Sec-WebSocket-Key: {base64.b64encode(os.urandom(16)).decode()}\r\nSec-WebSocket-Version: 13\r\n\r\n').encode())
        self.file = self.socket.makefile('rb')
        while self.file.readline() not in (b'\r\n', b''):
            pass

    def receive(self):
        data = b''
        while True:
            first, second = self.file.read(2)
            size = second & 127
            if size == 126:
                size = struct.unpack('!H', self.file.read(2))[0]
            elif size == 127:
                size = struct.unpack('!Q', self.file.read(8))[0]
            part = self.file.read(size)
            if first & 15 in (0, 1):
                data += part
                if first & 128:
                    return json.loads(data)

    def __call__(self, method, **parameters):
        self.number += 1
        number, text = self.number, json.dumps({'id': self.number, 'method': method, 'params': parameters}).encode()
        mask, size = os.urandom(4), len(text)
        head = struct.pack('!BB', 129, 128 | size) if size < 126 else struct.pack('!BBH', 129, 254, size)
        self.socket.sendall(head + mask + bytes(byte ^ mask[i % 4] for i, byte in enumerate(text)))
        while True:
            answer = self.receive()
            if answer.get('id') == number:
                if 'error' in answer:
                    raise RuntimeError(f"{method}: {answer['error']['message']}")
                return answer['result']
            self.events.append(answer)

    def value(self, expression):
        return self('Runtime.evaluate', expression=expression, returnByValue=True)['result'].get('value')


class Chrome:
    def __init__(self, program):
        self.profile = tempfile.mkdtemp(prefix='n5-lab-')
        self.process = subprocess.Popen([program, '--headless=new', '--remote-debugging-port=0', f'--user-data-dir={self.profile}', '--no-first-run',
                                         '--disable-extensions', '--disable-sync', '--disable-background-networking', '--disable-component-update',
                                         '--password-store=basic', '--use-mock-keychain', '--lang=de', 'about:blank'],
                                        stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        port = pathlib.Path(self.profile, 'DevToolsActivePort')
        for _ in range(200):
            if port.exists() and port.read_text().strip():
                break
            time.sleep(0.1)
        self.base = 'http://127.0.0.1:' + port.read_text().split()[0]
        page = next(page for page in json.load(urllib.request.urlopen(self.base + '/json')) if page['type'] == 'page')
        self.page = DevTools(page['webSocketDebuggerUrl'])
        for domain in ('Page', 'Runtime', 'Network'):
            self.page(domain + '.enable')
        self.page('Page.addScriptToEvaluateOnNewDocument', source=OBSERVER)
        self.version = self.page('Browser.getVersion')['product']

    def close(self):
        self.process.terminate()
        try:
            self.process.wait(10)
        except subprocess.TimeoutExpired:
            self.process.kill()
        shutil.rmtree(self.profile, ignore_errors=True)

    def load(self, address, cookies, device, ready=None, step=None, cached=False, quiet=2.0, limit=90):
        """One visit until the network and the main thread are quiet; $cached keeps the files of the visit before."""
        page, setting = self.page, DEVICES[device]
        width, height, scale, mobile = setting['size']
        page('Page.navigate', url='about:blank')
        if not cached:
            page('Network.clearBrowserCache')
        page('Network.clearBrowserCookies')
        page('Storage.clearDataForOrigin', origin=address.split('/', 3)[0] + '//' + urllib.parse.urlsplit(address).netloc, storageTypes='all')
        for name, value in cookies.items():
            page('Network.setCookie', name=name, value=value, url=address, path='/')
        script = page('Page.addScriptToEvaluateOnNewDocument', source=f'''
            window.__labReady = {json.dumps(ready)};
            // as in the browser of somebody who works with the backend (admin-app/src/router.ts)
            if ({json.dumps(any(name == 'SHOPWAREBACKEND' for name in cookies))}) localStorage.setItem('nuevo5.signedIn', '1');
        ''')['identifier']
        page('Emulation.setDeviceMetricsOverride', width=width, height=height, deviceScaleFactor=scale, mobile=mobile)
        page('Emulation.setTouchEmulationEnabled', enabled=mobile)
        page('Emulation.setCPUThrottlingRate', rate=setting['cpu'])
        latency, down, up = setting['network']
        page('Network.emulateNetworkConditions', offline=False, latency=latency, downloadThroughput=down / 8, uploadThroughput=up / 8)
        page.events.clear()
        page('Page.navigate', url=address)
        started = last = time.monotonic()
        open_requests, loaded, size, count, failed, status, scripts, script_size, calls, began = set(), False, 0, 0, [], None, set(), 0, [], 0
        while time.monotonic() - started < limit:
            state = page.value('[document.readyState, performance.now(), window.__lab ? window.__lab.tasks.reduce((end, task) => Math.max(end, task[0] + task[1]), 0) : 0]')
            events, page.events = page.events, []
            for event in events:
                method, data = event.get('method'), event.get('params', {})
                if method == 'Network.requestWillBeSent':
                    began = began or data['timestamp']
                if method == 'Network.requestWillBeSent' and not data['request']['url'].startswith('data:'):
                    open_requests.add(data['requestId'])
                    count += 'redirectResponse' not in data
                    if data.get('type') in ('Fetch', 'XHR'):
                        calls.append([data['request']['method'], data['request']['url'].split('/', 3)[3], round(data['timestamp'] - began, 3)] if began else [])
                    last = time.monotonic()
                elif method == 'Network.responseReceived':
                    if data['type'] == 'Script':
                        scripts.add(data['requestId'])
                    if status is None and data['type'] == 'Document':
                        status = data['response']['status']
                    if data['response']['status'] >= 400:
                        failed.append(f"{data['response']['status']} {urllib.parse.urlsplit(data['response']['url']).path}")
                elif method in ('Network.loadingFinished', 'Network.loadingFailed'):
                    open_requests.discard(data['requestId'])
                    size += data.get('encodedDataLength', 0)
                    script_size += data.get('encodedDataLength', 0) if data['requestId'] in scripts else 0
                    last = time.monotonic()
                elif method == 'Page.loadEventFired':
                    loaded, last = True, time.monotonic()
                elif method == 'Runtime.exceptionThrown':
                    failed.append(data['exceptionDetails'].get('text', '') + ' ' + str(data['exceptionDetails'].get('exception', {}).get('description', ''))[:200])
            if loaded and not open_requests and time.monotonic() - last > quiet and state and state[1] - state[2] > quiet * 1000:
                break
            time.sleep(0.1)
        found = page.value('window.__lab')
        page('Page.removeScriptToEvaluateOnNewDocument', identifier=script)
        duration = None
        if step:
            answer = page('Runtime.evaluate', expression=STEP % step, awaitPromise=True, returnByValue=True)
            if 'exceptionDetails' in answer:
                raise SystemExit('Step of the user failed: ' + answer['result'].get('description', ''))
            duration = answer['result'].get('value')
        return {'status': status, 'lcp': found['lcp'], 'element': found['element'], 'cls': found['cls'], 'fcp': found['fcp'],
                'tbt': sum(max(0, duration - 50) for start, duration in found['tasks'] if start + duration > found['fcp']),
                'ttfb': page.value("performance.getEntriesByType('navigation')[0].responseStart"),
                'load': page.value("performance.getEntriesByType('navigation')[0].loadEventEnd"),
                'usable': found.get('usable'), 'step': duration, 'js': script_size / 1024, 'long': len(found['tasks']), 'calls': calls,
                'kb': size / 1024, 'requests': count, 'complete': loaded and not open_requests, 'shifts': found['shifts'][:5], 'failed': failed[:5]}

    def screenshot(self, path):
        pathlib.Path(path).write_bytes(base64.b64decode(self.page('Page.captureScreenshot', format='jpeg', quality=70)['data']))


# Time from an input of the user until the page shows the result, in the page
STEP = '''(async () => {
  const frame = () => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  const type = (input, value) => {
    Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(input, value);
    input.dispatchEvent(new Event('input', {bubbles: true}));
  };
  const labelled = label => [...document.querySelectorAll('#main input')].find(input => [...input.labels ?? []].some(one => one.textContent.trim() === label));
  const button = text => [...document.querySelectorAll('#main button')].find(one => text.test(one.textContent.trim()));
  let start = performance.now();
  const end = start + 20000;
  %s;
  await frame();
  while (!(%s) || [...document.querySelectorAll('#main [role=progressbar]:not([aria-hidden=true], [aria-valuenow])')].some(bar => bar.checkVisibility())) {
    if (performance.now() > end) return null;
    await new Promise(resolve => setTimeout(resolve, 5));
  }
  return performance.now() - start;
})()'''


class Shop(measure.Measurement):
    def __init__(self, path, passwords, cookies):
        self.shop, self.sessions, self.extra = json.loads(pathlib.Path(path).read_text()), {}, cookies
        self.customer_password, self.backend_password, self.api_key = (passwords + ['', '', ''])[:3]

    def expectation(self, ready=None, step=None):
        """What the user waits for on the page, and the step with the values of the shop."""
        fill = lambda text: re.sub(r'\{(\w+)\}', lambda match: str(self.shop['values'][match[1]]), text)
        return ready, tuple(fill(part) for part in step) if step else None

    def visit(self, kind, path):
        """Address and cookies; a guest comes for the first time, basket and customer are prepared without the browser."""
        path = re.sub(r'\{(\w+)\}', lambda match: urllib.parse.quote(str(self.shop['values'][match[1]])), path)
        return self.shop['url'].rstrip('/') + path, {**self.extra, **({} if kind == 'guest' else self.session(kind).cookies)}


def run(args, passwords):
    shops = {pathlib.Path(path).stem: Shop(path, passwords, dict(cookie.split('=', 1) for cookie in args.cookie)) for path in args.shops}
    chrome = Chrome(args.chrome)
    try:
        print(chrome.version)
        # The backend is work at a desk, not with a phone network
        tasks = [(page, device) for page in PAGES for device in DEVICES
                 if (page[0] in args.page if args.page else page[0].startswith('admin-') == (args.group == 'backend'))
                 and (not args.device or device in args.device) and (device == 'desktop' or not page[0].startswith('admin-'))]
        for page in {task[0] for task in tasks}:
            for shop in shops.values():
                chrome.load(*shop.visit(*page[2:4]), 'desktop')
        file = pathlib.Path(args.out)
        first = max((json.loads(line)['run'] + 1 for line in file.read_text().splitlines()), default=0) if file.exists() else 0
        with open(args.out, 'a') as out:
            for number in range(first, first + args.runs):
                random.shuffle(tasks)
                for (page, _, kind, path, *ready), device in tasks:
                    order = list(shops)
                    random.shuffle(order)
                    for name in order:
                        found = chrome.load(*shops[name].visit(kind, path), device, *shops[name].expectation(*ready))
                        for _ in range(3):
                            if found['fcp']:
                                break
                            # Chrome stops painting for good when the screen of the machine is switched on or off
                            chrome.close()
                            chrome = Chrome(args.chrome)
                            chrome.load(*shops[name].visit(kind, path), device)
                            found = chrome.load(*shops[name].visit(kind, path), device, *shops[name].expectation(*ready))
                        if args.screenshots and number == first:
                            pathlib.Path(args.screenshots).mkdir(parents=True, exist_ok=True)
                            chrome.screenshot(f'{args.screenshots}/{page}-{device}-{name}.jpg')
                        visits = [(device, found)]
                        if args.cached and device == 'desktop':
                            visits.append((CACHED, chrome.load(*shops[name].visit(kind, path), device, *shops[name].expectation(*ready), True)))
                        for label, values in visits:
                            out.write(json.dumps({'shop': name, 'name': shops[name].shop['name'], 'page': page, 'device': label, 'run': number, 'chrome': chrome.version, **values}) + '\n')
                        out.flush()
                print(f'Run {number - first + 1} of {args.runs}', flush=True)
    finally:
        chrome.close()


def report(args):
    loads = [json.loads(line) for path in args.results for line in pathlib.Path(path).read_text().splitlines()]
    loads = [load for load in loads if load['status'] == 200 and load['complete'] and load['fcp']]
    values = {}
    for load in loads:
        for metric, _, _ in METRICS:
            if load.get(metric) is None:
                continue
            shops = values.setdefault((metric, load['device'], load['page']), {}).setdefault(load['name'], {})
            shops.setdefault(load['shop'], {})[load['run']] = load[metric]
    for metric, title, digits in METRICS:
        if not any(key[0] == metric for key in values):
            continue
        show = lambda value: f'{value:.{digits}f}'.replace('.', ',')
        print(f'\n**{title}: A = {args.a}, B = {args.b}**\n\n| Seite | Gerät | A | B | Rauschen | Ergebnis B | Läufe |\n|---|---|---|---|---|---|---|')
        for device in (*DEVICES, CACHED):
            distance = {}
            for page, *_ in PAGES:
                medians = [[statistics.median(runs.values()) for runs in shops.values()] for shops in values.get((metric, device, page), {}).values() if len(shops) > 1]
                if medians:
                    distance[page] = max(max(copies) - min(copies) for copies in medians)
            # The control of one page may be small by chance: half of the largest one of the device is the least noise.
            least = max(distance.values(), default=0) / 2
            for page, label, *_ in PAGES:
                sides = [values.get((metric, device, page), {}).get(name) for name in (args.a, args.b)]
                if None in sides:
                    continue
                runs = sorted(set.intersection(*(set(found) for side in sides for found in side.values())))
                one, two = ([[found[run] for found in side.values()] for run in runs] for side in sides)
                middle = [statistics.median(value for run in side for value in run) for side in (one, two)]
                noise = max(distance[page], least) if page in distance else None
                change, (low, high) = middle[1] - middle[0], times.interval(one, two)
                verdict = 'unbekannt' if noise is None else 'gleich' if abs(change) <= noise or low <= 0 <= high or show(middle[0]) == show(middle[1]) else 'besser' if change < 0 else 'schlechter'
                print(f"| {label} | {device} | {show(middle[0])} | {show(middle[1])} | {'–' if noise is None else '± ' + show(noise)} | {verdict} | {len(runs)} |")


def main():
    parser = argparse.ArgumentParser(description='Lab values of test shops in Chrome')
    commands = parser.add_subparsers(dest='command', required=True)
    runs = commands.add_parser('run')
    runs.add_argument('shops', nargs='+')
    runs.add_argument('--out', required=True)
    runs.add_argument('--runs', type=int, default=9)
    runs.add_argument('--page', action='append')
    runs.add_argument('--group', choices=('storefront', 'backend'), default='storefront')
    runs.add_argument('--cached', action='store_true', help='also a second visit each, with the files of the first in the browser (desktop)')
    runs.add_argument('--device', action='append', choices=DEVICES)
    runs.add_argument('--cookie', action='append', default=[], help='name=value for every visit, e.g. cookieDeclined=1: without the cookie bar')
    runs.add_argument('--screenshots', help='folder for pictures of the first run')
    runs.add_argument('--chrome', default='/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' if sys.platform == 'darwin' else 'google-chrome')
    reports = commands.add_parser('report')
    reports.add_argument('results', nargs='+', help='one or more files, then the two names')
    reports.add_argument('a')
    reports.add_argument('b')
    args = parser.parse_args()
    if args.command == 'report':
        report(args)
    else:
        run(args, [] if sys.stdin.isatty() else sys.stdin.read().splitlines())


if __name__ == '__main__':
    main()
