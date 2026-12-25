# Backend-Sitzungen aufräumen

## CHANGELOG: Behoben
- **Abgelaufene Backend-Sitzungen werden entfernt** (2026-12-25; neu `_sql/migrations/3237-expired-backend-sessions.php`; geändert `engine/Shopware/Configs/Default.php`, `engine/Shopware/Commands/SessionCleanupCommand.php`): Auf Servern mit `session.gc_probability = 0` blieben sie für immer in der Datenbank. Jetzt räumt der Shop wie in der Storefront selbst auf, einstellbar unter `backendsession` in der `config.php`. Das Update entfernt die alten Einträge, `sw:session:cleanup` räumt auch das Backend auf.
  *Expired backend sessions stayed in the database forever on servers with `session.gc_probability = 0`. The shop removes them itself now, like in the storefront; the options are in `backendsession`. The update removes the old ones, and `sw:session:cleanup` covers the backend too.*
