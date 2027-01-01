# Newsletter: Artikel und Gutscheine

## CHANGELOG: Hinzugefügt
- **Newsletter: Artikel und Gutscheine im neuen Backend** (2027-01-01; neu `engine/Nuevo5/AdminApi/Newsletter/NewsletterElements.php`, `engine/Nuevo5/AdminApi/Newsletter/NewsletterElementInput.php`, `admin-app/src/features/newsletters/NewsletterElements.vue`, `admin-app/src/features/newsletters/ArticlesDialog.vue`, `admin-app/src/features/newsletters/VoucherDialog.vue`; geändert `engine/Nuevo5/AdminApi/Newsletter/NewsletterWriter.php`, `engine/Nuevo5/AdminApi/Newsletter/NewsletterPreview.php`, `engine/Shopware/Controllers/Backend/Newsletter.php`): Artikel (gewählt, zufällig, neu, beliebt) und ein Gutschein mit eigenem Code je Empfänger lassen sich einfügen, bearbeiten, verschieben und entfernen, mit Vorschau. Die Freigabe prüft Gültigkeit und Zahl der freien Codes. Vorhandene Newsletter bleiben unverändert, solange niemand sie ändert.
  *Newsletters: articles and a voucher with an own code for every recipient can be inserted, edited, moved and removed in the new backend, with preview; the release checks validity and free codes. Existing newsletters stay as they are.*

## CHANGELOG: Behoben
- **Newsletter: andere Inhalte bleiben beim Speichern im klassischen Modul** (2027-01-01; geändert `engine/Shopware/Controllers/Backend/NewsletterManager.php`, `engine/Shopware/Core/sMarketing.php`, `themes/Frontend/Bare/newsletter/alt/index.tpl`): Der klassische Editor ändert nur noch den Textblock und überschreibt nicht mehr den letzten Inhalt. Artikel, die es nicht mehr gibt, lassen im Newsletter kein leeres Feld mit dem Preis 0 mehr zurück. In der Textfassung werden auch Platzhalter in Überschriften ersetzt, und Artikel haben einen vollständigen Link.
  *Newsletters: saving in the classic module no longer overwrites other contents; articles that no longer exist leave no empty box. The text version replaces placeholders in headings and has complete links to articles.*

## FEATURELISTE: Backend
| Newsletter: Artikel und Gutscheine einfügen, sortieren und in der Vorschau ansehen | umgesetzt | Betreiber | 2027-01-01 | [Artikel und Gutschein im Newsletter](docs/handbuch/STICHPUNKTE.md#newsletter-artikel-gutschein) |

## HANDBUCH: Betreiberinnen und Betreiber
### Artikel und Gutschein im Newsletter
<a id="newsletter-artikel-gutschein"></a>
- Wo: „Newsletter“ > Newsletter öffnen > „Inhalte und Reihenfolge“.
- Artikel: „Artikel einfügen“, nach Name oder Nummer suchen oder den Shop wählen lassen (zufällig, neu, beliebt). Bild und Preis kommen beim Versand aus dem Shop.
- Gutschein: „Gutschein einfügen“. Nur Gutscheine mit individuellen Codes, einer je Newsletter. An die Stelle von „Gutscheincode einfügen“ kommt für jeden Empfänger ein eigener Code. Vorschau und Testmail zeigen einen Beispielcode.
- Reihenfolge: mit den Pfeilen oder durch Ziehen.
- Freigabe: Der Gutschein muss am Versandtag gültig sein und genug freie Codes haben, sonst meldet es der Shop vorher.
- Das klassische Modul zeigt und ändert nur den Text, auch in seiner Vorschau. Artikel und Gutschein bleiben dort erhalten.
