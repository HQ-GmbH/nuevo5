# Release-Checkliste: Lizenzen und Nachweise

Jedes Release dieses Projekts bekommt einen Nachweis über die enthaltene Software (Audit-Trail). Die Punkte gelten zusätzlich zu den übrigen Release-Schritten.

> Keine Rechtsberatung. Offene Rechtsfragen stehen in `THIRD-PARTY-NOTICES.md`, Abschnitt 3.

## 1. Vor dem Release

- [ ] `php .github/scripts/sbom.php check` ist grün (läuft auch in der CI): Alle Laufzeit-Abhängigkeiten haben eine erlaubte Lizenz laut [`.github/license-policy.json`](../.github/license-policy.json), und `sbom/` passt zu `composer.lock`.
- [ ] Ausnahmen in `.github/license-policy.json` sind noch gültig und begründet (derzeit keine).
- [ ] `bash .github/scripts/check-third-party-notices.sh` ist grün: Jede eingebettete Bibliothek steht in `THIRD-PARTY-NOTICES.md`.
- [ ] `composer.json`: `"license": "AGPL-3.0-only"`, kein `repositories`-Eintrag auf private Server, Shopware-Store oder lokale Archive, keine kommerziellen Pakete der shopware AG.
- [ ] `CHANGELOG.md` ist vollständig (Änderungsvermerk nach AGPLv3 § 5 a).
- [ ] Ab dem ersten Release mit Vue-Komponenten (Backend, Storefront): `npm audit` ohne offene Befunde der Schwere hoch/kritisch; Lizenzen der npm-Laufzeitpakete laut Lizenz-Richtlinie geprüft und in SBOM und `THIRD-PARTY-LICENSES.txt` enthalten (Werkzeug dafür wird mit Phase C ergänzt).

## 2. Release-Archiv bauen

- [ ] Ab dem ersten Release mit Vue-Komponenten: Frontend-Dateien mit der festgelegten Node-LTS-Version bauen (`npm ci`, dann Build). Die gebauten Dateien kommen ins Archiv; Quellen und Build-Skripte liegen im Repository, damit jede und jeder sie nachbauen kann (AGPLv3).
- [ ] `composer install --no-dev` ausführen. `build/composer-post-install-cmd.sh` entfernt nur Test- und Doku-Ordner von Google-Paketen; Lizenzdateien in `vendor/` dürfen nicht gelöscht werden.
- [ ] `php .github/scripts/sbom.php notices THIRD-PARTY-LICENSES.txt` erzeugen. Das Skript bricht ab, wenn einem Paket in `vendor/` die Lizenzdatei fehlt, außer bei den in `packagesWithoutLicenseFile` dokumentierten Paketen.
- [ ] Das Archiv enthält `license.txt`, `README.md`, `CHANGELOG.md`, `THIRD-PARTY-NOTICES.md` (siehe `.gitattributes`), `THIRD-PARTY-LICENSES.txt`, die Lizenzdateien unter `engine/Library/*/` und `vendor/*/*/`.

## 3. Nachweise am Release ablegen

Als Anhang des GitHub-Releases:

- [ ] `sbom/composer.cdx.json` (CycloneDX 1.5, Stand des Releases)
- [ ] `THIRD-PARTY-LICENSES.txt` (gebündelte Lizenztexte aller Laufzeit-Pakete)
- [ ] Prüfsumme (SHA-256) des Archivs in der Release-Beschreibung

## 4. Nach dem Release

- [ ] Quellcode zum Release ist öffentlich abrufbar (AGPLv3 § 13; Link im Dialog „Über …“).
