# Blog

Modul `blog` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/blog.md`](../admin-api/blog.md).

Seiten: `/blog` (Kategorien und Liste), `/blog/new`, `/blog/{id}`, `/blog/comments` (Kommentare aller Artikel). Der Menüeintrag „Blog“ öffnet die neue Seite, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Vergleich mit dem Ext-JS-Modul

- Alle Felder sind vorhanden: Titel, Autor, Aktiv, Shops, Kurzbeschreibung, Beschreibung, Vorlage, Anzeigedatum und -zeit, Kategorie, Tags, Bilder mit Vorschaubild, Artikel, Suchmaschinenangaben, Freitextfelder, Übersetzung. Neu: Vorschau, Reihenfolge der Bilder, Adresse je Shop, Filter, Export, Kommentare aller Artikel auf einer Seite, Schutz gegen gleichzeitiges Bearbeiten.
- Die Suche bleibt in der gewählten Kategorie und bei den Kommentaren im gewählten Artikel.
- Ein neuer Artikel ist inaktiv, bis jemand ihn freigibt.
- Die Kopie nimmt Übersetzungen und Freitextfelder mit; sie ist inaktiv und hat keine Kommentare. Der übersetzte Titel fehlt, weil er den neuen verdecken würde.
- Der Server prüft Pflichtfelder, Kategorie, Bilder und Artikel. Tags verlieren Leerzeichen am Rand und Wiederholungen.
- Kommentare braucht das Recht `comments` auch zum Lesen; Rollen mit `read` sehen nur ihre Zahl. Die E-Mail-Adresse zeigt nur der einzelne Kommentar.
- Anlegen braucht `create`, Ändern `update`.

## Vorschaubild

Listen, Einkaufswelten und soziale Netzwerke zeigen ein Bild je Artikel. `BlogInput::preview()` legt es fest: das gewählte, sonst das bisherige, sonst das erste. Jedes Speichern stellt sicher, dass genau eine Zeile in `s_blog_media` markiert ist, auch bei alten Artikeln mit keinem oder mehreren markierten Bildern. Ein Bild, dessen Datei in der Medienverwaltung fehlt, zählt dabei nicht.

## Cache und SEO

- `Nuevo5\AdminApi\Blog\BlogPages::refresh()` erneuert die Kategorie mit ihren Artikeln, die Blogkategorien darüber (sie listen die Artikel aller Unterkategorien) und Einkaufswelten mit einem Blog-Element oder Kategorie-Teaser. Das gilt nach dem Speichern, Kopieren, Löschen, Übersetzen, für Kommentare und wenn ein Autor gelöscht wird. Beim Verschieben betrifft es die alte und die neue Kategorie.
- Die technische Adresse eines Blogartikels enthält die Kategorie. Nach dem Verschieben zeigen die bisherigen SEO-URLs auf die neue Adresse und leiten weiter (`SeoUrls::write()`); sonst wäre derselbe Artikel unter zwei Adressen erreichbar.
- Geplante Artikel (Anzeigedatum in der Zukunft) bekommen ihre SEO-URL erst mit dem nächsten Lauf der SEO-URLs nach diesem Zeitpunkt, wie im Ext-JS-Modul. Bis dahin funktioniert ab dem Anzeigedatum die technische Adresse. Listen laufen im HTTP-Cache zum nächsten Anzeigedatum ihrer Artikel ab (`BlogListingDate`); Einkaufswelten zeigen den Artikel spätestens, wenn ihre Laufzeit abgelaufen ist.

## Wann der Shop einen Artikel zeigt

`Nuevo5\Components\Blog\BlogVisibility` legt die Bedingungen an einer Stelle fest: Artikel aktiv, für den Shop freigegeben und nicht durch die Übersetzung des Shops abgeschaltet, Anzeigedatum erreicht, aktive Blogkategorie unterhalb der Hauptkategorie des Shops, die für Shop und Kundengruppe freigegeben ist. Danach richten sich Liste mit RSS und Atom, Detailseite, Kommentare, Blog-Element und Kategorie-Teaser der Einkaufswelten, beide Sitemaps, die Blogtreffer der Enterprise Suche und das Aufwärmen des Caches. Eigene Abfragen auf `s_blog` ergänzen die Bedingungen mit `BlogVisibility::restrict()`.

Sagt die Übersetzung eines Sprachshops nichts zu „aktiv“, gilt die des Shops, auf den er zurückfällt. Das Model-Repository (`getListQueryBuilder()`, `getFilterQueryBuilder()`) lässt abgeschaltete Artikel weg, sobald es eine Shop-ID bekommt; damit stimmen auch Seitenzahl und Filter der Übersicht.

Erfüllt ein Artikel sie nicht, antwortet die Detailseite wie bei einer unbekannten Seite (früher: Weiterleitung auf die Startseite bei gesperrter Kategorie). Gibt es den Artikel, trägt die Antwort `no-store`: Der HTTP-Cache speichert sie nicht, damit der Artikel ab dem Anzeigedatum oder nach der Freigabe sofort erreichbar ist.

## Blogartikel auf der Artikelseite

Die Artikelseite im Shop kann die Blogartikel zeigen, denen der Artikel zugeordnet ist. Der Kern speichert diese Zuordnung in `s_blog_assigned_articles` und zeigte sie bisher nur am Blogartikel.

- Einstellungen im Formular `Blog`, je Shop: `nuevo5ProductBlogActive` (Vorgabe aus), `nuevo5ProductBlogLimit` (1 bis 12, Vorgabe 3), `nuevo5ProductBlogSorting` (`newest`, `oldest`, `popular`). Ausgeschaltet fragt die Artikelseite die Datenbank dafür nicht ab.
- Pflege: am Blogartikel unter „Artikel“ oder in der Karte „Blogartikel“ der Artikelseite im neuen Backend. Beide Seiten schreiben dieselbe Zuordnung über das Model `Blog`. Die Rechte sind die des Blogs.
- `Nuevo5\Components\Blog\ProductBlogArticles` wählt die Artikel aus: aktiv, Anzeigedatum erreicht, für diesen Shop, in einer Blogkategorie dieses Shops, die samt den Kategorien darüber aktiv und für Shop und Kundengruppe freigegeben ist; eine Übersetzung kann den Artikel für ihre Sprache ausblenden. Die Zahl der Abfragen hängt nicht von der Zahl der Artikel ab.
- Ausgabe: `$nuevo5BlogArticles` in `frontend/detail/blog_articles.tpl`, Block `frontend_detail_index_blog_articles` in `frontend/detail/content.tpl`. Die Antwort beim Wechsel der Variante lässt sie weg, der Bereich bleibt dabei stehen.
- HTTP-Cache: Die Seite trägt die Kennungen der Kategorien aller zugeordneten Blogartikel, auch der gerade unsichtbaren. Was Blogseiten erneuert, erneuert damit auch sie. Neu zugeordnete Artikel erneuert das Speichern einzeln, auch im klassischen Modul (`HttpCache/Bootstrap.php`). Nach dem Verschieben eines Blogartikels werden auch die Seiten mit der bisherigen Kategorie erneuert.
- Geplante Blogartikel: `ProductBlogDate` begrenzt die Laufzeit der Seite im Cache auf das nächste Anzeigedatum. `DynamicCacheTimeService` nimmt dafür den frühesten Zeitpunkt aller Quellen statt des ersten.
- „Meistgelesene zuerst“ gilt mit dem Stand, als die Seite in den Cache kam; Aufrufe allein erneuern sie nicht.
- Eigene Themes, die `frontend/detail/content.tpl` ganz ersetzen, müssen den neuen Block übernehmen.

## Ereignisse

Jedes Speichern löst `preUpdate` und `postUpdate` des Models `Shopware\Models\Blog\Blog` aus, auch wenn sich nur Tags, Bilder, Artikel oder Freitextfelder ändern. So war es im Ext-JS-Modul, und Plugins verlassen sich darauf, zum Beispiel die Enterprise Suche mit ihrem Index der Blogartikel.

## Zeichen

Die Tabellen haben den Zeichensatz `utf8` ohne Emojis. In der Beschreibung werden sie zu HTML-Entitäten, in allen anderen Feldern meldet die Admin-API `characters`.

## Links auf Blogartikel

`BlogLinkUsages` sucht Links auf den Artikel in denselben Texten und Einstellungen wie bei Shopseiten ([`shop-pages.md`](./shop-pages.md)). Löschen fragt dann nach und nennt die Stellen. Nicht durchsucht werden Artikelbeschreibungen, Freitextfelder und Vorlagen des Themes.
