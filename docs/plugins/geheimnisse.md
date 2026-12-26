# Geheimnisse in eigenen Tabellen

Dein Plugin speichert Zugangsdaten, Token oder andere Geheimnisse in eigenen Tabellen? Dann kannst Du sie mit dem Schlüssel des Shops verschlüsseln. Wechselt der Betreiber den Schlüssel oder schaltet er die Verschlüsselung aus, wandelt der Shop auch Deine Werte um. Dafür braucht er einen Dienst Deines Plugins.

Für Einstellungen aus der `config.xml` brauchst Du das nicht: Dort genügt [`encryptSettings`](sicherheit.md#verschlüsselt-speichern).

Stand: 26.12.2026, SDK-Version 1.0. Klassen in `Nuevo5\PluginSdk\Secret`.

## 1. Verschlüsseln und lesen

Der Dienst `Nuevo5\PluginSdk\Secret\SecretCipher`:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
$stored = $cipher->seal('acme.token', $token);   // in die Tabelle schreiben
$token = $cipher->open('acme.token', $stored);   // null: nicht entschlüsselbar
```

- Der **Kontext** (`acme.token`) nennt die Art des Werts: Buchstaben, Ziffern, `.`, `_` und `-`, höchstens 100 Zeichen, mit Deinem Firmenkürzel am Anfang. Ein Wert lässt sich nur mit dem Kontext lesen, mit dem er verschlüsselt wurde. Ändere ihn nie.
- Hat der Shop keinen Schlüssel oder ist die Verschlüsselung aus, gibt `seal()` den Klartext zurück. `open()` lässt Klartext unverändert. Dein Code braucht dafür keine Fallunterscheidung.
- `null` von `open()`: Behandle den Wert wie einen fehlenden und **überschreibe ihn nicht**. Der Schlüssel kann wiederkommen.
- **Spalte:** Der verschlüsselte Text ist länger, rund 4/3 der Bytes plus 80 Zeichen und die Länge des Kontexts. Nimm `TEXT`.
- Steht der Wert in einem Feld mit serialisierten Daten oder JSON, verschlüssele das ganze Feld. Einen Wert mitten darin kann der Shop nicht umwandeln; er findet ihn zwar und behält alte Schlüssel, aber der Betreiber wird sie dann nicht los.

## 2. Werte anmelden

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
<?php
// SPDX-License-Identifier: MIT-0

namespace AcmePayment\Service;

use Doctrine\DBAL\Connection;
use Nuevo5\PluginSdk\Secret\PluginSecret;
use Nuevo5\PluginSdk\Secret\SecretStore;

final class Secrets implements SecretStore
{
    public const TOKEN = 'acme.token';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function plugin(): string
    {
        return 'AcmePayment';
    }

    public function secrets(): iterable
    {
        $last = 0;
        do {
            $rows = $this->connection->fetchAllKeyValue(
                "SELECT id, token FROM acme_payment_account WHERE id > ? AND token <> '' ORDER BY id LIMIT 500",
                [$last]
            );
            foreach ($rows as $id => $token) {
                $last = (int) $id;
                yield new PluginSecret('acme_payment_account.token:' . $id, self::TOKEN, (string) $token);
            }
        } while ($rows !== []);
    }

    public function read(PluginSecret $secret): ?string
    {
        $token = $this->connection->fetchOne('SELECT token FROM acme_payment_account WHERE id = ? FOR UPDATE', [self::id($secret)]);

        return \is_string($token) ? $token : null;
    }

    public function write(PluginSecret $secret, string $content): void
    {
        $this->connection->update('acme_payment_account', ['token' => $content], ['id' => self::id($secret)]);
    }

    public function discard(PluginSecret $secret): bool
    {
        $this->write($secret, '');

        return true;
    }

    private static function id(PluginSecret $secret): int
    {
        return (int) substr((string) strrchr($secret->place, ':'), 1);
    }
}
```

In der `services.xml`:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```xml
<service id="AcmePayment\Service\Secrets">
    <argument type="service" id="dbal_connection"/>
    <tag name="nuevo5.plugin_sdk.secret_store"/>
</service>
```

In der [`extension.json`](../admin-api/plugins.md#6-manifest-resourcesadminextensionjson): `"storesSecrets": true`. Daran erkennt der Shop auch bei ausgeschaltetem Plugin, dass es verschlüsselte Werte hat. `nuevo5:extension:check` warnt, wenn Angabe und Dienst nicht zusammenpassen.

- Dein Dienst liest und schreibt nur den **Inhalt der Spalten**. Entschlüsseln, verschlüsseln und prüfen macht der Shop.
- `secrets()` liefert alle nicht leeren Werte, auch die im Klartext. Der Shop schreibt, während er weiterliest: große Tabellen in Teilen nach dem Primärschlüssel lesen, wie im Beispiel.
- `place` erscheint in Meldungen: Tabelle, Spalte und Nummer, keine Namen oder E-Mail-Adressen.
- Nutze die Verbindung des Shops. Der Shop ändert je 200 Werte in einer Transaktion, liest jeden zurück und nimmt bei einem Fehler alles aus diesem Teil zurück.
- Wirf bei einem Fehler eine Ausnahme. Der Shop zeigt nur Klasse, Datei und Zeile, nie den Text.

## 3. Plugins mit `Bootstrap.php`

Sie haben keine Dienste mit Tag. Sie beantworten stattdessen das Ereignis `Nuevo5_Secrets_Collect_Stores` und legen die `extension.json` in `<Ordner des Plugins>/Resources/admin/`:

*MIT-0: frei kopierbarer eigener Beispielcode (`LICENSES/MIT-0.txt`).*

```php
$this->subscribeEvent('Nuevo5_Secrets_Collect_Stores', 'onCollectSecretStores');

public function onCollectSecretStores(): ArrayCollection
{
    return new ArrayCollection([new AcmeSecrets($this->get('dbal_connection'))]);
}
```

Soll das Plugin auch mit einem Shop ohne diese Klassen laufen, lade die Klasse mit `implements SecretStore` erst in dieser Methode. Der Shop ruft sie nur auf, wenn es die Schnittstelle gibt.

## 4. Was die Befehle damit tun

| Befehl | Reihenfolge |
|---|---|
| `nuevo5:secrets:status` | zählt die Werte je Plugin und nennt ausgeschaltete Plugins |
| `nuevo5:secrets:encrypt` | Schlüssel, Werte des Shops, Werte der Plugins. Mit `--discard-lost` danach `discard()` für alles, was sich nicht entschlüsseln lässt |
| `nuevo5:secrets:change-key` | neuer Schlüssel, Werte des Shops, Werte der Plugins. Der alte Schlüssel bleibt |
| `nuevo5:secrets:change-key --forget-old` | entfernt alte Schlüssel erst, wenn nichts in der Datenbank sie noch braucht. Fehlt ein Plugin mit `storesSecrets` oder scheitert es, bleiben sie |
| `nuevo5:secrets:decrypt` | hört vorher auf, wenn ein solches Plugin fehlt oder scheitert; sonst Werte des Shops, dann der Plugins |

Meldet ein Plugin nichts an, geht trotzdem nichts verloren: Vor dem Entfernen alter Schlüssel sucht der Shop in allen Tabellen nach Werten, die noch einen brauchen, und nennt die Spalten.

Installer und Updater wandeln Werte von Plugins nicht um. Fehlt die Schlüsseldatei und braucht ein eingeschaltetes Plugin sie noch, legt der Updater keinen neuen Schlüssel an. Verschlüssele vorhandene Klartexte in `update()` Deines Plugins selbst oder weise auf `nuevo5:secrets:encrypt` hin. Beim Deinstallieren mit Löschen der Daten entfernst Du die Werte wie bisher; bleiben sie stehen, behält der Shop alte Schlüssel.

Für Betreiber: [Gespeicherte Kennwörter](../handbuch/gespeicherte-kennwoerter.md).
