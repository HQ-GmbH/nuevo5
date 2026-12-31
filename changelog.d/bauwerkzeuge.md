# Bauwerkzeuge

## CHANGELOG: Geändert
- **Bau- und Testwerkzeuge des Themes „Responsive“ aktualisiert** (2026-12-31; `themes/Frontend/Responsive/package.json`, `package-lock.json`, `SECURITY.md`): `glob` 15.0.20, `minimatch` 11.0.31 und `ws` 8.23.4 beheben gemeldete Schwachstellen. Die Pakete gehören nicht zum Shop; die gebauten Dateien sind unverändert.
  *Build and test tools of the theme "Responsive" updated; the packages are not part of the shop.*

## CHANGELOG: Behoben
- **Paketbau aus einem nicht lesbaren Ordner** (2026-12-31; `build/update/package.sh`): Der Bau brach ab, wenn der Benutzer den Ordner nicht lesen durfte, aus dem er gestartet wurde.
  *Building the package no longer fails when started from a directory the user cannot read.*
