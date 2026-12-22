# Produktexporte

## CHANGELOG: Hinzugefügt
- **Produktexporte im neuen Backend (Vorschau)** (2026-12-22; neu `engine/Nuevo5/AdminApi/Controller/ProductExportController.php`, `engine/Nuevo5/AdminApi/ProductExport/`, `engine/Nuevo5/AdminApi/Sql/SqlTrial.php`, `_sql/migrations/3222-product-export-runs.php`, `admin-app/src/features/product-exports/`; geändert `engine/Shopware/Core/sExport.php`, `engine/Nuevo5/AdminApi/Shipping/SqlProbe.php`, `admin-app/src/navigation.ts`): Liste, Einstellungen, Filter und Sperrlisten, Vorlagen mit Variablen und Beispiel, Vorschau vor dem Speichern mit verständlichen Vorlagenfehlern, eigener Filter mit Probelauf, Erzeugen im Hintergrund, Kopieren, neue Adresse nach Warnung. Hinterlegte Adressen und die Zeichen der Vorlagen bleiben beim Speichern gleich.
  In allen Auswahlfeldern mit sehr vielen Einträgen lädt die Seite nur die ersten 100 und zeigt weitere auf Wunsch (`admin-app/src/components/EntityField.vue`).
  *New backend: product exports with preview, trial of the own filter and generating in the background (preview).*

## FEATURELISTE: Backend
| Produktexporte im neuen Backend (Vorschau): Liste, Einstellungen, Filter, Vorlagen mit Vorschau, eigener Filter mit Probelauf, Erzeugen im Hintergrund, neue Adresse | in Arbeit | Betreiber | 2026-12-22 | [Produktexporte im neuen Backend](docs/handbuch/STICHPUNKTE.md#produktexporte-im-neuen-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Produktexporte im neuen Backend
- Was: Artikellisten für Preisvergleiche, Suchmaschinen und Marktplätze anlegen, prüfen und erzeugen.
- Wo: neues Backend, Marketing > Produktexporte. Das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.
- Adresse: Die Adresse für das Portal steht oben zum Kopieren. Sie bleibt beim Speichern gleich, auch mit einem neuen Dateinamen. Wer sie kennt, kann die Datei abrufen. „Neue Adresse vergeben“ (Menü „Mehr“) macht die alte sofort ungültig; die neue muss dann bei allen Portalen eingetragen werden.
- Vorlagen: Kopf (einmal), Artikel (für jeden Artikel) und Fuß (einmal). „Variable einfügen“ setzt Artikeldaten ein, „Beispiel einsetzen“ hilft beim Start. Leerzeichen, Tabulatoren und Zeilenumbrüche bleiben genau erhalten.
- Vorschau: zeigt bis zu zehn Artikel als Tabelle oder Text, auch ohne zu speichern. Bei einem Fehler nennt sie Abschnitt und Zeile. Sie warnt, wenn Zeilen unterschiedlich viele Spalten haben.
- Fehler in Vorlagen: Ein aktiver Export lässt sich damit nicht speichern, ein inaktiver nach Rückfrage als Entwurf.
- Datei erzeugen: läuft im Hintergrund (Cronjob „Hintergrundverarbeitung“). Bis die neue Datei fertig ist, bekommen die Portale die bisherige.
- Eigener Filter (SQL): nur mit dem Sonderrecht `sqli` der Produktexporte. „Ausprobieren“ prüft ihn, ohne zu speichern. Alle anderen sehen nur, dass es einen gibt.
- Kopieren: Die Kopie ist inaktiv und hat eine eigene Adresse.
- Noch im klassischen Backend: einen Schlüssel für die Adresse selbst festlegen.
