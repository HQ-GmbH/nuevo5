# Eingabefilter

## CHANGELOG: Sicherheit und Datenschutz
- **Bibliothek des Eingabefilters aktualisiert** (2026-12-31; geändert `composer.json`, `composer.lock`, `recovery/common/composer.json`, `recovery/common/composer.lock`, `sbom/`, `THIRD-PARTY-NOTICES.md`, `SECURITY.md`, `docs/handbuch/umstieg-von-shopware-5.md`, `docs/handbuch/umstieg-von-shopware-5.en.md`, `tests/Unit/Plugin/Frontend/InputFilter/FilterTest.php`): `voku/anti-xss` 4.1.50 → 4.2.6 (`^4.2.6`, behebt GHSA-r243-p3fg-7gvw), `voku/portable-ascii` 2.1.1 → 3.1.6, `voku/portable-utf8` 6.1.2 → 7.2.5; neu `voku/portable-ascii-mapping-data` 1.0.4 und `voku/portable-utf8-emoji-data` 1.1.1 (Zeichentabellen). Harmlose Texte mit Folgen wie `%3C` bleiben jetzt unverändert. Wenige Passwörter mit Folgen wie `<a…=` liest der Filter anders; diese Kunden setzen ihr Passwort neu.
  *Input filter library updated (security fix); very few passwords with special character sequences have to be reset.*
