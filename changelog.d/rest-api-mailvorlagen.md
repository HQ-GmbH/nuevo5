# REST-API und E-Mail-Vorlagen

## CHANGELOG: Geändert
- **Feste Regeln für Befehle in E-Mail-Vorlagen** (2026-12-23; neu `engine/Nuevo5/Components/Mail/`, `engine/Nuevo5/AdminApi/MailTemplate/BlockedMailTexts.php`, `engine/Nuevo5/AdminApi/SystemCheck/Check/MailTemplateChecks.php`; geändert `engine/Shopware/Components/StringCompiler.php`, `engine/Shopware/Components/TemplateMail.php`, `engine/Shopware/Components/Template/Security.php`, `engine/Shopware/Controllers/Backend/Mail.php`, `engine/Shopware/Configs/Default.php`, `engine/Nuevo5/AdminApi/MailTemplate/`): Versand, klassisches Modul und Vorschau des neuen Backends verwenden dieselben Regeln. Mitgelieferte Vorlagen bleiben unverändert. **Hinweis zum Update:** Eine Vorlage mit einem gesperrten Befehl wird nicht verschickt; Log, Vorschau und die neue Systemprüfung „Befehle in E-Mail-Vorlagen“ nennen Vorlage und Zeile. Ausnahmen: `template_security` in `config.php`, siehe `docs/backend/mail-templates.md`.
  *One set of rules for commands in mail templates: when mails are sent, in the classic module and in the preview. Templates that come with the shop give the same result. **Update note:** a template with a blocked command is not sent; the log, the preview and the new system check name template and line.*
- **REST-API: Shops löschen mit denselben Prüfungen wie im Backend** (2026-12-23; neu `engine/Nuevo5/AdminApi/Shop/ShopDeletion.php`, `engine/Nuevo5/Components/Api/RecordInUseException.php`; geändert `engine/Shopware/Components/Api/Resource/Shop.php`, `engine/Shopware/Controllers/Backend/Config.php`, `engine/Nuevo5/AdminApi/Shop/ShopWriter.php`): `DELETE /api/shops/{id}` antwortet mit Status 409 beim Standardshop, bei aktiven Shops und bei Shops in Verwendung und räumt sonst zugehörige Einstellungen und Übersetzungen mit auf.
  *REST API: deleting a shop follows the rules of the backend; status 409 for the default shop, for active shops and for shops in use.*
- **REST-API: Felder der Benutzer** (2026-12-23; `engine/Shopware/Components/Api/Resource/User.php`): `GET /api/users` liefert die Stammdaten ohne `apiKey`, `sessionId`, `password` und `encoder`. Filter und Sortierung gelten für die gelieferten Felder, sonst Status 400. API-Schlüssel und Passwort lassen sich setzen.
  *REST API: users come with their master data, without `apiKey`, `sessionId`, `password` and `encoder`; filters and sorting work with the returned fields, otherwise status 400.*

## FEATURELISTE: Backend
| Systemprüfung „Befehle in E-Mail-Vorlagen“: findet Vorlagen, die der Shop wegen eines gesperrten Befehls nicht verschickt | fertig | Betreiber | 2026-12-23 | [E-Mail-Vorlagen](docs/backend/mail-templates.md#erlaubte-befehle) |

## HANDBUCH: Betreiberinnen und Betreiber
### Update: Befehle in E-Mail-Vorlagen
- Was: Für Befehle in E-Mail-Vorlagen gilt eine feste Liste. Die mitgelieferten Vorlagen halten sie ein, eigene und die von Plugins fast immer.
- Nach dem Update: Im neuen Backend „Systemprüfung“ öffnen und „Befehle in E-Mail-Vorlagen“ prüfen. Jede genannte Vorlage verschickt der Shop erst wieder, wenn der Befehl entfernt ist. Die Vorschau der Vorlage zeigt Feld und Zeile.
- Vorlage von einem Plugin: beim Hersteller nach einer neuen Fassung fragen. Bis dahin hilft eine Ausnahme in `config.php`, siehe [`docs/backend/mail-templates.md`](../backend/mail-templates.md#erlaubte-befehle).

## HANDBUCH: Plugin-Anbieter
### Befehle in E-Mail-Vorlagen
- Erlaubt: Variablen, Modifier, `{block}`, `{include}`, alles, was das Plugin mit `registerPlugin()` oder `registerClass()` anmeldet.
- Nicht erlaubt: PHP-Funktionen, die andere Funktionen aufrufen (z. B. `array_map`), nicht angemeldete statische Klassen, Konstanten außer Schaltern wie `ENT_QUOTES`, `{action}`, `{fetch}`. Der Versand endet mit `Nuevo5\Components\Mail\BlockedMailCommandException`.
- Lösung: den Wert in PHP berechnen und als Variable übergeben oder einen eigenen Modifier anmelden. Liste und Beispiel: [`docs/backend/mail-templates.md`](../backend/mail-templates.md#erlaubte-befehle).

### REST-API: Benutzer und Shops
- `GET /api/users` liefert `apiKey`, `sessionId`, `password` und `encoder` nicht, ebenso die Ressource `Shopware\Components\Api\Resource\User` in Arrays. PHP-Code bekommt sie als Objekt (`HYDRATE_OBJECT`), wenn der Aufrufer die Rechte hat.
- `DELETE /api/shops/{id}` und `Shopware\Components\Api\Resource\Shop::delete()` lehnen den Standardshop, aktive Shops und Shops in Verwendung ab: Status 409, `Nuevo5\Components\Api\RecordInUseException`. Aktive Shops vorher abschalten (`active: false`).
