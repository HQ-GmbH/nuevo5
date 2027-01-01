# Admin-API: Newsletter

Modul `newsletters` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/newsletters.yaml`](./openapi/newsletters.yaml). Entscheidungen, Versand und Vergleich mit dem Ext-JS-Modul: [`../backend/newsletters.md`](../backend/newsletters.md).

Rechte wie im Ext-JS-Backend mit der Ressource `newslettermanager`: `read`, `write` und `delete`. Werte von `status`: `draft` (Entwurf), `paused` (Freigabe zurückgenommen, einige haben ihn schon), `scheduled` (freigegeben, Termin in der Zukunft), `sending` und `sent`.

## `GET /v1/newsletters` – Newsletter

Angemeldet, Recht `newslettermanager` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Betreff und Absenderadresse, Standard-Sortierung `-id`. Je Newsletter unter anderem `status`, `scheduledAt`, `recipients` (Zahl bei der letzten Freigabe), `read`, `clicked`, `orders` und `revenue` (netto ohne Versandkosten, in der Standardwährung). Nach `orders` und `revenue` lässt sich nicht sortieren. Exportierbar als CSV und XLSX.

## `GET /v1/newsletters/schema` – Spalten der Liste

Angemeldet, Recht `newslettermanager` / `read`.

## `GET /v1/newsletters/form-options` – Auswahllisten

Angemeldet, Recht `newslettermanager` / `read`. `templates`, `senders`, `customerGroups`, `recipientGroups`, `currency`, `defaults` (Werte eines neuen Newsletters) und `tracking` (Grundeinstellung `nuevo5NewsletterTracking`).

## `GET /v1/newsletters/{id}` – Newsletter

Angemeldet, Recht `newslettermanager` / `read`. Alle Felder aus der Tabelle unten, dazu `status`, `otherContents` (Arten weiterer Inhalte, z. B. von Plugins), `run` (letzter Versand im Hintergrund oder `null`), `statistics` und `changed`. `statistics.deliveries` zählt `sent`, `failed` (vom Mailserver abgelehnt), `skipped` (ungültig oder inzwischen abgemeldet) und `unclear` (der Versand wurde bei dieser Adresse unterbrochen); `null` bei Newslettern, die vor Einführung der Zählung fertig waren. `404` bei unbekannter ID.

## `POST /v1/newsletters` – Newsletter anlegen

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht sind `subject` und `senderMail`. Der Newsletter beginnt als Entwurf.

| Feld | Regel |
|---|---|
| `subject` | bis 100 Zeichen, Smarty |
| `headline` | Überschrift über dem Text, bis 255 Zeichen, Smarty |
| `content` | HTML mit Smarty, bis 1.000.000 Zeichen |
| `senderMail`, `senderName` | Absender, je bis 255 Zeichen |
| `plainText` | ohne HTML versenden |
| `published` | im Newsletter-Archiv des Shops zeigen |
| `confirmedOnly` | nur an Adressen, die ihre Anmeldung per E-Mail bestätigt haben; bei neuen Newslettern `true` |
| `templateId` | Vorlage aus `form-options` |
| `shopId` | Shop, dessen Adressen, Texte und Aussehen gelten; begrenzt auch `customerGroups` |
| `customerGroup` | Schlüssel der Kundengruppe, deren Preise der Newsletter zeigt |
| `scheduledAt` | `YYYY-MM-DD HH:MM` oder `null` für sofort nach der Freigabe |
| `customerGroups` | Schlüssel von Kundengruppen: Kunden des gewählten Shops mit Newsletter-Anmeldung |
| `recipientGroups` | IDs von Empfängergruppen |
| `customerStreams` | IDs von Customer Streams |
| `elements` | alle Inhalte in ihrer Reihenfolge, bis 50, siehe unten |

`elements` enthält immer alle Inhalte; was fehlt, wird entfernt. Vorhandene behalten ihre `id`, neue haben `null`. Arten:

- `text` (genau einmal): Platz von `headline` und `content`.
- `articles`: `headline` und `articles` (1 bis 50) mit `mode` und `number`. `fix` ist der Artikel mit der Nummer, `random`, `new` und `top` wählt der Shop beim Versand. `name` wird nur gelesen.
- `voucher` (höchstens einmal): `voucherId` eines Gutscheins mit individuellen Codes, `headline` und `content`. `{$sVoucher.code}` ist der Code des Empfängers.
- `other`: z. B. von Plugins, mit `kind`. Lässt sich nur verschieben, nicht weglassen (`incomplete`).

Fehler nennen den Platz, z. B. `elements.1.voucherId` / `not_found`; für die ganze Liste `one_text`, `one_voucher`, `incomplete` und `max`.

Emojis lassen sich in den Texten nicht speichern (`characters`). Antwort `201` wie `GET`, `422` mit `errors`, `409` mit `code: template_error` und `templateErrors` bei Fehlern in den Texten; mit `ignoreTemplateErrors: true` wird trotzdem gespeichert.

## `PUT /v1/newsletters/{id}` – Newsletter ändern

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Felder ändern sich, weitere Inhalte bleiben erhalten. `changed` ist Pflicht: `409` mit `code: changed`, wenn jemand anderes inzwischen gespeichert hat, außer mit `force: true`. `409` mit `released`, solange der Newsletter freigegeben ist, und mit `sent` nach dem Versand; dann lässt sich nur noch `published` ändern.

## `DELETE /v1/newsletters/{id}` – Newsletter löschen

Angemeldet, Recht `newslettermanager` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Die Auswertung wird mit gelöscht. `409` mit `released`, solange er freigegeben ist. `204`, `404` bei unbekannter ID.

## `POST /v1/newsletters/{id}/duplicate` – Newsletter duplizieren

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`. Neuer Entwurf mit denselben Inhalten und Empfängern, ohne Termin. Antwort `201`.

## `POST /v1/newsletters/recipient-count` – Empfänger zählen

Angemeldet, Recht `newslettermanager` / `read`; mit Sitzung zusätzlich `X-CSRF-Token`. Body mit `shopId`, `confirmedOnly` (Standard `false`), `customerGroups`, `recipientGroups` und `customerStreams`. Antwort: `total` (Empfänger, jede Adresse einmal), `unconfirmed` (davon ohne Bestätigung per E-Mail) und `excluded` (mit `confirmedOnly` ausgelassene Adressen).

## `GET /v1/newsletters/{id}/preview` – Vorschau des gespeicherten Newsletters

Angemeldet, Recht `newslettermanager` / `read`. Mit erfundenem Empfänger und, wenn der Gutschein am Versandtag gilt, einem Beispielcode statt eines Gutscheincodes. Antwort wie bei den [E-Mail-Vorlagen](./mail-templates.md): `subject`, `fromMail`, `fromName`, `text`, `html`, `hiddenSettings` und `error`.

## `POST /v1/newsletters/preview` – Vorschau ohne Speichern

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"id": 5, "values": {…}}`: `values` ersetzt Felder des gespeicherten Newsletters, ohne `id` die eines neuen. Es wird nichts gespeichert, versendet oder gezählt.

## `POST /v1/newsletters/test-mail` – Testmail

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`. Body wie bei der Vorschau, dazu `recipient`. Geht an genau diese Adresse, mit „[Test]“ vor dem Betreff. Höchstens 20 Testmails je Benutzer und Stunde, zusammen mit denen der E-Mail-Vorlagen; danach `429` mit `Retry-After`. `409` mit `template_error`, `502` mit `send_failed`.

## `POST /v1/newsletters/{id}/release` – Newsletter freigeben

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"changed": "…"}`. Der Versand beginnt sofort oder zum Termin, über die Hintergrundverarbeitung und die Cron-Adresse. Jede Adresse erhält den Newsletter höchstens einmal. `422`: `content` / `required`, `shopId` / `inactive`, `recipients` / `no_recipients`, `voucher` / `voucher_invalid` (zum Termin nicht gültig) oder `voucher_codes` (weniger freie Codes als Empfänger). `409`: `changed`, `sent`, `template_error`. Bei einem freigegebenen Newsletter, dessen Versand nach einem Fehler steht, geht es damit weiter. Gehen beim Versand die Codes aus oder gilt der Gutschein nicht mehr, hält er an und `run.backgroundError` ist `voucher_codes` oder `voucher_invalid`. Fortschritt: `/v1/background-runs/newsletters/{id}` mit der ID aus `run`. `409` mit `deliveries_summed`, wenn die Zustelldaten nach der eingestellten Frist durch Summen ersetzt sind (`statistics.summedAt`); dann bleibt nur `duplicate`.

## `POST /v1/newsletters/{id}/withdraw` – Freigabe zurücknehmen

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`. Es geht keine weitere E-Mail hinaus. Nach der nächsten Freigabe erhalten ihn nur die, die ihn noch nicht haben. `409` mit `sent` nach dem Versand.

## `GET /v1/newsletters/recipients` – Empfänger

Angemeldet, Recht `newslettermanager` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in der Adresse. Je Eintrag `email`, `name`, `isCustomer`, `customerId`, `groupId`, `group`, `confirmed` mit `confirmedAt` (Anmeldung per E-Mail bestätigt), `addedAt` und der letzte Newsletter (`null`, sobald dessen Zustelldaten durch Summen ersetzt sind). Der Export gilt als Export mit personenbezogenen Daten und wird protokolliert.

## `GET /v1/newsletters/recipients/schema` – Spalten der Empfänger

Angemeldet, Recht `newslettermanager` / `read`.

## `POST /v1/newsletters/recipients` – Empfänger hinzufügen

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"email": "…", "groupId": 1}`. Der Eintrag gilt als nicht bestätigt. `422` mit `taken`, wenn die Adresse schon in der Gruppe ist.

## `POST /v1/newsletters/recipients/move` – Empfänger verschieben

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"ids": [1, 2], "groupId": 3}` mit bis zu 500 IDs. Antwort: `moved` und `skipped` (Kunden haben keine Gruppe; Adressen, die schon in der Gruppe sind).

## `POST /v1/newsletters/recipients/delete` – Empfänger entfernen

Angemeldet, Recht `newslettermanager` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"ids": [1, 2]}` mit bis zu 500 IDs. Entfernt auch Name und Anschrift aus der Anmeldung; Kundenkonten bleiben. Antwort: `deleted` und `notFound`.

## `GET /v1/newsletters/groups` – Empfängergruppen

Angemeldet, Recht `newslettermanager` / `read`. Mit der Zahl der Empfänger.

## `POST /v1/newsletters/groups` – Gruppe anlegen

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"name": "…"}`, `taken` bei einem vorhandenen Namen.

## `PUT /v1/newsletters/groups/{id}` – Gruppe umbenennen

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`.

## `DELETE /v1/newsletters/groups/{id}` – Gruppe löschen

Angemeldet, Recht `newslettermanager` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. `409` mit `code: in_use` und den Verwendungen, solange sie Empfänger hat, ein nicht versendeter Newsletter an sie geht oder neue Anmeldungen dort landen.

## `GET /v1/newsletters/senders` – Absender

Angemeldet, Recht `newslettermanager` / `read`.

## `POST /v1/newsletters/senders` – Absender anlegen

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"email": "…", "name": "…"}`.

## `PUT /v1/newsletters/senders/{id}` – Absender ändern

Angemeldet, Recht `newslettermanager` / `write`; mit Sitzung zusätzlich `X-CSRF-Token`. Vorhandene Newsletter behalten ihren Absender.

## `DELETE /v1/newsletters/senders/{id}` – Absender löschen

Angemeldet, Recht `newslettermanager` / `delete`; mit Sitzung zusätzlich `X-CSRF-Token`. Vorhandene Newsletter behalten ihren Absender.
