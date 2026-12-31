# Updates aus dem Backend

## CHANGELOG: Hinzugefügt
- **Getrennte Adressen für stabile Versionen und Vorabversionen** (2026-12-31; `engine/Nuevo5/Components/Update/`, `engine/Nuevo5/AdminApi/Controller/SoftwareUpdateController.php`, `engine/Shopware/Configs/Default.php`, `admin-app/src/features/software-updates/`, `build/update/update.php`, Migration `update-pre-releases`): Neue Einstellung `nuevo5_update.preReleaseUrl`. Shops mit einer stabilen Version fragen nur `nuevo5_update.url`, außer der Betreiber schaltet auf der Seite „Updates“ mit Passwort „Auch Vorabversionen anbieten“ ein. Dann fragt der Shop beide Adressen und bietet eine neuere fertige Version, etwa ein Sicherheitsupdate, vor der Vorabversion an. Shops mit einer Vorabversion bekommen weitere Vorabversionen und die fertige Version. Übermittelt werden weiterhin keine Angaben zum Shop. Die Unterschrift eines Updates gilt höchstens 90 Tage; `update.php expiry` erinnert ab 21 Tagen vor Ablauf. Haupt- und Ersatzschlüssel sind von Anfang an vorgesehen.
  *Stable versions and pre-releases have separate update addresses (new setting `nuevo5_update.preReleaseUrl`). Shops with a stable version are only offered pre-releases if the operator switches them on; a newer stable version, such as a security update, then still comes first. Signatures are valid for at most 90 days, with a reminder for the publisher from 21 days before. A main and a backup key are planned from the start.*

## FEATURELISTE: Backend
| Vorabversionen (Beta, Release Candidate) über eine eigene Update-Adresse: für Shops mit einer Vorabversion von allein, für alle anderen nur nach Einschalten mit Passwort | umgesetzt | Betreiber | 2026-12-31 | [Updates aus dem Backend](docs/handbuch/STICHPUNKTE.md#updates-aus-dem-backend) |

## HANDBUCH: Betreiberinnen und Betreiber
### Updates aus dem Backend
- Vorabversionen (Beta, Release Candidate): Ein Shop mit einer fertigen Version bekommt sie nie von allein angeboten. Wer testen will, schaltet „Auch Vorabversionen anbieten“ ein und gibt sein Passwort ein. Eine neuere fertige Version, etwa ein Sicherheitsupdate, kommt trotzdem zuerst, die Vorabversion danach. Nicht in einem Shop, in dem Kunden bestellen.
- Ist eine Vorabversion installiert, bietet der Shop weitere Vorabversionen und die fertige Version an, danach nur noch fertige Versionen.
- *Pre-releases (beta, release candidate): a shop with a finished version is never offered them on its own. To test them, switch on “Offer pre-releases as well” and enter your password. A newer finished version, such as a security update, still comes first and the pre-release afterwards. Do not do this in a shop where customers order. A shop that runs a pre-release is offered further ones and the finished version, after that only finished versions.*

## HANDBUCH: Entwicklung und Betrieb
### Pakete und Vorabversionen
<!-- ersetzt -->
- Zwei Versionen: die von nuevo5 (`Nuevo5Version`, Anzeige und Updates) und die der Plugins (`shopware.release.version`, immer 5.7.20). Im Repository stehen Platzhalter, `build/update/package.sh` ersetzt sie.
- Zwei Adressen unter `nuevo5_update`: `url` für stabile Versionen, `preReleaseUrl` für Vorabversionen (`-alpha.N`, `-beta.N`, `-rc.N`). Vorabversionen kommen nur unter die zweite, stabile unter beide.
- Unterschriften gelten höchstens 90 Tage. `php build/update/update.php expiry <update.json>…` erinnert ab 21 Tagen vor Ablauf (Code 1).
- Haupt- und Ersatzschlüssel stehen beide im Code, Shops nehmen beide an.
- Anleitung: [`build/update/README.md`](../../build/update/README.md), Hinweise für Tester: [`docs/BETA.md`](../BETA.md).
- *Two addresses in `nuevo5_update`: `url` for stable versions, `preReleaseUrl` for pre-releases. Pre-releases go to the second one only, stable versions to both. Signatures are valid for at most 90 days; `update.php expiry` reminds from 21 days before. Shops trust the main and the backup key.*
