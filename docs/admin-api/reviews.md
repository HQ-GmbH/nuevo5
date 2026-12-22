# Admin-API: Bewertungen

Modul `reviews` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/reviews.yaml`](./openapi/reviews.yaml). Entscheidungen und Vergleich mit dem Ext-JS-Modul: [`../backend/reviews.md`](../backend/reviews.md).

Rechte wie im Ext-JS-Backend mit der Ressource `vote`: `read`, `accept` (freigeben und ausblenden), `comment` (antworten, Shop zuordnen) und `delete`. Text, Sterne, Name und das Merkmal „Verifizierter Kauf“ lassen sich über keinen Endpunkt ändern.

## `GET /v1/reviews` – Bewertungen

Angemeldet, Recht `vote` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Überschrift, Text, Name, E-Mail-Adresse und Artikel, Standard-Sortierung `-date`. Filter unter anderem `active` (im Shop sichtbar), `answered`, `verified`, `articleId` und `shopId`. Die E-Mail-Adresse steht nur im Detail. Exportierbar als CSV und XLSX.

## `GET /v1/reviews/schema` – Spalten der Liste

Angemeldet, Recht `vote` / `read`.

## `GET /v1/reviews/{id}` – Bewertung

Angemeldet, Recht `vote` / `read`. Felder der Liste, dazu `email` (kann leer sein), `answer` (HTML oder `null`), `answerDate`, `articleActive`, `customer` (nur mit `customer` / `read`), `order` (Bestellung, die den Kauf belegt; nur mit `order` / `read`) und `changed`. `verified` ist das Merkmal „Verifizierter Kauf“.

## `PUT /v1/reviews/{id}` – Antworten

Angemeldet, Recht `vote` / `comment`; mit Sitzung zusätzlich `X-CSRF-Token`.

| Feld | Regel |
|---|---|
| `answer` | HTML bis 20.000 Zeichen: Absätze, Fett, Kursiv, Unterstrichen, Durchgestrichen, Listen, Zitat, Überschriften 2 bis 4, Links, Ausrichtung. Anderes Markup: `markup`. `null` oder ohne Text entfernt die Antwort |
| `shopId` | ID eines Shops oder `null`; unbekannt: `notFound` |
| `changed`, `force` | Schutz gegen gleichzeitiges Bearbeiten |

Das Datum der Antwort setzt der Server: jetzt bei neuer oder geänderter Antwort, leer ohne Antwort. Andere Felder sind `422` mit `unknown`.

## `POST /v1/reviews/approve` – Freigeben oder ausblenden

Angemeldet, Recht `vote` / `accept`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `ids` (bis 100) und `approved` (`true`: im Shop sichtbar). Antwort: `changed` und `notFound`.

## `DELETE /v1/reviews/{id}` – Löschen

Angemeldet, Recht `vote` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. `204`, `404` bei unbekannter ID.

## `POST /v1/reviews/delete` – Mehrere löschen

Angemeldet, Recht `vote` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Body: `ids`, bis 100. Antwort: `deleted` und `notFound`.
