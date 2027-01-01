# Webhooks

Zwei Richtungen: Der Shop meldet Änderungen an ein anderes System (Abschnitt 1 bis 3), oder ein anderes System schickt dem Plugin Nachrichten (ab Abschnitt 4). Beide nutzen das offene Format „Standard Webhooks“.

Stand: 24.12.2026, SDK-Version 1.0. Klassen in `Nuevo5\PluginSdk\Webhook`.

Code **im** Shop braucht keine ausgehenden Webhooks, dafür gibt es [Ereignisse](ereignisse.md).

## 1. Nachricht des Shops

Der Betreiber legt den Empfänger im Backend an (Einstellungen → Alle Einstellungen → Webhooks), wählt die Ereignisse und schickt dort eine Testnachricht; das Protokoll zeigt jede Antwort. Ereignisse: `order`, `customer`, `article`, `variant`, `manufacturer` und `setting`, je mit `.created`, `.updated` und `.deleted`. `webhook.test` kommt nur beim Testen.

```
POST /hook
webhook-id: msg_3f0c9a…
webhook-timestamp: 1800000000
webhook-signature: v1,+S5oO3XC…
```

```json
{
  "id": "msg_3f0c9a…",
  "type": "order.updated",
  "time": "2027-01-14T10:12:03+01:00",
  "data": { "entity": "order", "ids": [17], "fields": ["paymentStatus"], "status": { "paymentFrom": 17, "paymentTo": 12 } },
  "origin": { "kind": "token", "tokenId": 5 }
}
```

- `ids`: 1 bis 100 Datensätze. `fields`: Namen der geänderten Felder aller Datensätze zusammen, leer heißt „nicht bekannt“. Werte stehen nie darin; hole sie über die [Admin-API](../admin-api/README.md).
- `status`: nur bei Statuswechseln einer Bestellung, dann genau eine ID.
- `origin.kind`: `user`, `token`, `plugin`, `shop` oder `console`. Welcher Benutzer es war, steht nicht darin.
- Neue Versionen können Typen und Felder ergänzen. Unbekanntes ignorieren.

## 2. Empfänger

`plugin-sdk/webhook/WebhookSignature.php` (MIT) prüft Signatur und Zeit. Beispiel, Testwerte und Hinweise für andere Sprachen: [`plugin-sdk/webhook/README.md`](../../plugin-sdk/webhook/README.md).

- **Schnell antworten:** Status 200 bis 299 innerhalb von 10 Sekunden. Erst ablegen, dann verarbeiten.
- **Mehrfach und durcheinander:** Eine Nachricht kann mehrmals ankommen, dann mit derselben `webhook-id`, auch wenn der Empfänger sie schon verarbeitet hat und nur die Antwort verloren ging. Merke dir die IDs mindestens 30 Tage; so lange lässt sich eine Nachricht im Backend erneut senden. Die Reihenfolge ist nicht zugesagt. Entscheidend ist der Stand, den die Admin-API liefert.
- **Keine Umleitungen.** Der Shop folgt ihnen nicht.
- `410` heißt: keine Nachrichten mehr. Der Shop schaltet den Webhook sofort ab.
- Wiederholt wird bis zu siebenmal in rund zwei Tagen. Gleiche zusätzlich regelmäßig ab.

## 3. Schleifen vermeiden

Schreibt der Empfänger über die Admin-API zurück, trägt der Betreiber dessen Zugangsschlüssel auf der Seite des Webhooks ein („Änderungen dieses Zugangsschlüssels nicht melden“).

## 4. Nachrichten eines anderen Dienstes annehmen

Eine öffentliche Route des Plugins mit dem Attribut `IncomingWebhook`. Größe, Signatur, Zeit und Wiederholung prüft der Shop, bevor er die Methode aufruft. Das Beispiel ersetzt eine Größentabelle gleichen Namens; so schadet es nicht, wenn eine Nachricht doppelt oder verspätet ankommt. Dauert die Verarbeitung länger, lege die Nachricht ab und arbeite sie im Hintergrund ab.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeSizeAdvisor/HooksController.php -->
```php
#[AdminRoute(path: '/plugins/acme-size-advisor/hooks/tables', methods: ['POST'], name: 'plugin.acme_size_advisor.hook_tables', acl: AdminRoute::ACL_PUBLIC)]
#[IncomingWebhook(secret: 'acme-size-advisor', maxBytes: 65536)]
public function hook(Request $request, AdminApiContext $context): Response
{
    $this->tables->saveByName(SizeTables::read(JsonBody::decode($request)));

    return new Response(null, Response::HTTP_NO_CONTENT);
}
```

| Antwort des Shops | Grund |
|---|---|
| `401` | Signatur falsch oder Zeit außerhalb von `toleranceSeconds` (Vorgabe 300); der Grund steht nicht dabei |
| `409` | dieselbe Nachricht wird gerade verarbeitet |
| `413` | größer als `maxBytes` (Vorgabe 256 kB, höchstens 10 MB) |
| `429` | über 20 falsche Signaturen in einer Minute von derselben Adresse |
| `200` mit `duplicate` | schon verarbeitet, die Methode läuft nicht noch einmal |

Bricht die Verarbeitung ohne Antwort ab, etwa durch einen Neustart, nimmt der Shop dieselbe Nachricht nach 300 Sekunden wieder an. Die Methode muss deshalb ein zweites Mal laufen können, ohne etwas doppelt anzulegen.

Antwortet die Methode mit 4xx oder 5xx oder wirft sie eine Ausnahme, darf dieselbe Nachricht wiederkommen. Eine Kopfzeile `Authorization` des Dienstes hat keine Bedeutung. Angenommene Nachrichten vermerkt der Shop mit Plugin, Route und ID im Core-Log, nie mit Inhalt. Die Stufe ist `INFO`; in der Vorgabe schreibt der Shop im Produktivbetrieb erst ab `ERROR` (`logger.level` in der `config.php`).

## 5. Geheimnis

Der Dienst `Nuevo5\PluginSdk\Webhook\IncomingSecrets` liefert mit `get()` das Geheimnis und erzeugt es beim ersten Mal, `renew()` ersetzt es; das alte gilt dann sofort nicht mehr. Zeige es auf der Seite des Plugins, nur mit Schreibrecht und bestätigtem Passwort, nie in Listen, Exporten oder Logs. Nach dem Passwort fragt das Backend von selbst.

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

<!-- plugin-sdk/examples/AcmeSizeAdvisor/HooksController.php -->
```php
public function __construct(private readonly SizeTables $tables, private readonly IncomingSecrets $secrets, private readonly PasswordConfirmation $passwordConfirmation)
{
}
```

<!-- plugin-sdk/examples/AcmeSizeAdvisor/HooksController.php -->
```php
#[AdminRoute(path: '/plugins/acme-size-advisor/secret', methods: ['POST'], name: 'plugin.acme_size_advisor.secret', acl: 'acme_size_advisor:update')]
public function secret(Request $request, AdminApiContext $context): array
{
    $this->passwordConfirmation->require($context);

    return ['secret' => $this->secrets->get('acme-size-advisor')];
}
```

<!-- plugin-sdk/examples/AcmeSizeAdvisor/Resources/services.xml -->
```xml
<service id="AcmeSizeAdvisor\HooksController" class="AcmeSizeAdvisor\HooksController">
    <argument type="service" id="AcmeSizeAdvisor\SizeTables"/>
    <argument type="service" id="Nuevo5\PluginSdk\Webhook\IncomingSecrets"/>
    <argument type="service" id="Nuevo5\AdminApi\Security\PasswordConfirmation"/>
    <tag name="nuevo5.admin_api.controller"/>
</service>
```

Nenne das Geheimnis wie das Präfix deines Plugins oder, bei mehreren, `<präfix>.<name>`. Dann löscht der Shop es beim Deinstallieren zusammen mit den Daten.

## 6. Eigenes Format eines Dienstes

Signiert der Dienst anders, nennt das Attribut einen Prüfer. Er ist ein **öffentlicher** Dienst des Plugins (`public="true"`):

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
#[IncomingWebhook(verifier: AcmeVerifier::class)]
```

```php
final class AcmeVerifier implements IncomingVerifier
{
    public function __construct(private readonly string $secret)
    {
    }

    public function verify(Request $request): ?IncomingMessage
    {
        $id = (string) $request->headers->get('x-acme-id');
        $time = (string) $request->headers->get('x-acme-time');
        $expected = hash_hmac('sha256', $id . '.' . $time . '.' . $request->getContent(), $this->secret);
        if (preg_match('/^[0-9]{1,12}$/D', $time) !== 1 || !hash_equals($expected, (string) $request->headers->get('x-acme-signature'))) {
            return null;
        }

        return new IncomingMessage($id, new DateTimeImmutable('@' . $time));
    }
}
```

Vergleiche nur mit `hash_equals()` und rechne über den unveränderten Text der Anfrage. ID und Zeit müssen Teil der signierten Daten sein, sonst lässt sich eine Nachricht mit neuer ID wieder einspielen. Zeit, Wiederholung, Größe und Bremse bleiben beim Shop.
