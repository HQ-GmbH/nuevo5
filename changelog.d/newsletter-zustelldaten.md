# Newsletter: Frist für Zustelldaten

## CHANGELOG: Sicherheit und Datenschutz
- **Newsletter: Zustelldaten je Empfänger mit Frist** (2026-12-31; neu `engine/Nuevo5/Components/Newsletter/NewsletterDeliveryRetention.php`, Migration `3361-newsletter-delivery-retention.php`; geändert `engine/Nuevo5/Components/Newsletter/NewsletterDeliveries.php`, `engine/Nuevo5/Components/Newsletter/NewsletterSender.php`, `engine/Nuevo5/AdminApi/Newsletter/NewsletterWriter.php`, `engine/Shopware/Controllers/Backend/NewsletterManager.php`): Nach einer einstellbaren Zahl von Tagen nach dem Versandende bleiben nur Summen übrig, neue Shops 90 Tage, 0 schaltet ab. Bestehende Shops löschen nichts, bis eine Frist eingestellt ist. Die Auswertung zeigt dieselben Zahlen; erneut verschicken lässt sich ein solcher Newsletter nicht, duplizieren schon. Auch „Letzter Newsletter“ und die letzte Öffnung (`s_campaigns_mailaddresses.lastmailing`, `lastread`) verschwinden dann bei den Empfängern.
  *Newsletters: some days after the end of the sending (new shops: 90, 0 = never; existing shops: never until you set it) the deliveries of the single recipients are replaced by their sums, and the recipients no longer show it as their last newsletter.*

## FEATURELISTE: Backend
| Newsletter: Zustelldaten je Empfänger nach einstellbarer Frist durch Summen ersetzen | umgesetzt | Betreiber | 2026-12-31 | [Zustelldaten der Newsletter](docs/handbuch/STICHPUNKTE.md#newsletter-zustelldaten) |

## HANDBUCH: Betreiberinnen und Betreiber
### Zustelldaten der Newsletter
<a id="newsletter-zustelldaten"></a>
- Was: Der Shop merkt sich je Newsletter, welche Adresse ihn erhalten hat (als Prüfsumme), damit ihn niemand doppelt bekommt. Nach dem Versand ist das nicht mehr nötig: Nach der eingestellten Frist bleiben nur Summen.
- Wo: „Einstellungen“ > „Newsletter“ > „Zustelldaten je Empfänger aufbewahren (Tage)“. Neue Shops: 90 Tage. 0 = nie.
- Bestehende Shops: steht nach dem Update auf 0. Trage eine Frist ein, damit alte Zustelldaten verschwinden.
- Voraussetzung: Der Cronjob „Alte Läufe aufräumen“ läuft täglich.
- Folge: Die Auswertung bleibt gleich, spätere Öffnungen zählen nicht mehr. In der Liste der Empfänger ist „Letzter Newsletter“ leer, wenn es dieser war. Der Newsletter lässt sich nicht mehr erneut verschicken; dupliziere ihn dafür. Angehaltene und laufende Newsletter sind nie betroffen.
