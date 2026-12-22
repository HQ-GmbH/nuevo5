# Bewertungen

Modul `reviews` des neuen Backends. Grundlagen: [`../BACKEND-ARCHITEKTUR.md`](../BACKEND-ARCHITEKTUR.md); Endpunkte: [`../admin-api/reviews.md`](../admin-api/reviews.md).

Seiten: `/reviews` (Liste) und `/reviews/{id}`. Der Menüeintrag „Bewertungen“ öffnet die neuen Seiten, das klassische Modul bleibt über den Link in der Kopfzeile erreichbar.

## Regeln

- Was die Kundin oder der Kunde geschrieben hat, bleibt unverändert: Text, Überschrift, Sterne, Name. Möglich sind Freigeben, Ausblenden, Antworten, Shop zuordnen und Löschen. Vor dem Löschen und Ausblenden weist die Seite darauf hin, dass eine Auswahl nur guter Bewertungen irreführend sein kann.
- „Verifizierter Kauf“ vergibt nur der Shop (`Nuevo5\Components\Review\ReviewVerification`): Die Bewertung kam von einem angemeldeten Kunden mit einer passenden Bestellung oder über den Link der Erinnerungsmail. Fehlt das Merkmal, heißt das „nicht geprüft“, nicht „gefälscht“. Die Seite erklärt das und zeigt die Bestellung (Recht `order` / `read`).
- Die Antwort steht im Shop als HTML unter der Bewertung. Erlaubt ist einfaches Markup (`Nuevo5\AdminApi\Review\ReviewAnswer`); anderes lehnt der Server ab, statt es still zu entfernen. Antworten aus dem klassischen Modul bleiben unverändert, solange niemand sie bearbeitet.
- Das Datum der Antwort setzt der Server. Wer die Antwort leert, entfernt auch das Datum; das Modell `Shopware\Models\Article\Vote` machte aus „kein Datum“ bisher das heutige.
- Nach jeder Änderung werden die Seiten des Artikels erneuert und der Artikel für den Suchindex vorgemerkt.
- Die Person erhält keine E-Mail über Freigabe oder Antwort, wie bisher.

## Vergleich mit dem Ext-JS-Modul

- Vorhanden: Liste mit Suche, Filter nach Freigabe, Shop und „Verifizierter Kauf“, Freigeben einzeln und mehrfach, Antworten, Shop zuordnen, Löschen einzeln und mehrfach.
- Neu: Ausblenden freigegebener Bewertungen, Filter „ohne Antwort“, nach Artikel und Zeitraum, Links zu Artikel, Kunde und Bestellung, Export, Schutz gegen gleichzeitiges Bearbeiten.
- Rechte getrennt: `accept` für die Freigabe, `comment` für Antwort und Shop, `delete` für das Löschen.
