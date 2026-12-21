# Admin-API: Shops

Modul `shops` der [Admin-API](./README.md). Anmeldung, Rechte, Fehler und Listen: [`README.md`](./README.md). Maschinenlesbar: [`openapi/shops.yaml`](./openapi/shops.yaml).

## `GET /v1/shops` – alle Shops zur Auswahl

Angemeldet, ohne besonderes Recht und ohne Parameter. `data`: Standardshop, danach die Hauptshops nach Position, Sprachshops direkt hinter ihrem Hauptshop. Je Shop `id`, `name`, `default`, `active`, `mainId` (`null` bei einem Hauptshop), `fallbackId`, `locale`, `localeName`, `currency`, `categoryId` und `position`. Host, Pfade, Theme und Mailadressen sind nicht enthalten.

```json
{"data": [
  {"id": 1, "name": "Hauptshop", "default": true, "active": true, "mainId": null, "fallbackId": null, "locale": "de_DE",
   "localeName": "Deutsch (Deutschland)", "currency": "EUR", "categoryId": 3, "position": 0}
]}
```
