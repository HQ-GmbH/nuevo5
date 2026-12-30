# Schlüsseldatei für gespeicherte Kennwörter

## CHANGELOG: Behoben
- **Schlüsseldatei bei fremder Gruppe der `config.php`** (2026-12-30; `engine/Nuevo5/Components/Config/Secret/SecretKeyFile.php`): Gehört die `config.php` einer Gruppe, die der Shop nicht vergeben kann, legt er die Schlüsseldatei mit Leserecht nur für den Besitzer an, wenn das genügt. Bisher brach er ab.
  *If `config.php` belongs to a group the shop cannot assign, the key file is created readable for its owner only, provided that is enough. Before, the shop stopped.*
