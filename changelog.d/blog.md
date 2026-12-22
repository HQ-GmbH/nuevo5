# Blog

## CHANGELOG: Hinzugefügt
- **Blog im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Blog/`, `engine/Nuevo5/AdminApi/Controller/BlogArticleController.php`, `BlogCommentController.php`, `admin-app/src/features/blog/`; geändert `engine/Shopware/Components/DependencyInjection/admin-api/blog.xml`, `engine/Nuevo5/AdminApi/Usage/LinkSearch.php`, `engine/Shopware/Models/Blog/Comment.php` (nur PHPDoc)): Blogartikel mit Kategoriebaum, Filtern, Vorschau, Bildern mit Vorschaubild, Tags, Artikeln, Suchmaschinenvorschau, Übersetzungen und Freitextfeldern; Kopieren, mehrere löschen, Export. Kommentare aller Artikel auf einer Seite freigeben, ausblenden, zuordnen und löschen. Kommentare zeigt nur das Recht `comments`.
  *New backend: blog articles with category tree, filters, preview, pictures, tags, products, search engine preview, translations and free text fields; copies, deleting several, export. Comments of all articles on one page. Reading comments needs the privilege `comments`.*

## CHANGELOG: Behoben
- **Blogseiten nach Änderungen** (2026-12-22; `engine/Nuevo5/AdminApi/Cache/SeoUrls.php`, `engine/Nuevo5/AdminApi/Translation/CoreTranslationTypes.php`, `engine/Nuevo5/AdminApi/Controller/BackendUserController.php`): Änderungen im neuen Backend erneuern auch die Blogkategorien darüber und Einkaufswelten mit Blog-Element. Alte Adressen eines verschobenen Artikels leiten auf die neue weiter.
  *Blog pages after changes: the new backend also renews the blog categories above and shopping worlds with a blog element; former addresses of a moved article redirect to the new one.*

- **Enterprise Suche und das neue Backend** (2026-12-22; `custom/project/HQGmbHEnterpriseSearch/Bundle/ESIndexingBundle/ORMBacklogSubscriber.php`): Änderungen an Blogartikeln, Kategorien, Herstellern, Einkaufswelten und Shopseiten über die Admin-API oder die Konsole kommen in den Suchindex. Bisher merkte das Plugin sie nur im klassischen Backend vor.
  *Enterprise search: changes of blog articles, categories, manufacturers, shopping worlds and shop pages through the Admin API or the console reach the search index.*

## FEATURELISTE: Backend
| Blog im neuen Backend: Artikel mit Vorschau, Bildern, Tags, Übersetzungen, Kopieren und Export, Kommentare aller Artikel freigeben | in Arbeit | Betreiber | 2026-12-22 | [Blog](docs/handbuch/STICHPUNKTE.md#backend-blog) |

## HANDBUCH: Betreiberinnen und Betreiber
### Blog im neuen Backend
<a id="backend-blog"></a>
- Was: Artikel für Magazin, Ratgeber oder Neuigkeiten und die Kommentare der Besucher.
- Wo: Menüeintrag „Blog“ im neuen Backend; das klassische Modul öffnet der Link in der Kopfzeile.
- Voraussetzung: mindestens eine Blogkategorie. Lege sie unter „Kategorien“ an und schalte „Blog“ ein.
- Neuer Artikel: Er ist zuerst inaktiv. Schalte „Aktiv“ ein, wenn er fertig ist.
- Planen: Liegt das Anzeigedatum in der Zukunft, erscheint der Artikel ab dann von selbst. Seine lesbare Adresse entsteht mit dem nächsten Lauf der SEO-URLs danach.
- Vorschaubild: das Bild für Listen, Einkaufswelten und geteilte Links. Es gibt immer genau eines.
- Verschieben: In eine andere Kategorie wechselst du im Artikel. Die alte Adresse leitet auf die neue weiter.
- Kopieren: nimmt Bilder, Tags, Artikel, Freitextfelder und Übersetzungen mit, aber keine Kommentare.
- Kommentare: Neue Kommentare sind unsichtbar, bis du sie freigibst. „Kommentare“ zeigt sie für alle Artikel. Die Suche findet auch E-Mail-Adressen, zum Beispiel wenn jemand die Löschung seiner Daten verlangt.
- Export der Kommentare: ohne E-Mail-Adressen, mit Rückfrage wegen der Namen.
- Emojis: in der Beschreibung möglich, in Titel, Kurzbeschreibung und Tags nicht.
- Rechte: Ressource `blog` mit `read`, `create`, `update`, `delete` und `comments`. Ohne `comments` sieht eine Rolle nur die Zahl der offenen Kommentare.
