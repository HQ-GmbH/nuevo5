# Unbekannte Adressen

## CHANGELOG: Behoben
- **Unbekannte Unterseiten antworten wieder mit 404** (2026-12-22; `engine/Library/Enlight/Controller/Action.php`): Adressen mit einer unbekannten Aktion, etwa unter `/blog/` oder `/media/`, endeten mit Status 503 und einem Eintrag im Fehlerprotokoll.
  *Addresses with an unknown action answer 404 again instead of 503.*
