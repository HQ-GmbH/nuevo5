# Admin-API: Formulare

Modul `forms` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/forms.yaml`](./openapi/forms.yaml). Entscheidungen und Vergleich mit dem Ext-JS-Modul: [`../backend/forms.md`](../backend/forms.md).

Rechte wie im Ext-JS-Backend, Ressource `form`: `read`, `createupdate` (auch für Felder), `delete`. Übersetzungen laufen über [`/v1/translations/form/…` und `/v1/translations/form-field/…`](./shared-records.md), die Verwendungen vor dem Löschen über `/v1/usages/form`.

## `GET /v1/forms` – Formulare

Angemeldet, Recht `form` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Name und Empfänger, Standard-Sortierung `name`. Je Formular `id`, `name`, `email`, `active`, `fieldCount`, `shopIds` mit `shops` (Namen; leer: alle Shops). Filter: `active`, `shopId` (auch Formulare ohne Shopauswahl, weil es sie in jedem Shop gibt). Exportierbar als CSV und XLSX.

## `GET /v1/forms/schema` – Spalten der Formularliste

Angemeldet, Recht `form` / `read`.

## `GET /v1/forms/{id}` – Formular

Angemeldet, Recht `form` / `read`. `name`, `active`, `email`, `emailSubject`, `emailTemplate`, `text` (über dem Formular), `text2` (nach dem Absenden), `metaTitle`, `metaKeywords`, `metaDescription`, `shopIds`, `attributes` (Freitextfelder), dazu:

- `fields`: Felder in der Reihenfolge des Shops, jedes mit eigenem `changed`.
- `mailProblems`: Stellen in Betreff und Text der E-Mail, die der Shop nicht ersetzt (`code` `unknown`, `smarty`, `html`), mit Zeile und Vorschlag. Sie verhindern das Speichern nicht.
- `addresses`: Adresse je aktivem Shop, der das Formular zeigt; leer bei inaktiven Formularen.

`404` bei unbekannter ID.

## `POST /v1/forms` – Formular anlegen

Angemeldet, Recht `form` / `createupdate`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht sind `name`, `email`, `emailSubject` und `emailTemplate`.

| Feld | Regel |
|---|---|
| `name`, `metaTitle` | bis 255 Zeichen |
| `active` | Standard `false` |
| `email` | eine oder mehrere Adressen, durch Kommas getrennt; eine ungültige macht das Feld `invalid`, weil der Shop sonst keine E-Mail senden könnte |
| `emailSubject` | bis 255 Zeichen, eine Zeile |
| `emailTemplate` | reiner Text mit Platzhaltern, bis 100.000 Zeichen |
| `text`, `text2` | HTML, wird unverändert gespeichert, bis 1.000.000 Zeichen |
| `metaKeywords`, `metaDescription` | bis 5000 Zeichen |
| `shopIds` | leer: alle Shops |
| `attributes` | Freitextfelder wie `GET /v1/attributes/s_cms_support_attributes` |
| `fields` | wahlweise bis zu 100 Felder für den Anfang; Fehler heißen z. B. `fields.0.name` |

Antwort `201` wie `GET`, `422` mit `errors`. Die SEO-URL entsteht, sobald das Formular aktiv ist.

## `PUT /v1/forms/{id}` – Formular ändern

Angemeldet, Recht `form` / `createupdate`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Werte ändern sich; ein gespeicherter Wert wird immer wieder angenommen. `changed` ist Pflicht (Wert des letzten Lesens): `409` mit `code: changed`, wenn inzwischen jemand anderes gespeichert hat, außer mit `force: true`. Felder haben eigene Endpunkte.

## `DELETE /v1/forms/{id}` – Formular löschen

Angemeldet, Recht `form` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Felder, Freitextfelder und Übersetzungen werden mit gelöscht. `409` mit `code: in_use` und den Verwendungen (`effect` `breaks`), wenn Texte auf das Formular verlinken oder es in einem Shop das Anfrageformular der Artikelseite und des Warenkorbs ist (Einstellung „Anfrageformular“); `?force=1` löscht trotzdem. `204`, `404` bei unbekannter ID.

## `POST /v1/forms/delete` – Mehrere Formulare löschen

Angemeldet, Recht `form` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"ids": [1, 2], "force": false}`, höchstens 100. Jedes Formular wird einzeln gelöscht. Antwort mit `deleted`, `notFound` und `inUse` (`id`, `name`, `forceable`).

## `POST /v1/forms/{id}/duplicate` – Formular kopieren

Angemeldet, Recht `form` / `createupdate`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"name": "Kontakt 2"}`. Kopiert Felder, Freitextfelder und Übersetzungen, nur den übersetzten Namen nicht, weil er den neuen verdecken würde. Antwort `201` wie `GET`.

## `POST /v1/forms/{id}/preview` – Vorschau von Formular und E-Mail

Angemeldet, Recht `form` / `read`; mit Sitzung zusätzlich `X-CSRF-Token`. Body mit `shopId` (`null`: Hauptshop) und wahlweise ungespeicherten Werten für `name`, `email`, `emailSubject`, `emailTemplate`, `text` und `text2`. Sendet keine E-Mail.

`html` und `confirmationHtml` sind ganze HTML-Dokumente und gehören in einen abgeschotteten Rahmen (`SandboxPreview`). `themeStyles` sagt, ob das Stylesheet des Themes eingebunden ist, `translated` nennt Texte aus der Übersetzung. `mail` enthält `from`, `to`, `replyTo` (`null` ohne Feld vom Typ E-Mail), `subject`, `text` und `problems`; für Eingaben stehen die Bezeichnungen der Felder in Klammern.

## `POST /v1/forms/{id}/fields` – Feld hinzufügen

Angemeldet, Recht `form` / `createupdate`; mit Sitzung zusätzlich `X-CSRF-Token`. Das Feld kommt ans Ende. Antwort `201` mit dem ganzen Formular; `409` mit `code: too_many_fields` ab 100 Feldern.

| Feld | Regel |
|---|---|
| `name` | Pflicht; Buchstaben ohne Umlaute, Ziffern, `-`, `_`, am Anfang keine Ziffer (`invalid`). Einmalig im Formular ohne Unterschied zwischen Groß- und Kleinschreibung (`taken`). Namen, die die Seite selbst verwendet, sind `reserved`, z. B. `Submit`. Bei `text2` zwei Namen mit Semikolon (`pair`) |
| `label` | Pflicht; HTML möglich, z. B. ein Link. Bei `text2` zwei Teile mit Semikolon, beide ausgefüllt |
| `type` | `text` (Standard), `textarea`, `email`, `nourl` (Text ohne Webadressen), `date`, `select`, `radio`, `checkbox`, `text2` (zwei Felder nebeneinander), `hidden`; andere nur, wenn sie schon gespeichert sind (`option`) |
| `class` | CSS-Klassen; Standard `normal`, bei `text2` `strasse;nr` |
| `value` | Vorgabe ohne `<`, `>` und `"` (`invalid`). Bei `select` und `radio` die Antworten mit Semikolon (`required`), bei `checkbox` der Text, der gesendet wird (Standard `1`), bei `date` `JJJJ-MM-TT`. `0` ist als Antwort nicht möglich (`zero`), weil der Shop sie wie eine leere Eingabe behandelt |
| `note` | bis 255 Zeichen, HTML möglich |
| `errorMessage` | bis 255 Zeichen; am Feld zeigt der Shop sie als Text ohne HTML |
| `required` | Standard `false`; bei `hidden` nur mit Vorgabe (`hidden`) |

## `PUT /v1/forms/{id}/fields/order` – Felder sortieren

Angemeldet, Recht `form` / `createupdate`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"ids": [3, 1, 2]}` mit allen Feldern des Formulars. `409` mit `code: fields_changed`, wenn eines fehlt oder nicht dazugehört. Antwort mit dem ganzen Formular.

## `PUT /v1/forms/{id}/fields/{fieldId}` – Feld ändern

Angemeldet, Recht `form` / `createupdate`; mit Sitzung zusätzlich `X-CSRF-Token`. `changed` und `force` wie beim Formular, mit dem Wert des Feldes. Mit `updatePlaceholders: true` ersetzt ein neuer `name` den alten in Betreff und Text der E-Mail, auch in den Übersetzungen des Formulars, außer in Shops mit übersetztem Feldnamen. Antwort mit dem ganzen Formular.

## `DELETE /v1/forms/{id}/fields/{fieldId}` – Feld löschen

Angemeldet, Recht `form` / `createupdate`; mit Sitzung zusätzlich `X-CSRF-Token`. Löscht auch die Übersetzungen des Feldes. Die E-Mail bleibt, wie sie ist. `204`, `404` bei unbekannter ID.
