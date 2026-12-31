#!/usr/bin/env python3
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
"""Backend check of a nuevo5 test shop after an update (see build/testshop/README.md).

Login (admin API and Ext JS backend share the session), create/edit/delete a product, change and
save a theme setting, clear the cache and compile the theme (the previous value is restored
afterwards), edit an order in the new backend (status, comment, tracking code, invoice), customers.
Only for test shops: it changes the given order and creates an invoice for it.

Usage: admin.py <base-url> --user NAME [--order NUMBER] [--shop-id N] [--supplier-id N] [--tax-id N]
The password is read from the first line of stdin, so it never appears in the process list or output.
The last line is "ERGEBNIS OK" or "ERGEBNIS FEHLER". Python 3.9+, standard library only.
"""
import argparse
import http.cookiejar
import json
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

parser = argparse.ArgumentParser(description='Backend check of a nuevo5 test shop')
parser.add_argument('base_url')
parser.add_argument('--user', required=True, help='backend user of the test shop (password on stdin)')
parser.add_argument('--order', help='number of the own test order to edit; without it no order is touched')
parser.add_argument('--shop-id', type=int, default=1)
parser.add_argument('--supplier-id', type=int, default=1)
parser.add_argument('--tax-id', type=int, default=1)
args = parser.parse_args()

BASE = args.base_url.rstrip('/')
API = '/admin-api/v1'
PASSWORD = sys.stdin.readline().rstrip('\n')
THEME_FIELD = 'brand-primary'
jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
opener.addheaders = [('User-Agent', 'nuevo5-testshop-check')]
csrf = ''
all_ok = True


def call(method, path, payload=None, form=False):
    headers = {'Accept': 'application/json'}
    if csrf:
        headers['X-CSRF-Token'] = csrf
    data = None
    if payload is not None:
        if form:
            data = urllib.parse.urlencode(payload).encode()
            headers['Content-Type'] = 'application/x-www-form-urlencoded'
        else:
            data = json.dumps(payload).encode()
            headers['Content-Type'] = 'application/json'
    req = urllib.request.Request(BASE + path, data=data, method=method, headers=headers)
    try:
        response = opener.open(req, timeout=120)
        status, body = response.status, response.read()
    except urllib.error.HTTPError as error:
        status, body = error.code, error.read()
    # The Ext JS backend writes dates as "new Date(<ms>)" into its JSON.
    text = re.sub(r'new Date\((-?\d+)\)', r'\1', body.decode('utf-8', 'replace'))
    try:
        return status, json.loads(text)
    except ValueError:
        return status, text


def check(name, condition, info=''):
    global all_ok
    all_ok &= bool(condition)
    print(f"  {'OK    ' if condition else 'FEHLER'} {name}{(' – ' + str(info)[:300]) if info else ''}")
    return condition


def rows(result):
    if isinstance(result, dict):
        for key in ('data', 'items', 'results'):
            if isinstance(result.get(key), list):
                return result[key]
    return result if isinstance(result, list) else []


def success(result):
    return isinstance(result, dict) and result.get('success') is True


def ext_date(value):
    # call() turns "new Date(<ms>)" into the number; the Ext JS backend sends dates back in ISO 8601.
    # PHP would read some of these numbers as a date in the year 1798.
    if isinstance(value, (int, float)):
        return time.strftime('%Y-%m-%dT%H:%M:%S+00:00', time.gmtime(value / 1000))
    return value


def find_field(node, name):
    if isinstance(node, dict):
        if node.get('name') == name and 'defaultValue' in node:
            return node
        node = list(node.values())
    if isinstance(node, list):
        for child in node:
            found = find_field(child, name)
            if found:
                return found
    return None


print(f'Backend {BASE}')
status, result = call('POST', f'{API}/auth/login', {'username': args.user, 'password': PASSWORD})
if not check('Anmeldung (Admin-API)', status == 200 and isinstance(result, dict) and result.get('csrfToken'), f'HTTP {status}'):
    print('ERGEBNIS FEHLER')
    sys.exit(1)
csrf = result['csrfToken']
status, _ = call('GET', '/admin/')
check('Neues Backend /admin/ lädt', status == 200, f'HTTP {status}')
status, result = call('GET', '/backend/Login/getLoginStatus')
check('Ext-JS-Backend in derselben Sitzung angemeldet', success(result))

print('Artikel')
stamp = int(time.time())
name = f'Testlauf-Artikel {stamp}'
status, result = call('POST', '/backend/Article/save', {
    'supplierId': args.supplier_id, 'name': name, 'active': True, 'taxId': args.tax_id,
    'mainPrices': [{'id': 0, 'from': 1, 'to': 'Beliebig', 'price': 19.99, 'pseudoPrice': 0, 'percent': 0,
                    'customerGroupKey': 'EK'}],
})
product = rows(result)[-1] if success(result) and rows(result) else None
if check('Artikel anlegen', product and product.get('id'), result if not product else f"id {product['id']}"):
    product_id = product['id']
    status, result = call('POST', '/backend/Article/save', {
        'id': product_id, 'changed': ext_date(product.get('changed')), 'name': name + ' (bearbeitet)',
        'description': 'Beim Testlauf geändert'})
    saved = rows(result)[-1] if success(result) and rows(result) else {}
    check('Artikel bearbeiten', saved.get('name', '').endswith('(bearbeitet)'), result if not saved else '')
    status, result = call('POST', '/backend/Article/delete', {'id': product_id})
    check('Artikel löschen', success(result), result)
    status, result = call('POST', '/backend/Article/save', {'id': product_id, 'name': 'x'})
    check('Gelöschter Artikel ist weg', not success(result))

print('Theme')
status, result = call('GET', f'/backend/Theme/list?shopId={args.shop_id}')
theme = next((t for t in rows(result) if t.get('enabled')), None)
if check('Aktives Theme', theme, theme.get('name') if theme else result):
    status, detail = call('GET', f"/backend/Theme/detail?shopId={args.shop_id}&id={theme['id']}")
    field = find_field(detail.get('data') if isinstance(detail, dict) else None, THEME_FIELD)
    if check(f'Einstellung {THEME_FIELD} gefunden', field):
        stored = next((v.get('value') for v in field.get('values') or [] if v.get('shopId') == args.shop_id), None)
        previous = stored or field['defaultValue']
        test_value = '#0B6E6A' if previous.lower() != '#0b6e6a' else '#0B6E6B'

        def save_and_compile(value):
            status, saved = call('POST', '/backend/Theme/update', {'id': theme['id'], 'values': [
                {'shopId': args.shop_id, 'elementName': THEME_FIELD, 'value': value}]})
            status, cleared = call('POST', '/backend/Cache/clearCache', {
                'cache[config]': 'on', 'cache[template]': 'on', 'cache[theme]': 'on', 'cache[http]': 'on',
                'cache[proxy]': 'on', 'cache[search]': 'on', 'cache[router]': 'on'}, form=True)
            status, compiled = call('POST', '/backend/Cache/themeCacheWarmUp', {'shopId': args.shop_id}, form=True)
            move_status, _ = call('POST', '/backend/Cache/moveThemeFiles', {'shopId': args.shop_id}, form=True)
            return success(saved), success(cleared), success(compiled) and move_status == 200

        saved, cleared, compiled = save_and_compile(test_value)
        check('Theme-Einstellung ändern und speichern', saved)
        check('Cache leeren', cleared)
        check('Theme kompilieren', compiled)
        status, page = call('GET', '/')
        css = re.search(r'href="([^"]*/web/cache/[^"]+\.css)"', page if isinstance(page, str) else '')
        content = call('GET', urllib.parse.urlparse(css.group(1)).path)[1] if css else ''
        check('Neuer Wert in der Storefront angekommen', isinstance(content, str) and test_value.lower() in content.lower())
        restored = save_and_compile(previous)
        check(f'Vorheriger Wert {previous} wiederhergestellt', all(restored))

print('Bestellung im neuen Backend')
order = None
if args.order:
    status, result = call('GET', f'{API}/orders?' + urllib.parse.urlencode({'q': args.order}))
    order = next((o for o in rows(result) if str(o.get('number')) == args.order), None)
else:
    # Never fall back to another order, it belongs to somebody else
    status = 'ohne eigene Testbestellung, keine Bestellung geändert'
if check('Bestellung in der Liste', order, f"Nr. {order['number']}" if order else f'HTTP {status}' if args.order else status):
    order_id = order['id']
    status, detail = call('GET', f'{API}/orders/{order_id}')
    check('Bestelldetail', status == 200, f'HTTP {status}')
    status, result = call('PUT', f'{API}/orders/{order_id}/status', {'orderStatusId': 1, 'changed': detail.get('changed')})
    check('Bestellstatus ändern', status == 200,
          f"{result.get('orderStatus', {}).get('name')}, Mail-Entwurf: {'ja' if result.get('mail') else 'nein'}"
          if status == 200 else (status, result))
    status, detail = call('GET', f'{API}/orders/{order_id}')
    status, result = call('PUT', f'{API}/orders/{order_id}', {
        'internalComment': f'Testlauf {stamp}', 'trackingCode': f'TL{stamp}', 'changed': detail.get('changed')})
    check('Kommentar und Sendungsnummer speichern', status == 200, '' if status == 200 else (status, result))
    status, result = call('GET', f'{API}/orders/mail-templates')
    check('Mail-Vorlagen', status == 200, f'HTTP {status}')
    status, options = call('GET', f'{API}/orders/document-options')
    invoice_type = next((t['id'] for t in options.get('types', []) if t.get('key') == 'invoice'), None) \
        if isinstance(options, dict) else None
    status, result = call('POST', f'{API}/orders/{order_id}/documents', {'typeId': invoice_type})
    check('Rechnung erzeugen', status in (200, 201) or (status == 409 and 'accounting_document_exists' in json.dumps(result)),
          'schon vorhanden' if status == 409 else ('' if status in (200, 201) else (status, result)))
    status, result = call('GET', f'{API}/orders/{order_id}/documents')
    documents = rows(result)
    if check('Dokumentliste', status == 200 and documents, f'{len(documents)} Dokument(e)'):
        document_id = documents[0]['id']
        status, _ = call('GET', f'{API}/orders/{order_id}/documents/{document_id}/file')
        check('PDF abrufen', status == 200, f'HTTP {status}')
        status, _ = call('GET', f'{API}/orders/{order_id}/documents/{document_id}/e-invoice')
        print(f"  Info   E-Rechnung zum Beleg: {'vorhanden' if status == 200 else f'keine (HTTP {status})'}")
    for path, label in (('history', 'Statusverlauf'), ('withdrawals', 'Widerrufe'), ('positions', 'Positionen')):
        status, result = call('GET', f'{API}/orders/{order_id}/{path}')
        check(label, status == 200, f'{len(rows(result))} Einträge')

print('Weitere Bereiche')
status, result = call('GET', f'{API}/customers?' + urllib.parse.urlencode({'q': 'Testlauf'}))
check('Kundenliste', status == 200, f'{len(rows(result))} Testkunden')
if rows(result):
    status, _ = call('GET', f"{API}/customers/{rows(result)[0]['id']}")
    check('Kundendetail', status == 200, f'HTTP {status}')
for path in ('/orders/cancelled', '/legal/gpsr/status'):
    status, _ = call('GET', API + path)
    check(path, status == 200, f'HTTP {status}')

call('POST', f'{API}/auth/logout', {})
print('ERGEBNIS', 'OK' if all_ok else 'FEHLER')
sys.exit(0 if all_ok else 1)
