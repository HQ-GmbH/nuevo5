# Einkaufswelten: Vorschau

Modul `emotion-preview` des neuen Backends: eine Einkaufswelt mit ungespeicherten Änderungen im Shop ansehen. Schnittstelle: [`../admin-api/emotion-preview.md`](../admin-api/emotion-preview.md).

| Klasse oder Datei | Aufgabe |
|---|---|
| `Nuevo5\AdminApi\Emotion\EmotionPreview` | Vorschau anlegen, Adressen je Shop, entfernen, aufräumen |
| `EmotionWriter::preview()` | Entwurf in die Kopie schreiben, mit denselben Prüfungen und Wegen wie Speichern und Duplizieren |
| `EmotionRemoval::deletePreview()` | eine Kopie mit Elementen, Zuordnungen, Freitextfeldern und Übersetzungen löschen |
| `EmotionPreviewCleanupSubscriber` | nach dem Speichern und täglich über den Cronjob `Nuevo5EmotionPreviewCleanup` (Migration 3231) |
| `admin-app/src/features/emotion-preview/` | `PreviewButton.vue` mit Dialog, `previewWindow.ts` öffnet das Fenster; `usePagePreview.ts` für Seiten mit Formular |

## Wo es die Schaltfläche gibt

Gestaltung, Einstellungen und Freie Flächen haben sie im Seitenkopf. Jede Seite sendet nur ihre eigenen ungespeicherten Angaben, alles andere gilt wie gespeichert. Ist ein Gerät in den Einstellungen nicht gewählt, bleibt es im Dialog auswählbar, trägt aber den Hinweis, dass die Einkaufswelt dort im Shop nicht erscheint: Die Kopie zeigt jede Breite.

## Die Kopie

- Der Entwurf steht in einer eigenen Zeile von `s_emotion` mit `preview_id` (ID des Originals) und `preview_secret`, immer `active = 0`. Das klassische Modul benutzt dieselbe Zeile. Es gibt höchstens eine je Einkaufswelt; sie behält ihre ID.
- Erst wird der gespeicherte Stand mit allen Spalten, Werten und Übersetzungen kopiert, dann der Entwurf darübergeschrieben. IDs von Elementen und Wertzeilen im Entwurf meinen das Original und werden auf die Kopie übertragen.
- Das Original wird nur gesperrt, nie geschrieben. Das Ereignis `Nuevo5_AdminApi_Emotion_Saved` gibt es für Kopien nicht, einen Eintrag im Backend-Log auch nicht.
- Jeder Aufruf vergibt ein neues Geheimnis. Zeigen zwei Personen eine Vorschau derselben Einkaufswelt an, gilt die letzte. „Vorschau erneuern“ holt die eigene zurück.
- `autofill` gehört zum Entwurf: Die Vorschau füllt freie Flächen wie der Shop, „Weitere Artikel laden“ prüft dasselbe Geheimnis.

## Wo die Kopie nicht erscheint

Listen, Auswahlfelder, Zählungen und Verwendungen filtern `preview_id IS NULL`, auch die der klassischen Module (Landingpages, Seite für unbekannte Adressen, Suche nach Einkaufswelten). Kategorieseiten, Landingpages, Sitemap und SEO-Adressen nehmen nur aktive Einkaufswelten. Ausnahme sind Medien: Eine Verwendung in der Kopie zählt für das Original. Neue Abfragen auf `s_emotion` brauchen den Filter ebenfalls.

## Aufräumen

Die Kopie verschwindet beim Verlassen der Seite, beim Speichern und beim Löschen der Einkaufswelt. Bleibt sie liegen, etwa nach dem Schließen des Browsers, zeigt der Shop sie nach 24 Stunden nicht mehr (`EmotionAutofill::PREVIEW_LIFETIME`, geprüft gegen `modified`). Der Cronjob löscht sie später, Kopien ohne Original sofort. Der Dialog darf geschlossen werden, ohne dass offene Fenster ungültig werden.

Schreiben und Löschen der Kopie sperren zuerst das Original. So wird keine Kopie gelöscht, die gerade jemand erneuert.

## Cache

Alle Antworten mit einer Vorschau (`preview`, `index`, `autofill` in `Widgets/Emotion`) tragen `no-store`: Weder HTTP-Cache noch Browser bewahren den Entwurf auf. Eine beendete Vorschau ist damit sofort weg.

## Eigenes Fenster statt Rahmen

Die Vorschau öffnet sich in einem Fenster mit der Breite des Geräts und ohne Verbindung zum Backend (`noopener`).

- Ein Rahmen ohne `allow-same-origin` zeigt nichts: Das Theme liest beim Laden Cookies, der Browser verweigert das dort, das Skript bricht ab, und die Einkaufswelt bleibt ausgeblendet. Auch Nachladen und Formularschutz brauchen die eigene Adresse des Shops.
- Ein Rahmen mit `allow-same-origin` und Skripten wäre keiner: Code aus der Einkaufswelt liefe mit Zugriff auf das Backend.
- Das Fenster lädt die Seite des Shops wie bei Besuchern. Das gilt auch für Shops mit eigener Domain, die der Rahmen ohnehin nicht zeigen dürfte.

## Shops

Die Adresse besteht aus Host und Pfad des Shops und `__shop`. Damit wechselt der Shop auch zu Sprachshops ohne eigene Adresse und setzt dafür wie die Sprachauswahl das Cookie `shop`; der Browser bleibt danach in diesem Sprachshop, bis ein anderer gewählt wird.

`EmotionShops` bestimmt den vorgewählten Shop aus den Kategorien, für diese Vorschau und für die der freien Flächen.

## Grenzen

- Customer Streams entscheiden, wer eine Einkaufswelt sieht, nicht, wie sie aussieht. Die Vorschau zeigt sie immer, der Dialog weist darauf hin.
- Gezeigt wird nur die Einkaufswelt, nicht die Kategorieseite oder Landingpage darum herum.

## Tests

`tests/Functional/AdminApi/EmotionPreviewApiTest.php` (Kopie, Original, Übersetzungen, Shops, Aufräumen, Listen), `tests/Functional/Components/Emotion/EmotionPreviewOutputTest.php` (Ausgabe im Shop, Geheimnis, gefüllte Flächen, klassische Listen), `admin-app/tests/emotionDesignerPage.test.ts` und `emotionPreview.test.ts`.
