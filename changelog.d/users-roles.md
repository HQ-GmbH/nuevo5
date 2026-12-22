# Benutzer, Rollen und Rechte

## CHANGELOG: Hinzugefügt
- **Benutzer, Rollen und Rechte im neuen Backend** (2026-12-22; neu `engine/Nuevo5/AdminApi/Controller/{BackendUser,RolePrivilege,Profile}Controller.php`, `engine/Nuevo5/AdminApi/Form/BackendUserInput.php`, `engine/Nuevo5/AdminApi/Usage/BackendUserUsages.php`, `admin-app/src/features/users-roles/`; geändert `engine/Nuevo5/AdminApi/Controller/RoleController.php`): Benutzer anlegen, ändern, entsperren und löschen, API-Zugang, Sprache und Freitextfelder; Rollen mit Rechten nach verständlichen Gruppen, Abhängigkeiten, Vorschau und Rückfrage; eigenes Profil mit Passwort und Sprache.
  *New backend: users, roles and rights with dependencies and preview, own profile with password and language.*
- **Passwortbestätigung für kritische Aktionen** (2026-12-22; neu `engine/Nuevo5/AdminApi/Security/{PasswordConfirmation,AccessGuard,AccessActor}.php`, `admin-app/src/passwordPrompt.ts`, `admin-app/src/components/PasswordPrompt.vue`; geändert `admin-app/src/api/client.ts`): wiederverwendbarer Baustein, fünf Minuten gültig ([Doku](docs/backend/users-roles.md)).
  *Reusable password confirmation for critical actions, valid for five minutes.*

## CHANGELOG: Geändert
- **Zugangsschlüssel** (2026-12-22; `engine/Nuevo5/AdminApi/Controller/IntegrationTokenController.php`): Anlegen verlangt das eigene Passwort und eine Rolle, deren Rechte man selbst hat. Skripte, die Schlüssel über eine Sitzung anlegen, müssen vorher `POST /v1/auth/confirm-password` aufrufen.
  *Creating access tokens needs the own password and a role whose rights the user has.*

## CHANGELOG: Behoben
- **REST-API für Benutzer** (2026-12-22; `engine/Shopware/Components/Api/Resource/User.php`): `PUT /api/users/{id}` ohne `password` machte das Passwort unbrauchbar, und ohne `localeId` stellte es die Sprache auf Englisch. Beide Werte bleiben jetzt erhalten.
  *Updating a user through the REST API without password or language keeps both.*

## CHANGELOG: Sicherheit und Datenschutz
- **Schutz vor Rechteausweitung und Aussperrung** (2026-12-22; neu `engine/Nuevo5/Components/Acl/{BackendAccess,LastAdministratorException}.php`; geändert `engine/Nuevo5/Components/Acl/RoleRights.php`, `engine/Shopware/Controllers/Backend/UserManager.php`, `engine/Shopware/Components/Api/Resource/User.php`): Niemand vergibt mehr Rechte, als er selbst hat. Ein aktiver Administrator bleibt immer übrig, auch bei gleichzeitigen Änderungen. Nach neuem Passwort, neuer Rolle oder neuem Status enden die betroffenen Sitzungen. Das gilt im neuen und im klassischen Backend und in der REST-API; diese zeigt Zugangsdaten von Benutzern mit mehr Rechten nicht mehr an.
  *Nobody can give more rights than they have, one active administrator always remains, and sessions end after a change of password, role or state, in both backends and the REST API.*

## FEATURELISTE: Backend
| Benutzer, Rollen und Rechte im neuen Backend, eigenes Profil, Passwortbestätigung für kritische Aktionen | fertig | Betreiber | 2026-12-22 | [Benutzer, Rollen und Rechte](docs/handbuch/STICHPUNKTE.md#benutzer-rollen-und-rechte) |

## HANDBUCH: Betreiberinnen und Betreiber
### Benutzer, Rollen und Rechte
- Was: Benutzer sind Personen, die sich im Backend anmelden. Eine Rolle fasst Rechte zusammen; jeder Benutzer hat genau eine Rolle.
- Wo: neues Backend, Einstellungen > Benutzerverwaltung (Benutzer) und „Rollen und Rechte“ direkt darunter. Eigenes Passwort und Sprache: Konto-Symbol oben rechts > „Mein Profil“.
- Neue Person: zuerst eine passende Rolle anlegen oder wählen, dann den Benutzer anlegen. Das Passwort auf sicherem Weg weitergeben; die Person ändert es unter „Mein Profil“.
- Rechte: je Bereich „Kein Zugriff“, „Nur ansehen“, „Einzelne Rechte“ oder „Voller Zugriff“. Was ein Recht zusätzlich braucht, kommt automatisch dazu. Die Vorschau unten fasst zusammen, was die Rolle darf.
- Passwortabfrage: Änderungen an Benutzern und Rollen verlangen das eigene Passwort, danach fünf Minuten lang nicht noch einmal.
- Abmeldung: Nach neuem Passwort, neuer Rolle oder Deaktivierung wird die Person sofort abgemeldet. Geänderte Rechte einer Rolle gelten sofort, ohne Abmeldung.
- Gesperrt nach falschen Passwörtern: Seite des Benutzers > „Jetzt entsperren“. Vorher nachfragen, ob es die Person selbst war.
- Grenzen: Du kannst nur Rechte vergeben, die du selbst hast. Der letzte aktive Administrator kann nicht gelöscht, deaktiviert oder herabgestuft werden.
- Wer das Unternehmen verlässt: Benutzer deaktivieren oder löschen und unter „Zugangsschlüssel“ prüfen, ob von ihm angelegte Schlüssel noch gebraucht werden; diese bleiben sonst gültig.
