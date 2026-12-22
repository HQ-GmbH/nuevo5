# Gutscheine

## CHANGELOG: Hinzugefügt
- **Gutscheine im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Voucher/` (`CodePattern`, `VoucherCodeRuns`, `VoucherDetails`, `VoucherInput`, `VoucherUsages`, `VoucherWriter`), `engine/Nuevo5/AdminApi/Controller/VoucherController.php`, `VoucherCodeController.php`, `_sql/migrations/3206-voucher-code-runs.php`, `admin-app/src/features/vouchers/`, `docs/backend/vouchers.md`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/vouchers.xml`): Liste mit Status, Filtern und Export, Formular mit Erklärungen und einem Text zur Wirkung des Gutscheins, Duplizieren, Deaktivieren und Löschen mit Anzeige der Folgen. Individuelle Codes lassen sich ergänzen oder ersetzen, große Mengen laufen im Hintergrund; eingelöste und vergebene Codes bleiben immer erhalten. Das klassische Modul bleibt nutzbar.
  *New backend: vouchers with a general code or individual codes; codes are added or replaced in the background, redeemed and reserved ones always stay.*

## FEATURELISTE: Backend
| Gutscheine im neuen Backend: Liste mit Status und Export, Formular mit Vorschau der Wirkung, individuelle Codes ergänzen oder ersetzen (große Mengen im Hintergrund), Codes suchen, exportieren und als eingelöst markieren | in Arbeit | Betreiber, Entwicklung | 2026-12-22 | [Gutscheine](docs/handbuch/STICHPUNKTE.md#gutscheine-im-neuen-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Gutscheine im neuen Backend
- Was: Gutscheine mit einem Code für alle oder mit individuellen Codes, die je einmal gelten.
- Wo: Menü „Gutscheine“ unter „Marketing“; das klassische Modul erreichst du über den Link oben auf der Seite.
- Anlegen: Bezeichnung, Art, Bestellnummer und Wert eingeben. Unter „So wirkt der Gutschein“ steht, was die Kundschaft bekommt.
- Individuelle Codes: Gutschein speichern, dann „Codes erzeugen“. Große Mengen laufen im Hintergrund weiter (Cronjob der Hintergrundverarbeitung nötig).
- Codes ersetzen: Nur freie Codes werden ungültig. Eingelöste und vergebene Codes und solche in einem Warenkorb bleiben. Gedruckte Codes, die der Shop nicht als vergeben kennt, gelten als frei und werden ersetzt.
- Deaktivieren statt löschen: „Weitere Aktionen“, „Deaktivieren“ beendet den Gutschein sofort. Gutscheine mit eingelösten oder vergebenen Codes lassen sich nicht löschen.
- Exportieren: Schaltfläche „Exportieren“ über der Liste der Codes. Die Datei enthält auch Namen von Kundinnen und Kunden und gehört in sichere Hände.
- Rechte: `voucher` mit `read`, `create`, `update`, `delete`, `export` und `generate` (Codes erzeugen und Status ändern).

## HANDBUCH: Entwicklung und Betrieb
### Gutscheine: Admin-API und Läufe
- Endpunkte unter `/v1/vouchers`, siehe `docs/admin-api/vouchers.md`; Aufbau und Regeln der Codes: `docs/backend/vouchers.md`.
- Läufe der Art `voucher_codes` in `s_nuevo5_voucher_code_runs` (Migration 3206); abgeschlossene werden nach 30 Tagen beim nächsten Erzeugen gelöscht.
