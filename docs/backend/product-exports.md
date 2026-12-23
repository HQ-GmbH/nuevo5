# Produktexporte

Modul `product-exports` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/product-exports.md`](../admin-api/product-exports.md).

Seiten: `/product-exports` (Liste), `/product-exports/new`, `/product-exports/{id}`. Der Menüeintrag „Produktexporte“ öffnet die neuen Seiten, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Vergleich mit dem Ext-JS-Modul

- Alle Einstellungen, Filter, Sperrlisten, Vorlagen und Freitextfelder sind vorhanden, dazu Kopieren und Löschen.
- Neu: Erklärung an jedem Feld, Adresse zum Kopieren, Beispielvorlage, Variablen zum Einfügen, Vorschau auch vor dem Speichern (Tabelle oder Text, auf Wunsch mit sichtbaren Leerzeichen und Tabulatoren), Vorlagenfehler mit Abschnitt und Zeile, Probelauf des eigenen Filters, Erzeugen im Hintergrund, Schutz gegen gleichzeitiges Bearbeiten, Export der Liste.
- Den Schlüssel der Adresse vergibt immer der Server. „Neue Adresse vergeben“ ersetzt ihn nach einer Warnung; ein selbst gewählter Schlüssel ist nur noch im klassischen Modul möglich.
- Ein aktiver Export wird nur mit Vorlagen gespeichert, die sich verarbeiten lassen. Ein inaktiver lässt sich nach Rückfrage als Entwurf speichern.
- Die Vorlagen stehen im vorhandenen Eingabefeld für Code (`CodeField`) mit Zeilennummern und Einrückung, ohne farbige Hervorhebung.

## Was gleich bleiben muss

- **Shop:** Ohne Angabe entsteht die Datei für den Standardshop, nicht für alle Shops; so steht es auch in Liste und Formular.
- **Adresse:** Der Shop findet einen Export über Nummer und Schlüssel (`feedID`, `hash`). Speichern ändert beides nie, auch ein neuer Dateiname lässt hinterlegte Adressen weiter funktionieren.
- **Vorlagen:** Der Server speichert Kopf, Artikel und Fuß unverändert, ohne Kürzen am Anfang oder Ende. Ein Eingabefeld im Browser macht aus jedem Zeilenumbruch `\n`. Deshalb sendet die Seite nur geänderte Vorlagen und setzt vorher die gespeicherten Zeilenumbrüche wieder ein (`restoreLineBreaks` in `productExports.ts`).
- **Filter:** Eine Änderung enthält nur die geänderten Felder. Was fehlt, bleibt; nur eine ausdrücklich leere Liste leert eine Sperrliste.

## Erzeugen und Vorschau

`Nuevo5\AdminApi\ProductExport\ExportEngine` nutzt den Export des Shops (`sExport`), damit Vorschau und Datei gleich entstehen und Ereignisse von Plugins weiter wirken.

- **Hintergrundlauf** (`ExportRuns`, Art `product_export`, Tabelle `s_nuevo5_product_export_runs`, Migration 3222): schreibt eine Zwischendatei und ersetzt die bisherige erst, wenn die neue vollständig ist. Bei einem Fehler oder Abbruch bleiben Datei, Datum und Artikelzahl unverändert. Eine Sperre je Export verhindert zwei Läufe zugleich. Endet der Dienst dreimal mitten im Erzeugen (zum Beispiel wegen zu wenig Arbeitsspeicher), gilt der Lauf als gescheitert (`crashed`) und hält andere Läufe nicht mehr auf. Exporte mit „bei jedem Abruf“ haben keine Datei.
- **Vorschau:** höchstens zehn Artikel, 30 Sekunden und 200.000 Byte, in einer Transaktion, die immer zurückgenommen wird. Sie läuft mit strengeren Regeln für Vorlagen; geschützte Einstellungen erscheinen nur mit ihrem Namen.
- Nach dem Speichern wird die Datei wie im klassischen Modul verworfen und beim nächsten Abruf oder durch den Cronjob neu erzeugt.

## Eigener Filter (SQL)

Sichtbar und änderbar nur mit dem Recht `productfeed` / `sqli`. Wer es nicht hat, sieht den Hinweis, dass es einen eigenen Filter gibt; er bleibt beim Speichern und Kopieren erhalten. Vor dem Speichern und beim Einschalten läuft ein Probelauf mit den übrigen Einstellungen des Exports. Er liest nur und ist auf fünf Sekunden begrenzt. Verbindung, Zeitgrenze und Fehlercodes teilt er sich mit den Versandarten (`Nuevo5\AdminApi\Sql\SqlTrial`, `Nuevo5\AdminApi\Shipping\SqlGuard`).

## Hinweise

- Zahlungsarten, Versandarten, Länder und Freitextfelder, die in Vorlagen stehen, kennt der Export nur als Text. Beim Umbenennen warnen die dortigen Seiten.
- `sExport` hat dafür drei kleine Ergänzungen: `initSettingsOf()` nimmt die Einstellungen eines noch nicht gespeicherten Exports, `queryError` nennt den Datenbankfehler, den der Export bisher still überging, und mit `throwErrors` beendet ein Fehler bei den Versandkosten nicht mehr den ganzen Prozess (nur Vorschau und Hintergrundlauf). Der Abruf durch die Portale verhält sich wie vorher.
- Prüfen von Hand: einen bestehenden Export öffnen, Namen ändern, speichern; Adresse und Inhalt der Datei müssen gleich bleiben. Danach eine Vorlage mit Tabulatoren ändern und die Datei vergleichen.
