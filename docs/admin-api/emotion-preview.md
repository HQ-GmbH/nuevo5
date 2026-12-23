# Admin-API: Vorschau einer Einkaufswelt

Modul `emotion-preview` der [Admin-API](./README.md). Anmeldung, Rechte und Fehler: [`README.md`](./README.md). Maschinenlesbar: [`openapi/emotion-preview.yaml`](./openapi/emotion-preview.yaml). Hintergrund: [`../backend/emotion-preview.md`](../backend/emotion-preview.md).

## `POST /v1/emotions/{id}/preview` – Vorschau eines Entwurfs

Angemeldet, Recht `emotion` / `update`; `X-CSRF-Token`. Body wie bei [`PUT /v1/emotions/{id}`](./emotions.md), aber ohne `changed` und `force`: `settings`, `autofill`, `attributes`, `elements`. Was fehlt, gilt wie gespeichert; `{}` zeigt den gespeicherten Stand. Es gelten dieselben Prüfungen wie beim Speichern, höchstens 8 MiB. Die Einkaufswelt selbst ändert sich nicht.

```json
{
  "previewId": 41,
  "expiresAt": "2026-12-23T10:15:00+01:00",
  "shops": [{"shopId": 1, "name": "Demoshop", "url": "https://shop.example/widgets/emotion/preview/?emotionId=41&secret=…&__shop=1", "embeddable": true}],
  "devices": [{"alias": "xl", "width": 1260}, {"alias": "l", "width": 1024}, {"alias": "m", "width": 768}, {"alias": "s", "width": 480}, {"alias": "xs", "width": 340}]
}
```

- `shops`: aktive Shops, bei zugeordneten Shops nur diese. Zuerst steht der Shop, zu dem die Kategorien der Einkaufswelt gehören. Die Liste ist leer, wenn alle zugeordneten Shops inaktiv sind.
- `embeddable`: Schema, Host und Port sind dieselben wie beim Backend. Das neue Backend öffnet die Vorschau trotzdem in einem eigenen Fenster ([Grund](../backend/emotion-preview.md#eigenes-fenster-statt-rahmen)).
- `url` enthält ein Geheimnis. Wer die Adresse kennt, sieht den Entwurf ohne Anmeldung. Nicht protokollieren und nicht weitergeben.
- Jeder Aufruf ersetzt die vorige Vorschau derselben Einkaufswelt, auch die einer anderen Person; deren Adresse gilt dann nicht mehr.
- `404` bei unbekannter ID und bei Vorschaukopien, `413` über 8 MiB, `422` mit den Feldern wie beim Speichern.

## `DELETE /v1/emotions/{id}/preview` – Vorschau beenden

Angemeldet, Recht `emotion` / `update`; `X-CSRF-Token`. Löscht die Vorschaukopie. `204`, auch wenn es keine gibt. Speichern und Löschen der Einkaufswelt entfernen sie ebenfalls, sonst der Cronjob. Nach 24 Stunden (`expiresAt`) zeigt der Shop sie nicht mehr, auch wenn sie noch nicht gelöscht ist.
