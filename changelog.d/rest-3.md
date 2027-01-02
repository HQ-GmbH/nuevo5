# Bewertungen, Merkzettel, klassische Mehrfachänderung und Updater

## CHANGELOG: Behoben
- **Bewertung trotz Fehlermeldung gespeichert** (2027-01-02; geändert `engine/Nuevo5/Components/Review/ReviewVerification.php`, `engine/Shopware/Components/DependencyInjection/services.xml`): Nach einer Bewertung über die Erinnerungsmail räumt der Shop abgelaufene Kennungen auf. Scheiterte das, zum Beispiel an einer Sperre in der Datenbank, sah der Kunde einen Serverfehler, obwohl die Bewertung gespeichert war. Der Fehler steht jetzt nur im Protokoll. Benutzte Kennungen entfernt der Shop erst zwei Tage nach ihrem Ablauf; bisher konnte eine in der Stunde vor der Umstellung auf Winterzeit ein zweites Mal gelten.
  *A failed clean-up of expired review tokens is only logged, the saved review no longer ends in a server error. Used tokens are kept for two days after their expiry, so the change to winter time cannot release one too early.*
- **Gescheiterte Bewertung und Sitzung** (2027-01-02; geändert `engine/Shopware/Controllers/Frontend/Detail.php`): Schreibt ein Besucher eine zweite Bewertung zum selben Artikel, ersetzt sie seine erste. Scheiterte das Speichern, merkte sich die Sitzung trotzdem die Nummer der verworfenen Bewertung; der nächste Versuch ließ die erste stehen und konnte im Einzelfall eine fremde löschen. Jetzt gilt wieder die vorige Nummer, außer die neue Bewertung ist schon gespeichert und erst danach scheitert etwas, zum Beispiel ein Plugin.
  *If saving a review fails, the session keeps the id of the previous review instead of that of the discarded one. A review that is already saved when something after it fails keeps its id.*
- **Merkzettel mit ungültigem Cookie** (2027-01-02; geändert `engine/Shopware/Core/sBasket.php`): Enthält der Cookie `sUniqueID` Zeichen, die kein Shop vergibt, oder mehr als 70, konnte der Merkzettel leer bleiben. Der Besucher bekommt beim nächsten Merken eine neue Kennung. Cookies aus Shopware 5 gelten weiter.
  *A wish list cookie with characters no shop has written is replaced, so that the wish list works again. Cookies of Shopware 5 stay valid.*
- **Emojis in der klassischen Mehrfachänderung** (2027-01-02; geändert `engine/Shopware/Controllers/Backend/ArticleList.php`, `engine/Shopware/Components/MultiEdit/Resource/Product/BatchProcess.php`, `snippets/backend/article_list/main.ini`): Ein Emoji beim Anhängen, Voranstellen oder Entfernen führte zu einem Fehler der Datenbank, nachdem Warteschlange und Sicherung schon angelegt waren; beim Setzen wurde daraus ein `?`. Jetzt erscheint vorher eine verständliche Meldung, und nichts wird geändert.
  *The mass change of the classic backend refuses emojis with a clear message before anything is changed.*
- **Updater erkennt eine andere Konfigurationsdatei** (2027-01-02; geändert `recovery/update/src/Utils.php`): Gibt es eine `config_production.php` oder die `config_<umgebung>.php` zur eingestellten Umgebung, hält der Updater vor dem ersten Schritt an und nennt die Datei. Bisher konnten die Migrationen in einer anderen Datenbank laufen als der des Shops, oder das Update brach auf der Konsole danach ab. Eine leere Zeitzone in der `config.php` meldet er verständlich statt mit „Unknown time zone ""“.
  *The updater stops before the first step if the shop or the last step of the update would read another configuration file than `config.php`, and explains an empty time zone.*

## HANDBUCH: Betreiberinnen und Betreiber
### Updates aus dem Backend
- Seit 02.01.2027 prüft der Updater das mit der `config_production.php` selbst: Gibt es sie, hält er vor dem ersten Schritt an („The updater reads only config.php …“). Dasselbe gilt für die `config_<umgebung>.php`, wenn `SHOPWARE_ENV` für den Updater gesetzt ist oder du ihn mit `--env=<umgebung>` startest. Eine andere `config_<umgebung>.php` erkennt er nicht, weil sie auch ein Überbleibsel sein kann; verschiebe sie vor dem Update selbst.
- „The time zone in config.php … is empty“: Trage unter `phpsettings` bei `date.timezone` eine Zeitzone ein, zum Beispiel `Europe/Berlin`, oder lösche die Zeile. Dann gilt `Europe/Berlin`.

### Klassische Mehrfachänderung: Emojis
- „Artikel > Übersicht > Mehrfachänderung“ im klassischen Backend nimmt keine Emojis an. Es erscheint eine Meldung, und nichts wird geändert. Andere Zeichen wie „€“ oder „✓“ gehen.

## HANDBUCH: Entwicklung und Betrieb
### Konfigurationsdatei im Updater
- `Utils::getOverridingConfig()` nennt eine `config_<umgebung>.php`, die sicher statt der `config.php` gelesen wird: die der Umgebung des Updaters (`--env`, `SHOPWARE_ENV`) und immer `config_production.php`, weil der Kernel am Ende mit `production` startet. `Utils::getConnection()` hält dann an, auf der Konsole und im Browser. Die Datei wird dafür nicht ausgeführt.

### Kennungen in Cookies und Bewertungslinks
- Merkzettel: `sBasket::getNoteCookie()` ist die eine Stelle in `sBasket`, die den Cookie `sUniqueID` liest. Die Anmeldung (`sAdmin`) sucht mit dem Cookie, wie er ist, nach vorhandenen Einträgen und übernimmt sie in das Kundenkonto. Gültig sind 1 bis 70 Zeichen aus `A–Z a–z 0–9 + / = _ . , -`. Plugins, die den Cookie selbst setzen, halten sich daran; sonst vergibt der Shop beim nächsten Merken eine neue Kennung.
- Bewertungen: `s_nuevo5_review_token_used.expires_at` enthält Ortszeit und dient nur dem Aufräumen. Ob eine Kennung abgelaufen ist, entscheidet der Zeitstempel in der Kennung. Gelöscht wird erst zwei Tage nach dem Ablauf, damit weder die Umstellung auf Winterzeit noch eine geänderte Zeitzone eine benutzte Kennung freigibt.
