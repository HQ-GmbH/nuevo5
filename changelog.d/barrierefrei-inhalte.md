# Barrierefreiheit: Inhalte und Navigation der Storefront

## CHANGELOG: Behoben
- **Barrierefreiheit der Storefront, dritter Teil: Inhalte und Navigation (R5)** (2026-12-25; neu `themes/Frontend/Responsive/frontend/_public/src/js/jquery.accessibility-content.js`, `src/less/_modules/accessibility-content.less`, `_sql/migrations/3238-content-accessibility-snippets.php`; geändert die jQuery-Plugins für Slider, Bildergalerie, Einkaufswelten, Reiter, aufklappbare Bereiche, Cookie-Einstellungen und Vergleich, die Vorlagen in `themes/Frontend/Bare` und das Plugin `AdvancedMenu`): Bildergalerie mit Zoom, Slider, Videos, erweitertes Menü, Vergleich und Cookie-Einstellungen lassen sich mit der Tastatur bedienen und nennen Screenreadern Namen und Zustand. Automatische Bewegung lässt sich anhalten und startet nicht, wenn im System weniger Bewegung eingestellt ist. Im erweiterten Menü brach die Eingabetaste den Aufruf einer Kategorie ab, im Vergleich und in den Cookie-Einstellungen waren Auswahl und Schaltflächen nur mit der Maus erreichbar.
  *Storefront accessibility, part three: image gallery with zoom, sliders, videos, mega menu, comparison and cookie settings work with the keyboard and expose names and states to screen readers. Automatic movement can be stopped and respects the reduced motion setting. In the mega menu, Enter no longer fails to open a category.*
- **Hinweis auf Banner ohne Titel** (2026-12-25; `admin-app/src/features/emotion-elements-catalog/BannerForm.vue`): Das Formular des Banner-Elements weist darauf hin, wenn der Alternativtext fehlt. Der Shop gibt ohne Titel nicht mehr den Dateinamen als Alternativtext aus.
  *The banner element of the shopping worlds points out a missing alternative text; the shop no longer uses the file name instead.*

## FEATURELISTE: Themes und Frontend
| Barrierefreiheit der Storefront, dritter Teil (R5): Bildergalerie, Slider mit Anhalten, Einkaufswelten, erweitertes Menü, Vergleich, Cookie-Einstellungen und Blog per Tastatur und mit Namen für Screenreader; nicht abschaltbar | in Arbeit | Betreiber, Theme- und Plugin-Anbieter | 2026-12-25 | [Barrierefreiheit der Storefront](docs/handbuch/STICHPUNKTE.md#barrierefreiheit-der-storefront) |

## HANDBUCH: Betreiberinnen und Betreiber
### Barrierefreiheit der Storefront
- Seit 25.12.2026 für Inhalte und Navigation:
  - Slider, die sich von selbst bewegen, haben oben rechts eine Schaltfläche zum Anhalten. Wer im Betriebssystem weniger Bewegung eingestellt hat, sieht sie stehend; auch Videos starten dann nicht von selbst.
  - Bildergalerie: Auf der Produktseite erscheint beim Tabben „Bild vergrößern“. In der Galerie wechseln die Pfeiltasten das Bild, in einem vergrößerten Bild verschieben sie den Ausschnitt; Escape schließt.
  - Erweitertes Menü: Die Eingabetaste öffnet die Kategorie. Beim Tabben erscheint neben jeder Kategorie mit Untermenü eine Schaltfläche, die es öffnet.
  - Vergleich, Cookie-Einstellungen, Reiter und aufklappbare Bereiche im Fußbereich sind mit der Tastatur bedienbar.
- Was du selbst eintragen musst:
  - Banner: Der Titel ist der Alternativtext und der Name des Links. Fehlt er, zeigt das Formular in den Einkaufswelten einen Hinweis. Nur reine Schmuckbilder ohne Link dürfen ohne Titel bleiben.
  - Banner-Slider: Alternativtext je Bild; die Liste zeigt „ohne Alternativtext“. Produktbilder: Beschreibung im Artikel, auch dort steht ein Hinweis.
  - Videos: Das Video-Element kann keine Untertitel einbinden. Biete gesprochene Inhalte zusätzlich als Text an.
  - iFrame: Der Shop nennt den Inhalt nur „Eingebetteter Inhalt“, ein eigener Name ist nicht möglich. Die eingebettete Seite muss selbst bedienbar sein.
- Texte anpassen: Textbausteine im Namespace `frontend/index/accessibility`.

## HANDBUCH: Plugin-Anbieter
### Barrierefreiheit: Änderungen für Themes und Plugins
- Seit 25.12.2026 (R5, Inhalte): Blöcke, Klassen, Namen und Optionen der jQuery-Plugins und ihre Ereignisse sind unverändert. Neu sind Attribute und Hilfsfunktionen in `jquery.accessibility-content.js`:
  - `$.a11y.button($el, name)` macht ein Element zur Schaltfläche (Rolle, Tabulator, Eingabetaste, Leertaste), `$.a11y.removeButton($el)` nimmt es zurück.
  - `$.a11y.pauseControl($el, { start, stop })` ergänzt die Schaltfläche zum Anhalten, `$.a11y.prefersReducedMotion()` fragt die Einstellung ab.
  - `$.a11y.format(key, values, fallback)` setzt Werte in einen Text aus `window.a11ySnippets` ein.
- Eigene Vorlagen: Der Inhaltsbereich `div#content` in `frontend/index/index.tpl` hat jetzt `role="main"`; ein eigenes `<main>` darin entfernen. Navigationen haben ein `aria-label`. Überschriften aus `<div>` tragen `role="heading" aria-level="2"`.
- Vergleich in der Top-Bar: Text und Anzahl stehen in `button.entry--compare-toggle`. Eigene Styles für den Text darin prüfen.
- Sitemap: Einträge sind `li.sitemap--navigation-entry` statt einzelner `ul` mit dieser Klasse; Unterebenen stehen wie bisher in `ul.sitemap--navigation-entry-inner`.
- Trigger von `swCollapsePanel` mit einem Link `href="#"` darin: Der Link trägt `role="button"` und `aria-expanded`, sonst der Trigger selbst.
- Blog-Kommentar: sichtbare Beschriftungen statt Platzhaltern, Fehlertexte am Feld. Das Auswahlfeld der Bewertung steht in einem eigenen `div.select-field` innerhalb von `.blog--comments-voting`.
- `$.modal.open(…, { label: '…' })` gibt Fenstern ohne Titel einen Namen.

## HANDBUCH: Entwicklung und Betrieb
### Barrierefreiheitstest der Storefront
- Seit 25.12.2026 zusätzlich mit axe-core: Blogartikel, Sitemap, Produktseite (mobil), geöffnete Bildergalerie, Cookie-Einstellungen und Vergleich; per Tastatur Hauptbereich und Navigationen, Anhalten der Slider, weniger Bewegung, Bildergalerie, Cookie-Einstellungen, Vergleich, aufklappbarer Fußbereich. Neue Variablen `A11Y_GALLERY_ID` und `A11Y_BLOG_ID` (beide freiwillig).
