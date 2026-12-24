# Kleine Korrekturen

## CHANGELOG: Behoben
- **Neues Backend, Barrierefreiheit** (2026-12-24; neu `admin-app/src/components/namedDialog.ts`, geändert `admin-app/src/plugins/vuetify.ts`, `OrderMailDialog.vue`, `ArticleEsdTab.vue`, `ShellHeader.vue`, `MobileNav.vue`, `ArticlesView.vue`, `BannerView.vue`, `VoucherView.vue`, `EmotionDesignerPage.vue`): Jeder Dialog nennt Screenreadern seinen Titel. Links in Menüs stehen in einem Listeneintrag.
  *New backend: every dialog has an accessible name, links in menus are inside list items.*
- **Neues Backend: Listen fragen beim Blättern nur einmal** (2026-12-24; `admin-app/src/components/ResourceList.vue`): Bisher ging dieselbe Anfrage zweimal an den Server.
  *New backend: changing the page of a list sends one request instead of two.*
- **Cronjobs nach dem angezeigten Namen sortiert** (2026-12-24; neu `engine/Nuevo5/AdminApi/Cronjob/CronjobTitles.php`, geändert `CronjobController.php`, `CronjobRepository.php`, `admin-app/src/features/system-info/`): Die Liste war nach dem gespeicherten, meist englischen Namen sortiert. Auch die Suche und der Export kennen jetzt den angezeigten Namen; die Admin-API liefert ihn als `title`.
  *Cron jobs are sorted, searched and exported by the name shown; the Admin API returns it as `title`.*
- **Neuer Artikel ohne Fehlermeldung vor der ersten Eingabe** (2026-12-24; `ArticleDetailView.vue`, `articleDetail.ts`): „Bitte gib einen Preis ein“ erscheint erst nach dem ersten Speichern.
  *New article: the missing price is only reported after the first attempt to save.*
- **Name des Plugins in der Sprache des Benutzers** (2026-12-24; `ExtensionChecks.php`, `CheckContext.php`, `SystemCheckController.php`, `RolePrivilegeController.php`): in der Systemprüfung bei abgeschalteten Erweiterungen und in den Rechten einer Rolle.
  *System check and role editor show the translated name of a plugin.*
- **Kunden über die API ändern, ohne die Zahlungsart zu senden** (2026-12-24; `engine/Shopware/Components/Api/Resource/Customer.php`): Es gibt keine PHP-Warnungen mehr, und die gespeicherte Voreinstellung der Zahlungsart bleibt erhalten.
  *API: updating a customer without paymentId no longer causes warnings or resets the payment preset.*
- **Storefront: Off-Canvas-Warenkorb** (2026-12-24; `jquery.collapse-cart.js`): Der Versandkostenrechner reagiert auch nach dem Entfernen eines Artikels sofort. Nach einer Änderung bleibt der Fokus im Feld, und Screenreader nennen die neue Gesamtsumme.
  *Off-canvas cart: the shipping calculator works after removing an item, keeps the focus and announces the new total.*
- **Storefront: zweimal geöffnetes Modalfenster** (2026-12-24; `jquery.modal.js`): Es bleibt kein Overlay mehr über der Seite liegen.
  *Opening a modal box twice no longer leaves an overlay.*
- **Demodaten: Platzhalter „aaaa“ in der Fußzeile der Belege entfernt** (2026-12-24; `_sql/demo/latest.sql`).
  *Demo data: placeholder text removed from the footer of documents.*
