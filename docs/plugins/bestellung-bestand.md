# Status und Bestand ändern

Zwei Dienste für Plugins, die Zahlungen, Versand oder ein Warenwirtschaftssystem anbinden. Sie funktionieren in Plugins im neuen und im klassischen Aufbau. Stand: 24.12.2026, SDK-Version 1.0.

| Dienst | Aufgabe |
|---|---|
| `Nuevo5\PluginSdk\Order\OrderStatusWriter` | Bestell- und Zahlungsstatus einer Bestellung ändern |
| `Nuevo5\PluginSdk\Stock\StockWriter` | Bestand einer Variante um eine Menge ändern |

Trage den Dienst in Deiner `services.xml` als Argument ein:

```xml
<service id="AcmeShipping\Parcels" class="AcmeShipping\Parcels">
    <argument type="service" id="Nuevo5\PluginSdk\Order\OrderStatusWriter"/>
    <argument type="service" id="Nuevo5\PluginSdk\Stock\StockWriter"/>
</service>
```

Ohne eigenen Container, etwa in einem Plugin im klassischen Aufbau, holst Du ihn mit `Shopware()->Container()->get(OrderStatusWriter::class)`.

Der erste Parameter ist immer der technische Name Deines Plugins. Er steht als Herkunft (`plugin`) in [Ereignissen](ereignisse.md) und [Webhooks](webhooks.md); Deine eigenen Zuhörer hören nichts von Deinen eigenen Änderungen.

## 1. Status

```php
use Nuevo5\PluginSdk\Order\OrderStatusUpdate;

$result = $this->orders->change('AcmeShipping', $orderId, new OrderStatusUpdate(
    orderStatusId: 7,                  // komplett ausgeliefert
    comment: 'Paket übergeben',        // steht im Statusverlauf
    trackingCode: 'JD000123',
    sendMail: true,
));
if ($result->changed()) {
    // $result->status: alte und neue IDs, $result->mail: was aus der Mail wurde
}
```

- Alles, was Du weglässt, bleibt. `paymentStatusId` ändert den Zahlungsstatus, beides geht zusammen und ergibt einen Eintrag im Verlauf. Die IDs stehen in `s_core_states`.
- **Derselbe Status noch einmal** bewirkt nichts: kein Eintrag, keine Meldung, keine Mail. Meldet ein Zahlungsdienst dieselbe Zahlung zweimal gleichzeitig, zählt nur die erste Meldung. Eine neue Sendungsnummer wird auch bei gleichem Status gespeichert.
- **Mail:** nur mit `sendMail: true`, nur wenn sich ein Status geändert hat und nur, wenn der Shop eine Vorlage für ihn hat. Ändern sich beide, kommt die Mail zum Bestellstatus. `$result->mail` ist `None`, `Sent`, `NoTemplate`, `Failed` (Grund im Core-Log, der Status ist trotzdem gespeichert) oder `AfterCommit`: Hast Du selbst eine Transaktion offen, geht die Mail erst nach ihrem Abschluss hinaus.
- **Bestand:** Ein Status ändert ihn nicht, auch nicht „Storniert“. So hält es der Shop überall; buche ihn bei Bedarf mit dem zweiten Dienst zurück.
- `UnknownOrderException`: Die Bestellung gibt es nicht, oder sie wurde an der Kasse abgebrochen. `UnknownOrderStatusException`: Den Status gibt es nicht, oder er gehört zur anderen Art. Der Status -1 („Abgebrochen“) lässt sich nicht setzen.
- Gespeichert wird über die Models. Wie bei jedem `flush()` werden dabei auch Deine übrigen offenen Änderungen gespeichert. Ungespeicherte Änderungen an **derselben** Bestellung gehen verloren: Speichere sie vorher.

## 2. Bestand

```php
use Nuevo5\PluginSdk\Stock\StockChange;
use Nuevo5\PluginSdk\Stock\StockLimitException;

try {
    $result = $this->stock->changeByNumber('AcmeStock', 'SW10001', new StockChange(-3, minimum: 0));
    // $result->before und $result->after: Bestand direkt vor und nach dieser Buchung
} catch (StockLimitException $exception) {
    // Nichts gebucht. $exception->stock ist der aktuelle Bestand
}
```

- `changeById()` nimmt die ID der Variante (`s_articles_details.id`), `changeByNumber()` die Artikelnummer. Gibt es sie nicht, kommt eine `UnknownVariantException`.
- Der Shop rechnet in einer einzigen Anweisung mit dem aktuellen Bestand. Gleichzeitige Bestellungen und Buchungen gehen nicht verloren. Lies den Bestand deshalb nicht selbst, um ihn dann neu zu setzen: Wer einen festen Wert speichert, etwa mit den Models, überschreibt, was in der Zwischenzeit gebucht wurde.
- Ohne `minimum` kann der Bestand negativ werden, wie bei Bestellungen. Bei einer Erhöhung zählt `minimum` nicht.
- Seiten-Cache, Suchindex, Ereignisse und Webhooks (`variant`, Feld `inStock`) folgen von selbst. Wer sich für einen Artikel vormerken ließ, wird beim nächsten Lauf des Cronjobs benachrichtigt.
- Ein vorher geladenes Model der Variante behält den alten Bestand. Der Zeitpunkt der letzten Änderung am Artikel bleibt gleich, wie bei einer Bestellung.

### Dieselbe Buchung nicht zweimal zählen

Der Dienst merkt sich keine Buchungen: Jeder Aufruf zählt. Kann eine Nachricht mehrfach kommen, speichere ihre Kennung in einer eigenen Tabelle mit eindeutigem Schlüssel, in **derselben Transaktion**. Entweder steht danach beides in der Datenbank oder nichts:

```php
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

try {
    $connection->transactional(function () use ($connection, $bookingId, $number, $quantity): void {
        $connection->insert('acme_stock_bookings', ['id' => $bookingId]);
        $this->stock->changeByNumber('AcmeStock', $number, new StockChange($quantity));
    });
} catch (UniqueConstraintViolationException) {
    // schon gebucht
}
```

## 3. Von außen

Andere Systeme ändern den Status mit `PUT /v1/orders/{id}/status` ([Bestellungen](../admin-api/orders.md)) und den Bestand mit `POST /v1/articles/stock` ([Varianten](../admin-api/article-variants.md)).
