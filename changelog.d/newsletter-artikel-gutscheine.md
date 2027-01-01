# Newsletter: Artikel und Gutscheine

## CHANGELOG: Hinzugefügt
- **Newsletter: Artikel und Gutscheine im neuen Backend** (2027-01-01; neu `engine/Nuevo5/AdminApi/Newsletter/NewsletterElements.php`, `engine/Nuevo5/AdminApi/Newsletter/NewsletterElementInput.php`, `admin-app/src/features/newsletters/NewsletterElements.vue`, `admin-app/src/features/newsletters/ArticlesDialog.vue`, `admin-app/src/features/newsletters/VoucherDialog.vue`; geändert `engine/Nuevo5/AdminApi/Newsletter/NewsletterWriter.php`, `engine/Nuevo5/AdminApi/Newsletter/NewsletterPreview.php`, `engine/Shopware/Controllers/Backend/Newsletter.php`): Artikel (gewählt, zufällig, neu, beliebt) und ein Gutschein mit eigenem Code je Empfänger lassen sich einfügen, bearbeiten, verschieben und entfernen, mit Vorschau. Die Freigabe prüft Gültigkeit und Zahl der freien Codes. Vorhandene Newsletter bleiben unverändert, solange niemand sie ändert.
  *Newsletters: articles and a voucher with an own code for every recipient can be inserted, edited, moved and removed in the new backend, with preview; the release checks validity and free codes. Existing newsletters stay as they are.*

## CHANGELOG: Behoben
- **Newsletter: andere Inhalte bleiben beim Speichern im klassischen Modul** (2027-01-01; geändert `engine/Shopware/Controllers/Backend/NewsletterManager.php`, `engine/Shopware/Core/sMarketing.php`, `themes/Frontend/Bare/newsletter/alt/index.tpl`): Der klassische Editor ändert nur noch den Textblock und überschreibt nicht mehr den letzten Inhalt. Artikel, die es nicht mehr gibt, lassen im Newsletter kein leeres Feld mit dem Preis 0 mehr zurück. In der Textfassung werden auch Platzhalter in Überschriften ersetzt, und Artikel haben einen vollständigen Link.
  *Newsletters: saving in the classic module no longer overwrites other contents; articles that no longer exist leave no empty box. The text version replaces placeholders in headings and has complete links to articles.*
- **Newsletter: kein Versand ohne Gutscheincode** (2027-01-01; neu `engine/Nuevo5/Components/Newsletter/NewsletterVouchers.php`, `engine/Nuevo5/Components/Newsletter/NewsletterVoucherException.php`; geändert `engine/Shopware/Controllers/Backend/Newsletter.php`, `engine/Shopware/Controllers/Backend/NewsletterManager.php`, `engine/Nuevo5/Components/Newsletter/NewsletterSender.php`, `engine/Nuevo5/AdminApi/Newsletter/NewsletterRuns.php`, `themes/Backend/ExtJs/backend/newsletter_manager/`): Gehen die Codes aus oder gilt der Gutschein nicht mehr, hält der Versand an, statt E-Mails mit leerem Code zu verschicken. Beide Backends und das Log nennen den Grund. Sind Codes nachgelegt, erhalten ihn nur die übrigen Empfänger. Auch die klassische Freigabe prüft die Codes, und zwei gleichzeitige Newsletter vergeben nie denselben.
  *Newsletters: without a free or valid voucher code sending is halted instead of sending an empty code. Both backends and the log say why; with new codes only the remaining recipients get it. The release in the classic module checks the codes, too, and two newsletters never use the same code.*
- **Newsletter: Überschriften und Namen von Artikeln** (2027-01-01; neu `engine/Nuevo5/Components/Newsletter/NewsletterHeadline.php`; geändert `engine/Shopware/Core/sMarketing.php`, `themes/Frontend/Bare/newsletter/container/article.tpl`, `themes/Frontend/Bare/newsletter/alt/index.tpl`): Zeichen wie < und & erscheinen richtig, und die Textfassung bricht bei „Alles <50 Euro“ nicht mehr ab. Übliches HTML in Überschriften bestehender Newsletter wirkt weiter.
  *Newsletters: characters like < and & in headings and names of articles are shown correctly, also in the text version. Common HTML in existing headings keeps working.*
- **Newsletter: Beispielcode für spätere Gutscheine** (2027-01-01; geändert `engine/Nuevo5/AdminApi/Newsletter/NewsletterPreview.php`, `engine/Shopware/Controllers/Backend/Newsletter.php`): Gilt ein Gutschein erst am geplanten Versandtag, zeigen Vorschau und Testmail trotzdem den Beispielcode.
  *Newsletters: preview and test mail show the example code of a voucher that is valid on the planned day of sending.*

## FEATURELISTE: Backend
| Newsletter: Artikel und Gutscheine einfügen, sortieren und in der Vorschau ansehen | umgesetzt | Betreiber | 2027-01-01 | [Artikel und Gutschein im Newsletter](docs/handbuch/STICHPUNKTE.md#newsletter-artikel-gutschein) |

## HANDBUCH: Betreiberinnen und Betreiber
### Artikel und Gutschein im Newsletter
<a id="newsletter-artikel-gutschein"></a>
- Wo: „Newsletter“ > Newsletter öffnen > „Inhalte und Reihenfolge“.
- Artikel: „Artikel einfügen“, nach Name oder Nummer suchen oder den Shop wählen lassen (zufällig, neu, beliebt). Bild und Preis kommen beim Versand aus dem Shop.
- Gutschein: „Gutschein einfügen“. Nur Gutscheine mit individuellen Codes, einer je Newsletter. An die Stelle von „Gutscheincode einfügen“ kommt für jeden Empfänger ein eigener Code. Vorschau und Testmail zeigen einen Beispielcode, wenn der Gutschein am geplanten Versandtag gilt.
- Reihenfolge: mit den Pfeilen oder durch Ziehen.
- Freigabe: Der Gutschein muss am Versandtag gültig sein und genug freie Codes haben, sonst meldet es der Shop vorher, auch im klassischen Modul.
- Codes gehen beim Versand aus: Der Versand hält an und nennt den Grund, niemand erhält eine E-Mail ohne Code. Erzeuge weitere Codes unter „Gutscheine“ und wähle im Newsletter „Versand fortsetzen“. Wer ihn schon hat, erhält ihn nicht noch einmal.
- Das klassische Modul zeigt und ändert nur den Text, auch in seiner Vorschau. Artikel und Gutschein bleiben dort erhalten.
