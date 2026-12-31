# Prüfung der Testshops nach einem Update

Diese Skripte prüfen die Grundabläufe eines nuevo5-Testshops, nachdem ein neuer Stand mit dem Updater eingespielt wurde. Sie laufen nach jedem Ausrollen auf allen Testshops (PHP 8.3, 8.4 und 8.5). Den Blick von Hand auf das, was sich mit dem neuen Stand geändert hat, ersetzen sie nicht.

**Nur für Testshops.** Die Skripte legen einen Testkunden, eine Bestellung mit Vorkasse und eine Rechnung an und ändern den Status dieser Bestellung. Den Testartikel löschen sie wieder; die Theme-Einstellung setzen sie auf den vorherigen Wert zurück.

Der Ordner `build/` ist nicht Teil des Release-Archivs.

## Voraussetzungen

- Python 3.9 oder neuer, nur die Standardbibliothek.
- Ein Testshop mit den nuevo5-Demodaten oder einem bestellbaren Artikel mit Bestand.
- Ein Backend-Benutzer mit Administratorrechten nur für diese Prüfung.
- Ist der Shop zusätzlich per HTTP-Anmeldung (Basic Auth) geschützt, muss die Prüfung von einer freigeschalteten Adresse aus laufen.

## Aufruf

```bash
build/testshop/check.sh https://testshop.example N5-1002 testuser < passwort-datei
```

- **Passwort:** Es wird nur über die Standardeingabe gelesen. So taucht es weder in der Prozessliste noch in der Ausgabe auf. Nicht als Argument übergeben.
- **Einzeln aufrufen:** Beide Skripte lassen sich auch einzeln starten, `--help` zeigt die Optionen:
  - `storefront.py <basis-url> <bestellnummer>`
  - `admin.py <basis-url> --user NAME [--order NR]`
- **Ergebnis:** Die letzte Zeile lautet `ERGEBNIS OK` oder `ERGEBNIS FEHLER`, der Exit-Code ist entsprechend 0 oder 1.

## Was geprüft wird

| Bereich | Schritte |
|---|---|
| Storefront | Startseite, Suche, Artikelseite mit Preis, Warenkorb, Registrierung eines Testkunden, Bestellung mit Vorkasse bis zur Abschlussseite, Bestellung im Kundenkonto |
| Anmeldung | Admin-API, neues Backend `/admin/`, Ext-JS-Backend in derselben Sitzung |
| Artikel | Anlegen, Bearbeiten und Löschen über die Aktionen des Ext-JS-Artikelmoduls |
| Theme | Farbe `brand-primary` ändern und speichern, Cache leeren, Theme kompilieren, neuen Wert im CSS der Storefront prüfen, vorherigen Wert wiederherstellen |
| Bestellung | Die eben aufgegebene Bestellung im neuen Backend öffnen. Kam keine zustande, bleibt dieser Teil aus und gilt als Fehler; andere Bestellungen fasst das Skript nicht an. Dann Status ändern (mit Entwurf der Statusmail), internen Kommentar und Sendungsnummer speichern, Rechnung erzeugen und als PDF abrufen. Dazu Mail-Vorlagen, Statusverlauf, Widerrufe und Positionen abrufen. Angezeigt wird auch, ob zur Rechnung eine E-Rechnung vorliegt. |
| Weitere Bereiche | Kundenliste und -detail, abgebrochene Bestellungen, Status der GPSR-Angaben |

## Was nicht geprüft wird

- **Oberfläche:** Darstellung, Klickwege und Barrierefreiheit im Browser.
- **Mails:** Nur der Entwurf der Statusmail wird erzeugt, nichts wird verschickt.
- **Enterprise Suche:** braucht Elasticsearch.
- **Bewertungen:** einschließlich „Verifizierter Kauf“.
- **Rechtshinweise im Shop:** Ob Hinweise wie der niedrigste Preis der letzten 30 Tage erscheinen, hängt von den Einstellungen des Shops ab.
- **Geänderte Funktionen:** Alles, was sich mit dem neuen Stand geändert hat, laut CHANGELOG zusätzlich von Hand prüfen.
