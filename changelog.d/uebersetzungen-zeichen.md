# Übersetzungen

## CHANGELOG: Behoben
- **Emojis in Übersetzungen** (2026-12-22; `engine/Shopware/Components/Translation.php`): Das klassische Backend und die REST-API entfernen Zeichen wie Emojis, die die Tabelle nicht speichern kann. Bisher konnten dadurch Übersetzungen verloren gehen.
  *The classic backend and the REST API remove characters such as emojis that the table cannot store; before, translations could get lost.*
