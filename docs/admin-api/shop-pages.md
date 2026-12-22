# Admin-API: Shopseiten und Seitengruppen

Modul `shop-pages` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/shop-pages.yaml`](./openapi/shop-pages.yaml). Entscheidungen und Vergleich mit dem Ext-JS-Modul: [`../backend/shop-pages.md`](../backend/shop-pages.md).

Rechte wie im Ext-JS-Backend, Ressource `site`: `read`, `createSite`, `updateSite`, `deleteSite`, `createGroup`, `deleteGroup`. Übersetzungen laufen über [`/v1/translations/shop-page/…`](./shared-records.md), die Verwendungen vor dem Löschen über `/v1/usages/shop-page`.

## `GET /v1/shop-pages` – Shopseiten

Angemeldet, Recht `site` / `read`. Liste nach den Regeln unter „Listen“; Suche (`q`) in Name und Inhalt, Standard-Sortierung `name`. Je Seite `id`, `name`, `active`, `position`, `parentId` (`null` bei Hauptseiten) mit `parent` (Name), `link`, `groupIds` mit `groups` (Namen), `shopIds` mit `shops` (Namen; leer: alle Shops) und `changed`. Filter: `active`, `hasLink`, `parentId`, `groupId` und `shopId` (auch Seiten ohne Shopauswahl, weil es sie in jedem Shop gibt). Exportierbar als CSV und XLSX.

## `GET /v1/shop-pages/schema` – Spalten der Seitenliste

Angemeldet, Recht `site` / `read`.

## `GET /v1/shop-pages/tree` – Gruppen und Seiten

Angemeldet, Recht `site` / `read`. `groups` wie `GET /v1/page-groups`, `pages` mit allen Seiten in der Reihenfolge der Menüs. Eine Seite kann in mehreren Gruppen stehen. Der Shop zeigt eine Unterseite nur in Gruppen, in denen auch ihre übergeordnete Seite steht.

## `GET /v1/shop-pages/{id}` – Shopseite

Angemeldet, Recht `site` / `read`. Felder wie in der Liste, dazu `html` (Inhalt wie gespeichert, mit Smarty-Tags wie `{media}`), `target`, `pageTitle`, `metaKeywords`, `metaDescription`, `templates` (drei Paare aus `variable` und `path`), `attributes` (Freitextfelder), `children` (Unterseiten) und `addresses` (Adresse je aktivem Shop, der die Seite zeigt; `seo` ist `false`, solange es keine SEO-URL gibt; leer bei inaktiven Seiten). `404` bei unbekannter ID.

## `POST /v1/shop-pages` – Shopseite anlegen

Angemeldet, Recht `site` / `createSite`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht sind `name` und `groupIds`.

| Feld | Regel |
|---|---|
| `name` | bis 255 Zeichen |
| `active` | Standard `true` |
| `html` | wird unverändert gespeichert, bis 1.000.000 Zeichen |
| `groupIds` | mindestens eine Gruppe (`required`, `not_found`) |
| `shopIds` | leer: alle Shops |
| `parentId` | übergeordnete Seite oder `null`; `own_branch`, wenn die Seite unter sich selbst stünde |
| `position` | 0 bis 1.000.000; ohne Angabe die letzte Stelle |
| `link` | Webadresse, `mailto:`, `tel:` oder Pfad im Shop, bis 255 Zeichen, ohne Leerzeichen, Anführungszeichen und geschweifte Klammern (`invalid`) |
| `target` | leer oder Name des Fensters aus Buchstaben, Ziffern, `-`, `_` |
| `pageTitle`, `metaDescription` | bis 255 Zeichen |
| `metaKeywords` | bis 5000 Zeichen |
| `templates` | genau drei Paare; `variable` ist ein Name für Smarty, `path` eine Datei des Themes mit der Endung `.tpl`; beides oder keines. Fehler: `templates.0.path` |
| `attributes` | Freitextfelder wie `GET /v1/attributes/s_cms_static_attributes` |

Antwort `201` wie `GET`, `422` mit `errors`. Menüs und SEO-URL entstehen sofort.

## `PUT /v1/shop-pages/{id}` – Shopseite ändern

Angemeldet, Recht `site` / `updateSite`; mit Sitzung zusätzlich `X-CSRF-Token`. Nur gesendete Felder ändern sich; ein gespeicherter Wert wird immer wieder angenommen, auch wenn er heute nicht mehr zulässig wäre. `changed` ist Pflicht (Wert des letzten Lesens): `409` mit `code: changed`, wenn inzwischen jemand anderes gespeichert hat, außer mit `force: true`. Ändern sich nur Inhalt, `metaDescription`, `metaKeywords` oder Vorlagen, wird die Seite im HTTP-Cache erneuert, sonst der ganze HTTP-Cache, weil die Menüs auf jeder Seite stehen und Unterseiten den Titel ihrer übergeordneten Seite zeigen.

## `PUT /v1/shop-pages/{id}/position` – Shopseite verschieben

Angemeldet, Recht `site` / `updateSite`; mit Sitzung zusätzlich `X-CSRF-Token`. Body `{"parentId": 3, "previousId": null}`: unter welche Seite (`null`: Hauptseite) und hinter welche Seite mit derselben übergeordneten Seite (`null`: an den Anfang). Seiten mit derselben übergeordneten Seite haben eine gemeinsame Reihenfolge über alle Gruppen; die Gruppen der Seite bleiben. `204`; `422` mit `own_branch` oder `not_found`.

## `DELETE /v1/shop-pages/{id}` – Shopseite löschen

Angemeldet, Recht `site` / `deleteSite`; mit Sitzung zusätzlich `X-CSRF-Token`. Unterseiten werden Hauptseiten, Übersetzungen und Freitextfelder werden mit gelöscht. `409` mit `code: in_use` und den Verwendungen (`effect` `breaks`), wenn Textbausteine, andere Shopseiten, Kategorien, Blogartikel, Formulare, E-Mail-Vorlagen, Einkaufswelten, Hersteller, Zahlungs- und Versandarten, Einstellungen des Shops und des Themes oder deren Übersetzungen auf die Seite verlinken; `?force=1` löscht trotzdem. `204`, `404` bei unbekannter ID.

## `GET /v1/page-groups` – Seitengruppen

Angemeldet, Recht `site` / `read`. `data` mit allen Gruppen: `id`, `name`, `key` (Kürzel für Vorlagen, `{$sMenu.key}`, mit Bindestrich `{$sMenu['my-key']}`), `active`, `mappingId` (Gruppe, die diese in ihren Shops ersetzt), `shopIds` (zugeordnete Shops), `protected` (Ablage `disabled` für Seiten ohne Gruppe), `pages` (Zahl der Seiten) und `changed`.

## `GET /v1/page-groups/{id}` – Seitengruppe

Angemeldet, Recht `site` / `read`. Eine Gruppe wie in der Liste, `404` bei unbekannter ID.

## `POST /v1/page-groups` – Seitengruppe anlegen

Angemeldet, Recht `site` / `createGroup`; mit Sitzung zusätzlich `X-CSRF-Token`. Pflicht sind `name` (bis 255 Zeichen) und `key` (bis 100 Zeichen, Buchstaben, Ziffern, `-`, `_`), beide einmalig (`taken`, ohne Unterschied zwischen Groß- und Kleinschreibung). Wahlweise `active`, `shopIds` und `mappingId`; ersetzt werden kann nur eine Gruppe, die selbst keine andere ersetzt (`invalid`). Antwort `201`.

## `PUT /v1/page-groups/{id}` – Seitengruppe ändern

Angemeldet, Recht `site` / `updateSite`, für ein anderes `key` zusätzlich `config` / `update` (`403`); mit Sitzung zusätzlich `X-CSRF-Token`. `changed` und `force` wie bei Shopseiten. Die Seiten der Gruppe folgen einem geänderten `key`, Vorlagen des Themes nicht. Das `key` der Ablage `disabled` ist fest (`readOnly`).

## `DELETE /v1/page-groups/{id}` – Seitengruppe löschen

Angemeldet, Recht `site` / `deleteGroup`; mit Sitzung zusätzlich `X-CSRF-Token`. Die Seiten behalten ihre anderen Gruppen; Seiten ohne andere Gruppe kommen in die Ablage `disabled`. Gruppen, die diese ersetzt haben, werden eigene Menüs. `409` mit `code: protected` bei der Ablage. `204`.
