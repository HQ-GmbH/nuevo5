# Benutzereinstellungen

Was sich ein Benutzer im neuen Backend einrichtet (Darstellung, Spalten, Ansichten), liegt je Konto auf dem Server und gilt in jedem Browser. Endpunkte: [`../admin-api/user-settings.md`](../admin-api/user-settings.md).

## Entscheidungen

- **Tabelle:** `s_core_auth_config` (seit Shopware 5.4, je Benutzer und Name ein Text). Keine neue Tabelle. Namen beginnen mit `nuevo5.`, damit sie sich mit denen des Ext-JS-Backends und seiner Plugins nicht überschneiden.
- **Feste Liste:** Nur angemeldete Namen, jeder mit Schema, Standard und Höchstgröße. So wird die Tabelle kein freier Speicher.
- **Prüfung auch beim Lesen:** Der klassische Controller `Backend/UserConfig` schreibt jeden Wert unter jedem Namen ungeprüft. Ein ungültiger Wert zählt als nicht gespeichert; der Standard gilt.
- **Nichts geht verloren:** Änderungen werden nacheinander gespeichert, jeweils auf den Stand des Servers angewendet. Vor dem Abmelden und beim Verlassen der Seite wird Wartendes gesendet, ohne Verbindung mit der nächsten Änderung erneut.
- **Nur das eigene Konto:** Die Endpunkte nehmen keine Benutzer-ID an.
- **Löschen:** Beide Backends entfernen die Zeilen zusammen mit dem Benutzer.
- **Zeichensatz:** Die Tabelle speichert höchstens drei Bytes je Zeichen. Der Wert wird deshalb als ASCII-JSON (`\uXXXX`) abgelegt.
- **Nicht im Protokoll:** Eine geänderte Spaltenauswahl betrifft nur den Benutzer selbst (`ChangeLog::NO_CHANGE`).

## Bisherige Werte aus dem Browser

Bis zum 22.12.2026 lagen Spalten und Anzeige im Browser (`localStorage`). Beim ersten Öffnen übernimmt das Backend sie einmal: Ist auf dem Server noch nichts gespeichert, wird der Wert geprüft, gesendet und danach im Browser gelöscht. Ist dort schon etwas gespeichert, gilt der Server (`admin-app/src/stores/userSettings.ts`).

Im Browser bleiben: hell oder dunkel als Kopie (`nuevo5.theme`), damit die Anmeldeseite und der Seitenaufbau nicht umspringen, und die offenen Vorgänge je Tab (`sessionStorage`), die beim Abmelden gelöscht werden. Dazu kommt ein Merker, dass hier zuletzt jemand angemeldet war (`nuevo5.signedIn`): Dann lädt die App die Skripte der aufgerufenen Seite schon, während der Server die Anmeldung prüft. Der Merker enthält keine Daten des Benutzers und gibt keinen Zugriff.

## Eigene Einstellung eines Moduls

Vorbild: `Nuevo5\AdminApi\Dashboard\HomeSettings` mit `admin-app/src/features/dashboard/dashboard.ts`.

1. Eine Klasse mit `UserSettingProviderInterface` gibt die Einstellung mit Schema und Standard zurück:

   ```php
   final class ExampleSettings implements UserSettingProviderInterface
   {
       public function getUserSettings(): array
       {
           return [new UserSetting('nuevo5.example', [
               'type' => 'object',
               'properties' => ['tiles' => ['type' => 'array', 'maxItems' => 20, 'items' => ['type' => 'string', 'maxLength' => 50]]],
           ], ['tiles' => ['todo']])];
       }
   }
   ```

2. Dienst mit dem Tag `nuevo5.admin_api.user_settings` in der Dienstdatei des Moduls. Registrierung, Endpunkt und Prüfung kommen von selbst.
3. In der Oberfläche:

   ```ts
   const settings = useUserSettings<{ tiles: string[] }>('nuevo5.example', { tiles: ['todo'] });
   await settings.load();
   settings.update({ tiles: ['todo', 'sales'] });
   settings.update((current) => ({ tiles: [...current.tiles, 'stock'] })); // auf dem Stand des Servers, auch bei mehreren Fenstern
   await settings.saveNow({ tiles: [] }); // für Seiten mit Knopf „Speichern“: sofort, meldet Fehler
   ```

Das Schema kennt einen kleinen Teil von JSON Schema: `type`, `enum`, `properties`, `additionalProperties` mit `keyPattern`, `maxProperties`, `required`, `items`, `maxItems`, `uniqueItems`, `maxLength` (Standard 255), `pattern` (mit Trennzeichen, für `preg_match`), `minimum`, `maximum`. Nicht beschriebene Eigenschaften sind ein Fehler. Auf der obersten Ebene ist nichts Pflicht; fehlende Eigenschaften ergänzt der Standard. So bleiben gespeicherte Werte gültig, wenn eine Eigenschaft dazukommt.
