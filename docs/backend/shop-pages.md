# Shopseiten und Seitengruppen

Modul `shop-pages` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/shop-pages.md`](../admin-api/shop-pages.md).

Seiten: `/shop-pages` (Baum je Gruppe), `/shop-pages/all` (Liste mit Suche im Inhalt, Filtern und Export), `/shop-pages/new`, `/shop-pages/{id}`, `/shop-pages/groups`, `/shop-pages/groups/new`, `/shop-pages/groups/{id}`. Der Menüeintrag „Shopseiten“ öffnet die neue Seite, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Vergleich mit dem Ext-JS-Modul

- Alle Felder sind vorhanden: Name, Aktiv, Inhalt, Gruppen, Shops, Link und Fenster, Position, Suchmaschinenangaben, Vorlagen und Variablen, Freitextfelder, Übersetzung, Link für eigene Texte. Neu: Vorschau, Suche im Inhalt, Export, Adresse je Shop, Verschieben im Baum, Schutz gegen gleichzeitiges Bearbeiten.
- Seitengruppen lagen an drei Stellen: Anlegen und Löschen bei den Shopseiten, Kürzel und Ersatz in den Grundeinstellungen, die Zuordnung im Formular des Shops. Hier stehen sie auf einer Seite mit den Rechten der Ressource `site`. Nur ein neues Kürzel braucht weiterhin `config` / `update`, weil Vorlagen des Themes es nennen.
- Der Editor lässt HTML und Smarty, das er nicht darstellen kann, unverändert und öffnet den Quelltext. Die Oberfläche sendet den Inhalt nur, wenn ihn jemand geändert hat, und die Admin-API speichert ihn zeichengenau.
- Kürzel von Gruppen, die es nicht mehr gibt, bleiben an der Seite gespeichert, z. B. von einem entfernten Plugin.
- Vorlagen: nur Dateien des Themes (`.tpl`), keine anderen Smarty-Quellen wie `string:`. Links: keine Skripte. Vorhandene Werte bleiben gültig, bis jemand sie ändert.
- Eine Seite kann nicht unter sich selbst stehen; das Ext-JS-Modul prüfte das nicht.
- Das Ereignis `site-save-successfully` des Ext-JS-Moduls gibt es nur dort. Plugins, die darauf reagieren, wirken weiter im klassischen Modul; serverseitig laufen die Ereignisse des Modells `Site` in beiden.

## Menüs

`Shopware\Components\SitePageMenu` baut die Menüs: Eine aktive Gruppe steht in allen Shops. Ersetzt sie eine andere (`mapping_id`), steht sie nur in den zugeordneten Shops (`s_core_shop_pages`) und dort an der Stelle der anderen. Eine Unterseite erscheint nur, wenn ihre übergeordnete Seite in derselben Gruppe steht. Ersetzt eine Gruppe eine inaktive, zeigt der Shop beide nicht; die Oberfläche nennt das. Der Baum kennzeichnet Seiten, die deshalb fehlen, und Verschieben fragt nach, wenn eine Seite dadurch aus einem Menü verschwindet oder in ihren anderen Gruppen zur Hauptseite wird. Die Sitemap enthält nur Seiten zugeordneter Gruppen.

Seiten mit derselben übergeordneten Seite haben eine gemeinsame Reihenfolge über alle Gruppen. Verschieben nummeriert sie neu; die Reihenfolge der anderen untereinander bleibt.

## Seiten mit festen Nummern

Der Shop verlinkt AGB, Versandkosten, Datenschutz und Widerruf über die Nummer der Seite, z. B. `{url controller=custom sCustom=4}` in Textbausteinen des Bestellabschlusses. `Nuevo5\AdminApi\ShopPage\PageLinkUsages` sucht solche Links in Textbausteinen, Shopseiten, Kategorien, Blog, Formularen, E-Mail-Vorlagen, Einkaufswelten samt Übersetzungen, Bannern, Herstellern, Zahlungs- und Versandarten, Einstellungen des Shops und des Themes und deren Übersetzungen, dazu die SEO-URL in Einstellungen für Links (Datenschutzerklärung im Cookie-Hinweis). Löschen und Deaktivieren fragen dann nach und nennen die Stellen (`Usage::EFFECT_BREAKS`). Nicht durchsucht werden Artikelbeschreibungen, Freitextfelder und Vorlagen des Themes.

## Cache und SEO

Die Menüs stehen auf jeder Seite des Shops. Deshalb wird der ganze HTTP-Cache geleert, wenn sich Name, Seitentitel (er steht im Brotkrumenpfad der Unterseiten), Aktiv, Link, Fenster, Gruppen, Shops, Position oder übergeordnete Seite ändern, ebenso beim Verschieben, Löschen, Übersetzen und bei jeder Änderung einer Gruppe. Ändern sich nur Inhalt, Beschreibung, Keywords oder Vorlagen, wird nur die Seite selbst erneuert. Die SEO-URL entsteht beim Speichern in allen aktiven Shops; Seiten mit Link haben keine.
