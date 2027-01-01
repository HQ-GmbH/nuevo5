#!/usr/bin/env python3
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
"""Check of a nuevo5 test shop with Varnish in front of it (see build/varnish/README.md).

Hits and misses, basket, login, customer group, currency, language, form token, clearing after saving, ESI blocks.
Only for test shops with the demo data: it logs in the demo customers, fills baskets and changes the name of a product
for a moment.

Usage: check.py <address of Varnish> <product-number> [--user <backend user>] [options]
stdin, one line each: password of the backend user, password of the demo customers (default as in the demo data).
The last line is "ERGEBNIS OK", "ERGEBNIS FEHLER" or "ERGEBNIS ÜBERSPRUNGEN" (no Varnish, exit code 0 with
--skip-without-varnish, otherwise 3). Python 3.9+, standard library only.
"""
import argparse
import gzip
import html
import http.client
import json
import re
import sys
import time
import urllib.parse

parser = argparse.ArgumentParser(description='Check of a nuevo5 test shop behind Varnish')
parser.add_argument('base_url', help='address of Varnish itself, e.g. http://127.0.0.1:6081, from a server of the acl "purgers"')
parser.add_argument('product_number', help='product with stock and one price, e.g. SW10009 of the demo data')
parser.add_argument('--host', help='host name of the shop if it differs from the address')
parser.add_argument('--user', help='backend user (password on stdin); without it nothing is saved')
parser.add_argument('--customer', default='test@example.com', help='customer with gross prices')
parser.add_argument('--merchant', default='mustermann@b2b.de', help='customer of a group with net prices, "" to skip')
parser.add_argument('--currency-id', type=int, default=2, help='second currency, 0 to skip')
parser.add_argument('--language-path', default='/en/', help='address of a language shop, "" to skip')
parser.add_argument('--skip-without-varnish', action='store_true')
args = parser.parse_args()

base = urllib.parse.urlparse(args.base_url.rstrip('/'))
HOST = args.host or base.netloc
ORIGIN = re.compile(r'^https?://' + re.escape(HOST), re.I)
stamp = str(int(time.time()))
all_ok = True


def check(name, condition, info=''):
    global all_ok
    all_ok &= bool(condition)
    print(f"  {'OK    ' if condition else 'FEHLER'} {name}{(' – ' + str(info)[:300]) if info != '' else ''}")
    return bool(condition)


def finish(result, code):
    print('ERGEBNIS', result)
    sys.exit(code)


class Answer:
    def __init__(self, response, body):
        self.status = response.status
        self.headers = response.headers
        self.compressed = response.headers.get('Content-Encoding') == 'gzip'
        self.text = (gzip.decompress(body) if self.compressed and body else body).decode('utf-8', 'replace')
        # Files, backends and interfaces carry no state, they never come from the cache
        self.cache = (response.headers.get('X-Nuevo5-Cache') or 'pass').upper()

    def cookies(self):
        return self.headers.get_all('Set-Cookie') or []

    def price(self):
        found = re.search(r'itemprop="price" content="([0-9.]+)"', self.text)
        return float(found.group(1)) if found else None

    def shown_price(self):
        block = re.search(r'class="price--content[^>]*>(.*?)</span>', self.text, re.S)
        return words(block.group(1)) if block else ''

    def basket(self):
        found = re.search(r'cart--quantity[^>]*>\s*(\d+)', self.text)
        return int(found.group(1)) if found else None


class Visitor:
    """A browser with cookies of its own. Redirects are followed by hand to see every answer."""

    def __init__(self):
        self.jar = {}

    def send(self, method, path, data=None, headers=None, follow=True):
        path = ORIGIN.sub('', path) or '/'
        send = {'Host': HOST, 'Accept-Encoding': 'gzip', 'User-Agent': 'nuevo5-varnish-check'}
        if self.jar:
            send['Cookie'] = '; '.join(f'{name}={value}' for name, value in self.jar.items())
        body = None
        if data is not None:
            body = json.dumps(data) if isinstance(data, dict) and path.startswith('/admin-api/') else urllib.parse.urlencode(data)
            send['Content-Type'] = 'application/json' if path.startswith('/admin-api/') else 'application/x-www-form-urlencoded'
        send.update(headers or {})
        kind = http.client.HTTPSConnection if base.scheme == 'https' else http.client.HTTPConnection
        connection = kind(base.hostname, base.port, timeout=120)
        connection.putrequest(method, path, skip_host=True, skip_accept_encoding=True)
        for name, value in send.items():
            for single in value if isinstance(value, list) else [value]:
                connection.putheader(name, single)
        if body is not None:
            connection.putheader('Content-Length', str(len(body.encode())))
        connection.endheaders(body.encode() if body is not None else None)
        response = connection.getresponse()
        answer = Answer(response, response.read())
        connection.close()
        for cookie in answer.cookies():
            name, _, rest = cookie.partition('=')
            value = rest.split(';')[0]
            if value in ('', 'deleted'):
                self.jar.pop(name, None)
            else:
                self.jar[name] = value
        location = answer.headers.get('Location')
        if follow and location and answer.status in (301, 302, 303):
            return self.send('GET', urllib.parse.urljoin(path, location))
        return answer

    def get(self, path, headers=None, follow=True):
        return self.send('GET', path, None, headers, follow)

    def post(self, path, data):
        return self.send('POST', path, {**data, '__csrf_token': self.token()})

    def token(self):
        """The storefront reads the token with JavaScript and sets the cookie itself."""
        name = '__csrf_token-1'
        if not self.jar.get(name):
            self.jar[name] = self.get('/csrftoken').headers.get('X-CSRF-Token', '')
        return self.jar[name]

    def login(self, email, password):
        return self.post('/account/login', {'email': email, 'password': password})


def words(markup):
    return re.sub(r'\s+', ' ', html.unescape(re.sub('<[^>]+>', ' ', markup))).strip()


def with_query(path, query):
    return path + ('&' if '?' in path else '?') + query


print(f'Varnish {args.base_url}, Shop {HOST}')
guest = Visitor()
try:
    first = guest.get('/')
except OSError as error:
    check('Adresse erreichbar', False, error)
    finish('FEHLER', 1)
trial = Visitor().send('BAN', '/', None, {'x-shopware-invalidates': 'nuevo5-check'})
if trial.status != 200 or trial.headers.get('X-Varnish') is None:
    print('  Dort läuft kein Varnish mit varnish.vcl.dist, oder dieser Rechner steht nicht in der Zugriffsliste „purgers“.')
    finish('ÜBERSPRUNGEN', 0 if args.skip_without_varnish else 3)
stdin = [] if sys.stdin.isatty() else sys.stdin.read().splitlines()
backend_password = stdin[0] if stdin else ''
customer_password = stdin[1] if len(stdin) > 1 else 'nuevo5demo'

print('Speichern und ausliefern')
search = Visitor().send('GET', '/search?sSearch=' + urllib.parse.quote(args.product_number), follow=False)
product = search.headers.get('Location', '')
if not check('Suche führt zum Artikel', ORIGIN.match(product), f'HTTP {search.status}'):
    finish('FEHLER', 1)
product = ORIGIN.sub('', product)
fresh = with_query(product, 'n5=' + stamp)
visitor = Visitor()
miss = visitor.get(fresh)
hit = Visitor().get(fresh)
check('Erster Aufruf vom Shop, zweiter aus dem Cache', (miss.cache, hit.cache) == ('MISS', 'HIT'), f'{miss.cache}, {hit.cache}')
check('Beide Seiten sind gleich', miss.text == hit.text and '</html>' in hit.text)
check('Gespeicherte Seiten setzen keine Cookies', miss.cookies() == [] and hit.cookies() == [])
check('Browser speichert die Seite nicht', hit.headers.get('Cache-Control') == 'no-cache, private', hit.headers.get('Cache-Control'))
check('Antwort ist komprimiert', hit.compressed)
plain = Visitor().get(fresh, {'Accept-Encoding': 'identity'})
check('Ohne Kompression dieselbe Seite', not plain.compressed and plain.text == hit.text)
internal = [name for name in hit.headers.keys() if re.match(r'x-shopware|x-nuevo5-(?!cache$)|surrogate|x-varnish|via$|age$', name, re.I)]
check('Keine internen Header für Besucher', internal == [], ', '.join(internal))
check('Werbeparameter erzeugen keine eigene Seite', Visitor().get(with_query(fresh, 'gclid=abc&utm_source=x')).cache == 'HIT')
check('Reihenfolge der Parameter ist egal',
      [Visitor().get(product + '?' + query + stamp).cache for query in ('a=1&n5b=', 'gclid=1&a=1&n5b=')] == ['MISS', 'HIT']
      and Visitor().get(f'{product}?n5b={stamp}&a=1').cache == 'HIT')
check('Andere Parameter sind eine eigene Seite', Visitor().get(with_query(product, 'n5=x' + stamp)).cache == 'MISS')

Visitor().send('PURGE', '/')
advertised = Visitor().get('/?utm_source=x&fbclid=' + stamp)
plain = Visitor().get('/')
Visitor().send('PURGE', '/')
own = Visitor().get('/')
check('Gespeicherte Seite hängt nicht von Werbeparametern ab', (advertised.cache, plain.cache, own.cache) == ('MISS', 'HIT', 'MISS')
      and own.text.count('hreflang=') == plain.text.count('hreflang='), f"{plain.text.count('hreflang=')} hreflang")

print('Wiederbesuch')
again = Visitor()
tag = again.get(fresh).headers.get('ETag') or ''
seen = [again.get(fresh, {'If-None-Match': value}).status for value in (tag, tag[:-1] + '-gzip"', '"x", ' + tag, 'W/"0.0-0.0"')]
check('Unveränderte Seite ohne Inhalt (304)', tag.startswith('W/"') and seen == [304, 304, 304, 200], f'{tag} {seen}')
check('Andere Seite hat ein anderes ETag', tag != Visitor().get('/').headers.get('ETag'))

print('Nie aus dem Cache')
for path in ('/account', '/checkout/cart', '/note', '/newsletter', '/backend/', '/admin/', '/admin-api/v1/me', '/api/articles',
             '/recovery/install/', '/csrftoken', '/widgets/index/refreshStatistic', '/widgets/emotion/preview/?emotionId=1&secret=x'):
    answers = [Visitor().get(path, follow=False) for _ in range(2)]
    check(path, all(answer.cache == 'PASS' for answer in answers), ', '.join(f'{answer.cache} {answer.status}' for answer in answers))
check('Suche', 'HIT' not in [Visitor().get('/search?sSearch=a').cache for _ in range(2)])
check('Basic Auth', Visitor().get(fresh, {'Authorization': 'Basic bjU6bjU='}).cache == 'PASS')
check('HEAD wie GET', Visitor().send('HEAD', '/account').status == 200)
check('POST', Visitor().send('POST', fresh, {'a': 1}).cache == 'PASS')
check('Kundenkonto auch nicht im Browser', 'no-store' in Visitor().get('/account').headers.get('Cache-Control', ''))

print('ESI-Blöcke')
check('Blöcke sind eingesetzt', '<esi:' not in hit.text and hit.basket() == 0 and hit.text.count('</html>') == 1)
block = '/?module=widgets&controller=checkout&action=info'
Visitor().get(block)
check('Block für neue Besucher aus dem Cache', Visitor().get(block).cache == 'HIT')

print('Warenkorb')
buyer = Visitor()
buyer.get(fresh)
added = buyer.post('/checkout/addArticle', {'sAdd': args.product_number, 'sQuantity': 1})
check('Formular mit Token auf gespeicherter Seite', added.status == 200 and args.product_number in added.text, f'HTTP {added.status}')
check('Cookie nennt den Warenkorb', 'checkout-1' in buyer.jar.get('nocache', ''), buyer.jar.get('nocache', ''))
seen = [(page.cache, page.basket()) for page in (buyer.get(fresh), Visitor().get(fresh), buyer.get(fresh), Visitor().get(fresh))]
check('Seite aus dem Cache, Warenkorb je Besucher', seen == [('HIT', 1), ('HIT', 0)] * 2, seen)
seen = [buyer.get(block).basket(), Visitor().get(block).basket()]
check('Block Warenkorb je Besucher', seen == [1, 0], seen)
check('Mit Warenkorb immer die ganze Seite', buyer.get(fresh, {'If-None-Match': tag}).status == 200)
unknown = Visitor()
unknown.get(fresh)
refused = unknown.send('POST', '/checkout/addArticle', {'sAdd': args.product_number, 'sQuantity': 1, '__csrf_token': 'wrong'})
check('Formular mit falschem Token wird abgelehnt', unknown.get('/checkout/cart').basket() == 0, f'HTTP {refused.status}')

print('Anmeldung und Kundengruppe')
customer = Visitor()
page = customer.login(args.customer, customer_password)
logged_in = check('Kunde angemeldet', customer.jar.get('x-cache-context-hash') and 'account/logout' in page.text, f'HTTP {page.status}')
if logged_in:
    name = re.search(r'class="[^"]*account--display-greeting[^"]*"[^>]*>(.*?)</span>', customer.get(fresh).text, re.S)
    greeting = words(name.group(1)) if name else ''
    own_texts = [text for text in (args.customer, greeting) if text]
    pages = [Visitor().get(path) for path in (fresh, '/', block, '/account')]
    check('Andere Besucher bekommen eigene Seiten', not any(text in words(page.text) for page in pages for text in own_texts), greeting)
    customer.get(fresh)
    page = customer.get(fresh)
    check('Kunde bekommt gespeicherte Seite seiner Gruppe', page.cache == 'HIT' and page.price() == hit.price(), f'{page.cache} {page.price()}')
    unknown = {'Cookie': 'x-cache-context-hash=' + '0' * 40}
    odd = [Visitor().get(fresh, unknown) for _ in range(2)]
    check('Seiten je Kundengruppe getrennt', all(page.cache == 'PASS' for page in odd), ', '.join(str(page.cache) for page in odd))
if args.merchant:
    merchant = Visitor()
    page = merchant.login(args.merchant, customer_password)
    if check('Händler angemeldet', merchant.jar.get('x-cache-context-hash'), f'HTTP {page.status}'):
        prices = [visitor.get(fresh).shown_price() for visitor in (merchant, Visitor(), merchant, Visitor(), customer)]
        check('Händler und Endkunden sehen ihre Preise', prices[0] == prices[2] != prices[1] and prices[1] == prices[3] == prices[4], prices)
        check('Auch die Seite des Händlers wird gespeichert', merchant.get(fresh).cache == 'HIT')
        merchant.get('/account/logout')
        check('Nach dem Abmelden Preis für Endkunden', merchant.get(fresh).shown_price() == prices[1], merchant.get(fresh).shown_price())

print('Währung und Sprache')
if args.currency_id:
    abroad = Visitor()
    abroad.get(fresh)
    abroad.post(fresh, {'__currency': args.currency_id})
    prices = [visitor.get(fresh).shown_price() for visitor in (abroad, Visitor(), abroad, Visitor())]
    check('Währung getrennt', prices[0] == prices[2] != prices[1] == prices[3], prices)
    split = with_query(product, 'n5c=' + stamp)
    Visitor().get(split, {'Cookie': ['a=b', f'currency={args.currency_id}']})
    check('Auch bei mehreren Cookie-Headern getrennt', Visitor().get(split).shown_price() == prices[1])
    check('Auch in der zweiten Währung aus dem Cache', abroad.get(fresh).cache == 'HIT')
if args.language_path:
    def language(answer):
        found = re.search(r'<html[^>]*\slang="([^"]*)"', answer.text)
        return found.group(1) if found else None
    seen = [language(Visitor().get(path)) for path in ('/', args.language_path, '/', args.language_path)]
    check('Sprachen getrennt', seen[0] == seen[2] != seen[1] == seen[3], seen)
    check('Sprachshop aus dem Cache', Visitor().get(args.language_path).cache == 'HIT')

print('Unzulässige Anfragen')
bad = Visitor().get(with_query(product, 'n5h=' + stamp), {'X-Forwarded-Host': 'n5fwd.example', 'Forwarded': 'host=n5fwd.example',
                                                      'X-Forwarded-Prefix': '/n5fwd', 'X-Forwarded-Port': '666'})
listing = re.findall(r'class="breadcrumb--link"[^>]* href="([^"]+)"', hit.text)[-1]
check('Weiterleitungs-Header von außen ohne Wirkung', 'n5fwd' not in bad.text and ':666' not in bad.text and bad.status == 200)
Visitor().get(fresh)
statuses = [Visitor().send('BAN', '/', None, headers).status for headers in ({'X-Forwarded-For': '203.0.113.9'}, {'X-Forwarded-Proto': 'https'},
                                                                         {'x-shopware-invalidates': 'a1; x'})]
check('Leeren über einen Proxy oder mit falscher ID abgelehnt', statuses == [405, 405, 400] and Visitor().get(fresh).cache == 'HIT', statuses)
check('Unbekannte ID entfernt nichts', Visitor().send('BAN', '/', None, {'x-shopware-invalidates': 'a'}).status == 200
      and Visitor().get(fresh).cache == 'HIT')
odd = with_query(product, 'n5b=' + stamp)
check('GET mit Inhalt wird abgelehnt und stört andere nicht', (Visitor().send('GET', odd, {'a': '1'}).status, Visitor().get(odd).status) == (400, 200))

if args.user:
    print('Leeren nach dem Speichern')
    admin = Visitor()
    result = admin.send('POST', '/admin-api/v1/auth/login', {'username': args.user, 'password': backend_password})
    if check('Anmeldung (Admin-API)', result.status == 200, f'HTTP {result.status}'):
        write = {'X-CSRF-Token': json.loads(result.text)['csrfToken']}
        found = json.loads(admin.get('/admin-api/v1/articles?' + urllib.parse.urlencode({'q': args.product_number})).text)
        article_id = next((row['articleId'] for row in found.get('data', []) if row.get('number') == args.product_number), None)
        if check('Artikel in der Admin-API', article_id is not None):
            address = f'/admin-api/v1/articles/{article_id}'
            article = json.loads(admin.get(address).text)
            old = article['name']

            def rename(name):
                changed = json.loads(admin.get(address).text)['changed']
                return admin.send('PUT', address, {'changed': changed, 'name': name}, write)

            pages = {'Artikelseite': fresh, 'Kategorie': listing}
            for path in [*pages.values(), '/']:
                Visitor().get(path)
            before = [Visitor().get(path).cache for path in [*pages.values(), '/']]
            home_tag = Visitor().get('/').headers.get('ETag') or ''
            check('Vor einer Änderung 304', Visitor().get('/', {'If-None-Match': home_tag}).status == 304)
            started = time.time()
            saved = rename(f'{old} N5{stamp}')
            check('Nach einer Änderung kein 304 mehr', Visitor().get('/', {'If-None-Match': home_tag}).status == 200)
            check('Artikel gespeichert', saved.status == 200, f'HTTP {saved.status}, {time.time() - started:.1f} s')
            # The start page does not name the product and has to stay
            check('Startseite bleibt gespeichert', Visitor().get('/').cache == before[2] == 'HIT')
            for (label, path), state in zip(pages.items(), before):
                page = Visitor().get(path)
                again = Visitor().get(path)
                check(f'{label} sofort neu', state == 'HIT' and page.cache == 'MISS' and 'N5' + stamp in page.text and again.cache == 'HIT',
                      f'{state}, {page.cache}, {again.cache}')
            check('Alter Name wiederhergestellt', rename(old).status == 200 and 'N5' + stamp not in Visitor().get(fresh).text)
        Visitor().get('/')
        before = Visitor().get('/').cache
        cleared = admin.send('POST', '/admin-api/v1/caches/clear', {'caches': ['http']}, write)
        result = json.loads(cleared.text) if cleared.status == 200 else {}
        check('Cache ganz geleert', before == 'HIT' and result.get('failed') == [] and Visitor().get('/').cache == 'MISS', cleared.text)
else:
    print('Leeren nach dem Speichern: nicht geprüft (ohne --user)')

finish('OK' if all_ok else 'FEHLER', 0 if all_ok else 1)
