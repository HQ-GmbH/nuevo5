# Anmeldung an der REST-API

## CHANGELOG: Sicherheit und Datenschutz
- **REST-API: Digest-Anmeldung abschaltbar** (2026-12-30; neu `_sql/migrations/3342-rest-api-digest.php`; `engine/Shopware/Plugins/Default/Core/RestApi/Bootstrap.php`, `engine/Nuevo5/AdminApi/Settings/CoreFormTexts.php`, `engine/Nuevo5/AdminApi/SystemCheck/Check/SecurityChecks.php`, `admin-app/src/features/system-check/{checks,i18n}.ts`): Neue Installationen nehmen nur Basic an. Vorhandene Shops mit einem API-Schlüssel behalten Digest; die Systemprüfung weist darauf hin. Basic ist unverändert.
  *REST API: Digest sign-in can be switched off. New installations accept only Basic. Existing shops with an API key keep Digest, the system check mentions it. Basic is unchanged.*

## FEATURELISTE: Sicherheit
| Digest-Anmeldung an der REST-API abschaltbar, bei neuen Installationen aus; Hinweis in der Systemprüfung | umgesetzt | Betreiber | 2026-12-30 | [REST-API: Anmeldung](docs/handbuch/STICHPUNKTE.md#rest-api-anmeldung) |

## HANDBUCH: Betreiberinnen und Betreiber
### REST-API: Anmeldung

<a id="rest-api-anmeldung"></a>
- Was: Angebundene Programme melden sich mit Benutzername und API-Schlüssel an der REST-API (`/api`) an. Basic funktioniert immer. Digest ist ein älteres Verfahren (MD5) und lässt sich ein- und ausschalten.
- Empfehlung: nur Basic, und nur über HTTPS.
- Wo: neues Backend → Einstellungen → Backend → „Digest-Anmeldung an der REST-API erlauben“, im klassischen Backend Grundeinstellungen → System → Backend. Gilt für alle Shops.
- Voreinstellung: aus bei neuen Installationen. Hat ein vorhandener Shop beim Update oder Umstieg schon einen Benutzer mit API-Schlüssel, bleibt Digest an, sonst ist es aus.
- Digest ausschalten: erst beim Anbieter jedes angebundenen Programms nachfragen, ob es Basic nutzt, dann umstellen und ausschalten. Meldet ein Programm danach den Status 401, Digest wieder einschalten.
- Die Systemprüfung zeigt einen Hinweis, solange Digest an ist.
