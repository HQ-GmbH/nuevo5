# Formulare

## CHANGELOG: Hinzugefügt
- **Formulare im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/ShopForm/`, `engine/Nuevo5/AdminApi/Controller/ShopFormController.php`, `engine/Nuevo5/AdminApi/Usage/LinkSearch.php`, `engine/Nuevo5/AdminApi/Shop/PageAddresses.php`, `admin-app/src/features/forms/`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/forms.xml`, `engine/Nuevo5/AdminApi/ShopPage/PageLinkUsages.php`, `PageReader.php`, `engine/Nuevo5/AdminApi/Translation/CoreTranslationTypes.php`): Kontaktformular und andere Formulare mit Feldern, die sich per Schaltfläche sortieren lassen, Vorschau je Shop und Sprache, E-Mail mit Platzhaltern per Klick, Startvorlage, Kopieren samt Übersetzungen und Export. Löschen und Deaktivieren nennen Seiten, Texte und Einstellungen, die zum Formular führen.
  *New backend: forms with sortable fields, preview per shop and language, mail placeholders by click, starter template, copies with translations and export; deleting and deactivating name the pages, texts and settings that lead to the form.*

## CHANGELOG: Behoben
- **Datumsfelder in Formularen** (2026-12-22; `engine/Shopware/Controllers/Frontend/Forms.php`): Der Shop zeigte für Felder vom Typ `date` nur die Bezeichnung und las die Eingabe unter dem falschen Namen. Jetzt erscheint das Datumsfeld des Browsers, und die Eingabe wird geprüft; ein unmögliches Datum wie der 30. Februar ist ein Fehler und wird nicht mehr in ein anderes umgerechnet.
  *Date fields in forms: the shop showed only the label and read the input under the wrong name; it now shows the date input of the browser and checks the value; an impossible date is an error and no longer becomes another one.*
- **SEO-URLs inaktiver Formulare** (2026-12-22; `engine/Shopware/Core/sRewriteTable.php`, `engine/Nuevo5/AdminApi/Cache/SeoUrls.php`): Ein inaktives Formular nimmt einem aktiven mit gleichem Namen nicht mehr die Adresse weg.
  *SEO URLs of inactive forms: an inactive form no longer takes the address of an active one with the same name.*
- **Vorgabe bei „Text ohne Webadressen“** (2026-12-22; `engine/Shopware/Controllers/Frontend/Forms.php`): Felder vom Typ `nourl` zeigen die gepflegte Vorgabe und behandeln Eingaben wie normale Textfelder.
  *Preset of “text without web addresses”: fields of the type `nourl` show their preset and treat input like normal text fields.*

## FEATURELISTE: Backend
| Formulare im neuen Backend: Felder sortieren, Vorschau von Formular und E-Mail je Shop, Platzhalter per Klick, Startvorlage, Kopieren mit Übersetzungen, Hinweis auf Links vor dem Löschen, Export | in Arbeit | Betreiber | 2026-12-22 | [Formulare](docs/handbuch/STICHPUNKTE.md#backend-formulare) |

## HANDBUCH: Betreiberinnen und Betreiber
### Formulare im neuen Backend
<a id="backend-formulare"></a>
- Was: Formulare wie Kontakt, Rückgabe oder Partneranfrage. Der Shop sendet die Eingaben als E-Mail; gespeichert werden sie nicht.
- Wo: Menüeintrag „Formulare“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Neues Formular: mit der Startvorlage „Kontaktformular“ oder leer. Es ist zuerst inaktiv, damit du es in Ruhe einrichten kannst.
- Felder: Bezeichnung und Art der Eingabe wählen, mit den Pfeilen sortieren. Den technischen Namen vergibt das Backend.
- E-Mail: Platzhalter wie `{sVars.email}` per Klick einfügen; beim Senden steht dort die Eingabe. Andere Smarty-Befehle und HTML funktionieren in dieser E-Mail nicht, das Backend weist auf solche Stellen hin.
- Antwortadresse: Damit du direkt antworten kannst, braucht das Formular ein Feld der Art „E-Mail-Adresse“.
- Anfrage zum Artikel: Das Formular für „Fragen zum Artikel?“ steht in den Grundeinstellungen („Anfrageformular“). Die Felder `sordernumber` und `inquiry` füllt der Shop dort von selbst.
- In den Shop bringen: Die Adresse steht auf der Seite des Formulars. Für das Menü eine Shopseite mit diesem Linkziel anlegen.
- Vorschau: zeigt Formular, Bestätigung und E-Mail je Shop mit seinen Übersetzungen, auch vor dem Speichern. Captcha und Datenschutzhinweis fehlen dort. Es wird keine E-Mail gesendet.
- Rechte: Ressource `form` mit `read`, `createupdate` und `delete`.
