# Sicherheitsprüfung vor der Beta

## CHANGELOG: Sicherheit und Datenschutz
- **Bekannte Schwachstellen in Bibliotheken halten den Bau eines Pakets auf** (2027-01-01; neu `.github/scripts/dependency-audit.php`, `.github/audit-exceptions.json`, `build/update/AuditEvidence.php`; geändert `build/update/package.sh`, `build/update/update.php`, `.github/workflows/ci.yml`, `.github/workflows/dependency-audit.yml`; entfernt `.github/scripts/dependency-audit.sh`): Vor Beta, Release Candidate und Release prüft ein Skript alle Sperrdateien von Composer und npm. Ohne bestandene Prüfung entsteht kein Paket und keine Unterschrift, auch wenn der Prüfdienst nicht antwortet. Ausnahmen brauchen Grund, Entscheidung und Enddatum. Pull Requests bekommen nur einen Bericht. Regeln: `SECURITY.md`, Abschnitt 7.2.
  *Known vulnerabilities in libraries stop the build and the signature of a package, pull requests only get a report.*
- **Downloads und Webhooks: genauere Regeln für Ziele** (2027-01-01; `engine/Nuevo5/Components/Http/PublicAddress.php`, `PublicDownload.php`, `engine/Nuevo5/AdminApi/Webhook/WebhookTarget.php`): Bei IPv6 gelten nur noch die im Internet vergebenen Bereiche als öffentlich. Downloads aus Adressen gehen nur noch über Port 80, 443 oder über 1023; Ausnahmen für eigene Server bleiben möglich (`internal_hosts` unter `nuevo5_api_files` in der `config.php`).
  *Only assigned IPv6 ranges count as public; downloads use port 80, 443 or above 1023.*
- **ZIP-Dateien: einheitliche Prüfung, kein halber Stand** (2027-01-01; `engine/Nuevo5/PluginMigration/Archive/SafeZipExtractor.php`, `engine/Nuevo5/Components/Filesystem/ZipEntries.php`, neu `DirectorySwap.php`, `engine/Nuevo5/AdminApi/Plugin/PluginDirectories.php`, `engine/Shopware/Bundle/PluginInstallerBundle/Service/PluginExtractor.php`, `LegacyPluginExtractor.php`, `engine/Shopware/Controllers/Backend/Emotion.php`): Plugins aus dem klassischen Plugin-Manager durchlaufen dieselben Prüfungen und Grenzen wie alle anderen Uploads. Das alte Verzeichnis bleibt, bis das neue vollständig ist. Beschädigte Dateien werden erkannt, nach einem Fehler bleibt nichts liegen, auch nicht beim Import von Einkaufswelten.
  *All ZIP uploads share the same checks; an error leaves no partial files behind.*
- **Eigene SQL-Filter im klassischen Backend werden vor dem Speichern geprüft** (2027-01-01; `engine/Shopware/Controllers/Backend/ProductFeed.php`, `Config.php`): Der eigene Filter eines Produktexports und die Grundeinstellung „Erweitere SQL-Abfrage“ der Versandkosten durchlaufen dieselbe Prüfung wie im neuen Backend. Gespeicherte Werte bleiben, bis sie geändert werden oder der Export aktiviert wird.
  *The classic backend checks own SQL for product exports and shipping costs like the new backend.*

## CHANGELOG: Behoben
- **Neues Backend bleibt nach einer Passwortbestätigung im klassischen Backend angemeldet** (2027-01-01; `engine/Nuevo5/AdminApi/Security/BackendSessionManager.php`, `engine/Nuevo5/AdminApi/Controller/AuthController.php`, `ProfileController.php`, `engine/Shopware/Controllers/Backend/Login.php`): Jede erfolgreiche Passworteingabe erneuert die Sitzung; beide Backends erhalten jetzt immer das passende Cookie.
  *Confirming the password in the classic backend no longer signs out of the new one.*
- **Zahlungen: gleichzeitige Rückmeldungen nacheinander** (2027-01-01; `engine/Shopware/Controllers/Frontend/Payment.php`): Kommen die Rückkehr des Kunden und die Meldung des Zahlungsanbieters im selben Moment an, wartet die zweite Anfrage und findet die Bestellung der ersten.
  *Simultaneous payment notifications for one transaction are processed one after the other.*
- **Webhooks: ein verspätetes Ergebnis ersetzt nicht mehr das des nächsten Versuchs** (2027-01-01; `engine/Nuevo5/AdminApi/Webhook/WebhookDeliveries.php`).
  *Webhooks: a late result no longer replaces the one of the next attempt.*

## HANDBUCH: Entwicklung und Betrieb
### CI-Workflow
- Bekannte Schwachstellen in Abhängigkeiten (seit 01.01.2027, ersetzt `dependency-audit.sh`): `php .github/scripts/dependency-audit.php` prüft alle Sperrdateien. Der CI-Job „Abhängigkeiten (Bericht)“ berichtet nur, der wöchentliche Workflow „Abhängigkeiten prüfen“ und `build/update/package.sh` enden mit einem Fehler. Regeln, Ausnahmen und Nachweis: [`SECURITY.md`](../../SECURITY.md), Abschnitt 7.2.
