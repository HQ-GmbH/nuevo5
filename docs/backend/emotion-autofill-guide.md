# Anleitung: freie Flächen einer Einkaufswelt automatisch füllen

Für Betreiberinnen und Betreiber. Technische Beschreibung: [`emotion-autofill.md`](./emotion-autofill.md).

Du setzt nur die Elemente, die dir wichtig sind, zum Beispiel ein Banner und zwei Artikel. Die freien Felder dazwischen füllt der Shop selbst mit Artikeln aus einem Product Stream oder einer Kategorie. Kommen neue Artikel dazu, erscheinen sie von allein.

Die Seite ist eine Vorschau des neuen Backends. Der Menüeintrag „Einkaufswelten“ öffnet weiterhin das klassische Modul; die neue Liste erreichst du über die Adresse `/admin/emotions`.

## Das brauchst du

- eine Einkaufswelt mit dem Aufbau „Fließend“, „Skalierend“ oder „Zeilen“
- einen Product Stream oder eine Kategorie mit Artikeln
- das Recht, Einkaufswelten zu bearbeiten; für Product Streams auch das Recht, diese zu sehen

## Schritt für Schritt

1. **Einkaufswelt öffnen.** Klicke in der Liste auf die Einkaufswelt und dann oben auf „Freie Flächen“.
2. **Einschalten.** Schalte „Freie Flächen automatisch mit Artikeln füllen“ ein. Im Shop ändert sich erst nach dem Speichern etwas.
3. **Quelle hinzufügen.** Klicke auf „Quelle hinzufügen“ und wähle einen Product Stream, eine Kategorie oder „Kategorien dieser Einkaufswelt“.
4. **Weitere Quellen ordnen.** Zuerst kommen Artikel der ersten Quelle. Reichen sie nicht, folgt die nächste. Die Reihenfolge änderst du mit den Pfeilen.
5. **Ende festlegen.** Gib bei „Füllen bis Zeile“ an, wie weit gefüllt wird.
6. **Größe wählen.** Bestimme für jedes Gerät, wie breit und hoch eine Artikelfläche ist.
7. **Vorschau ansehen.** Rechts, auf schmalen Bildschirmen unter dem Formular, siehst du das Raster. Automatisch gefüllte Flächen haben einen gestrichelten Rahmen. Wechsle zwischen Desktop und Smartphone. Mit „Vorschau“ oben rechts siehst du die Einkaufswelt im Shop, auch vor dem Speichern.
8. **Speichern.** Danach füllt der Shop die Flächen.
9. **Aktiv schalten.** Steht oben „Inaktiv“, sieht noch niemand die Einkaufswelt. Schalte sie unter „Einstellungen“ oder in der Liste auf „Aktiv“.

Unter „Gestaltung“ siehst du dieselben Artikel zwischen deinen Elementen. Legst du dort ein Element auf eine gestrichelte Fläche, rücken die Artikel weiter.

## Einstellungen

| Einstellung | Bedeutung |
|---|---|
| Quellen | woher die Artikel kommen; bis zu fünf, der Reihe nach |
| Sortierung | nur bei Kategorien: in welcher Reihenfolge die Artikel erscheinen |
| Füllen bis Zeile | letzte Zeile, die auf dem größten aktiven Gerät gefüllt wird |
| Größe einer Artikelfläche | Breite und Höhe je Gerät; beim Aufbau „Zeilen“ nur die Breite |
| Nur lieferbare Artikel | ausverkaufte Abverkaufsartikel bleiben weg |
| Nur Produktbild zeigen | ohne Name und Preis |
| Ohne Rahmen | die Artikel stehen ohne Rahmen |
| Schaltfläche „Weitere Artikel laden“ | Kundinnen und Kunden holen unter der Einkaufswelt weitere Artikel |

## Grenzen

- Beim Aufbau „Mosaik (veraltet)“, auch „Masonry“ genannt, ist das Füllen nicht möglich.
- Höchstens fünf Quellen.
- Höchstens 100 Artikel auf einmal, auch je Klick auf „Weitere Artikel laden“. Insgesamt höchstens 500.
- Gefüllt wird höchstens bis Zeile 50.
- „Weitere Artikel laden“ geht nicht zusammen mit einer zufälligen Sortierung, weil sich Artikel wiederholen würden.

## Gut zu wissen

- **Kein Artikel doppelt.** Artikel, die du als Artikel oder im Artikel-Slider selbst gesetzt hast, kommen nicht noch einmal vor. Steht darunter das Listing der Kategorie, können sie dort wieder erscheinen.
- **Neue Artikel** erscheinen spätestens nach einer Stunde, nach dem Leeren des Shop-Caches sofort.
- **Alle Geräte zeigen dieselben Artikel.** Sind die Flächen auf dem Smartphone breiter, wird die Einkaufswelt dort länger.
- **Die Vorschau kann abweichen**, zum Beispiel bei Elementen mit Topsellern oder zufälligen Artikeln.
- **Ausschalten** behält Quellen und Größen. Du kannst später dort weitermachen.

## Wenn etwas nicht passt

| Du siehst | Das hilft |
|---|---|
| „Keine Artikelfläche ist frei.“ | „Füllen bis Zeile“ erhöhen oder die Artikelflächen verkleinern |
| Für einige Flächen fehlen Artikel | eine weitere Quelle hinzufügen oder die Bedingungen des Product Streams lockern |
| „Die Quelle … gibt es nicht mehr.“ | die Quelle entfernen und eine andere wählen |
| „… liefert in diesem Shop keine Artikel.“ | prüfen, ob die Artikel aktiv sind und zur Kategorie des Shops gehören |
| Einzelne Felder bleiben frei | die Artikelfläche passt dort nicht hinein; eine kleinere Größe wählen oder ein eigenes Element setzen |
| Im Shop erscheint nichts | prüfen, ob die Einkaufswelt aktiv ist |
| Der Schalter ist gesperrt | unter „Gestaltung“ einen anderen Aufbau als „Mosaik“ wählen |

## Vorlage für ein Video

Dauer etwa zwei Minuten. Vorbereitung: eine Einkaufswelt mit einem Banner oben und einem Artikel, dazu ein Product Stream „Neuheiten“ mit mindestens 20 Artikeln.

| Bild | Gesprochener Text |
|---|---|
| Einkaufswelt im Shop mit leeren Flächen | „Diese Einkaufswelt hat ein Banner und einen Artikel. Den Rest füllt jetzt der Shop.“ |
| Liste, Einkaufswelt öffnen, „Freie Flächen“ | „Öffne die Einkaufswelt und klicke auf Freie Flächen.“ |
| Schalter einschalten | „Schalte das automatische Füllen ein. Gespeichert ist noch nichts.“ |
| Quelle „Neuheiten“ hinzufügen, Vorschau füllt sich | „Wähle, woher die Artikel kommen. Rechts siehst du sofort das Ergebnis.“ |
| Zweite Quelle hinzufügen und nach oben schieben | „Mit einer zweiten Quelle gehen die Artikel nicht aus. Die oberste kommt zuerst.“ |
| Breite für Desktop und Smartphone ändern, Ansicht wechseln | „Lege die Größe für jedes Gerät fest und sieh dir beide Ansichten an.“ |
| „Füllen bis Zeile“ ändern | „Hier bestimmst du, wo das Füllen endet.“ |
| Speichern, dann Einkaufswelt im Shop neu laden | „Speichern, fertig. Neue Artikel erscheinen ab jetzt von allein, spätestens nach einer Stunde.“ |
| „Gestaltung“, Element auf eine gestrichelte Fläche legen | „Willst du einen Platz selbst belegen, leg einfach ein Element darauf. Die Artikel rücken weiter.“ |
