#!/usr/bin/env python3
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
"""Storefront check of a nuevo5 test shop after an update (see build/testshop/README.md).

Home page, search, product page, cart, registration of a test customer, a real order
(prepayment) and the order in the account of the customer. Only for test shops: it creates a customer and an order.

Usage: storefront.py <base-url> <product-number> [--shop-id N] [--payment-id N]
The last line is "ERGEBNIS OK" or "ERGEBNIS FEHLER"; the order number is printed as "BESTELLNUMMER <n>".
Python 3.9+, standard library only.
"""
import argparse
import html
import http.cookiejar
import re
import secrets
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

parser = argparse.ArgumentParser(description='Storefront check of a nuevo5 test shop')
parser.add_argument('base_url')
parser.add_argument('product_number', help='orderable product with stock, e.g. from the demo data')
parser.add_argument('--shop-id', type=int, default=1)
parser.add_argument('--payment-id', type=int, default=5, help='payment method id (5 = prepayment in the demo data)')
args = parser.parse_args()

BASE = args.base_url.rstrip('/')
CSRF_COOKIE = f'__csrf_token-{args.shop_id}'
jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
opener.addheaders = [('User-Agent', 'nuevo5-testshop-check')]
all_ok = True


def request(path, data=None):
    url = path if path.startswith('http') else BASE + path
    body = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        response = opener.open(url, body, timeout=60)
        return response.status, response.geturl(), response.read().decode('utf-8', 'replace')
    except urllib.error.HTTPError as error:
        return error.code, url, error.read().decode('utf-8', 'replace')


def csrf_token():
    """The storefront sets the CSRF cookie with JavaScript; login replaces it. Do the same here."""
    current = next((c.value for c in jar if c.name == CSRF_COOKIE and c.value), None)
    if current is None:
        response = opener.open(BASE + '/csrftoken', timeout=60)
        current = response.headers.get('X-CSRF-Token', '')
        host = urllib.parse.urlparse(BASE).hostname
        jar.set_cookie(http.cookiejar.Cookie(0, CSRF_COOKIE, current, None, False, host, False, False, '/', True,
                                             True, None, False, None, None, {}))
    return current


def check(name, condition, info=''):
    global all_ok
    all_ok &= bool(condition)
    print(f"  {'OK    ' if condition else 'FEHLER'} {name}{(' – ' + info) if info else ''}")
    return condition


def page_errors(page):
    found = re.findall(r'class="alert--content"[^>]*>(.*?)</div>', page, re.S)
    text = ' | '.join(re.sub(r'\s+', ' ', html.unescape(re.sub('<[^>]+>', ' ', x))).strip() for x in found)
    return text[:300]


def short(url):
    return url.replace(BASE, '')


print(f'Storefront {BASE}')
status, url, page = request('/')
check('Startseite', status == 200 and '</html>' in page, f'HTTP {status}')

status, url, page = request('/search?sSearch=' + urllib.parse.quote(args.product_number))
check('Suche', status == 200, f'HTTP {status}')
# A search for the exact number leads directly to the product page. Links there belong to other, recommended products.
direct = '/search' not in url
link = None if direct else re.search(r'href="([^"]+)"[^>]*class="product--title"', page) \
    or re.search(r'class="product--title"[^>]*href="([^"]+)"', page)
if check('Artikel in der Suche gefunden', direct or link, 'direkt zur Artikelseite' if direct else ''):
    if link:
        status, url, page = request(html.unescape(link.group(1)))
    check('Artikelseite', status == 200 and args.product_number in page and 'product--price' in page, f'HTTP {status}')

request('/checkout/addArticle', {'sAdd': args.product_number, 'sQuantity': 1, '__csrf_token': csrf_token()})
status, url, page = request('/checkout/cart')
check('Artikel im Warenkorb', status == 200 and args.product_number in page, f'HTTP {status}')

request('/checkout/confirm')
stamp = f'{int(time.time())}-{secrets.token_hex(3)}'
registration = {
    '__csrf_token': csrf_token(),
    'register[personal][customer_type]': 'private',
    'register[personal][accountmode]': '0',
    'register[personal][password]': secrets.token_urlsafe(16),
    'register[personal][salutation]': 'mr',
    'register[personal][firstname]': 'Testlauf',
    'register[personal][lastname]': 'Automatisch',
    'register[personal][email]': f'testlauf+{stamp}@example.invalid',
    'register[billing][street]': 'Teststraße 1',
    'register[billing][zipcode]': '12345',
    'register[billing][city]': 'Teststadt',
    'register[billing][country]': '2',
    'privacy-checkbox': '1',
    'dpacheckbox': '1',
}
status, url, page = request('/register/saveRegister/sTarget/checkout/sTargetAction/confirm', registration)
check('Testkunde registriert', status == 200 and ('/checkout/confirm' in url or '/checkout/shippingPayment' in url),
      f'HTTP {status}, {short(url)} {page_errors(page)}')

request('/checkout/saveShippingPayment/sTarget/checkout/sTargetAction/confirm',
        {'payment': str(args.payment_id), '__csrf_token': csrf_token()})
status, url, page = request('/checkout/confirm')
check('Bestellbestätigungsseite', status == 200 and 'sAGB' in page, f'HTTP {status}')

form = re.search(r'<form[^>]+id="confirm--form"[^>]*action="([^"]+)"', page)
action = html.unescape(form.group(1)) if form else '/checkout/finish'
order = {'sAGB': 'on', '__csrf_token': csrf_token()}
for name in re.findall(r'<input[^>]+type="checkbox"[^>]+name="([^"]+)"[^>]+required', page):
    order[name] = 'on'
status, url, page = request(action, order)
number = re.search(r'Bestellnummer[^0-9]{0,80}(\d{4,})', re.sub('<[^>]+>', ' ', page))
check('Bestellung abgeschlossen', status == 200 and '/checkout/finish' in url and number,
      f'HTTP {status}, {short(url)} {page_errors(page)}')
if number:
    print(f'BESTELLNUMMER {number.group(1)}')
    status, url, page = request('/account')
    check('Kundenkonto', status == 200 and url.rstrip('/').endswith('/account') and registration['register[personal][email]'] in html.unescape(page),
          f'HTTP {status}, {short(url)}')
    status, url, page = request('/account/orders')
    check('Bestellung mit Artikel im Kundenkonto', status == 200 and number.group(1) in page and args.product_number in page,
          f'HTTP {status}, {short(url)}')
print('ERGEBNIS', 'OK' if all_ok else 'FEHLER')
sys.exit(0 if all_ok else 1)
