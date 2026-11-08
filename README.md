# Coach-Pool und Vergabe für Contao 4.9

Lokales Composer-Paket `koboldsoft/coach-pool-bundle`, Namespace `Koboldsoft\CoachPoolBundle`, eingebunden über das Path-Repository des Projekts. Direkte HubSpot-Kontakt-API; keine Make-Webhooks. Der vorhandene Zugang wird ausschließlich über `HUBSPOT_API_KEY` gelesen. Geheimnisse gehören nicht in den Bundle-Quelltext.

## Was geändert wurde

- Die Coach-Karten verwenden fest `pool_kurzbeschreibung`. Das frühere frei konfigurierbare Beschreibungsfeld wird nicht mehr ausgewertet. `weitere_informationen`, Namen, E-Mail und Telefon der anfragenden Person werden weder abgefragt noch angezeigt. Von HubSpot automatisch gelieferte Default-Properties werden vor der Ansicht entfernt.
- Darstellung nach `construct/coach-pool-ansicht-vorschlag.html`: responsive Karten, Förderkennzeichen, gekürzte Beschreibung, Ort/Format, Start, Kontaktweg, Gutscheindatum und Chips für Coachingtyp, Zielgruppen und Branchen. „Alle Angaben“ zeigt die vollständige Kurzbeschreibung und strukturierten Angaben. Es werden keine Testanfragen fest eingebaut. Layoutregeln sind auf `.coach-pool-view` beschränkt; keine zusätzliche globale Bulma-Einbindung.
- Die HubSpot-Suche enthält die vorgegebenen strukturierten Felder und `sorts: [{propertyName: "gutscheingultigkeit", direction: "ASCENDING"}]`, mit 100 Ergebnissen pro Seite und vollständiger Paginierung. Zusätzlich wird das HubSpot-Erstellungsdatum für „eingegangen“ verwendet. Fehlende Gutscheindaten werden lokal nach hinten sortiert. Dieses Erstellungsdatum ist das Kontakt-Erstellungsdatum, kein gesondertes Formulareingangsdatum.
- Neuer Frontend-Modultyp **Coach-Pool: Vergabe** mit Backend-Auswahl einzelner C-Pro-Coaches als Prüfer. Leere Auswahl verweigert allen den Zugriff. Die Vergabeansicht zeigt die interessierten Coaches und ermöglicht die Freigabe eines ausgewählten Coaches.
- Bei Interesse werden `pool_status = interesse_eingegangen` und die Login-E-Mail in `pool_interesse_von` gemeinsam per PATCH gespeichert. Bestehende Interessenten bleiben erhalten; doppelte E-Mail-Adressen werden vermieden. Anschließend entsteht wie bisher eine unzugewiesene HubSpot-TODO-Aufgabe zur Teamprüfung, verknüpft mit Anfrage und Coach.
- Bei Freigabe werden `pool_status = freigegeben` und die ausgewählte Coach-E-Mail in `pool_freigegeben_fuer` gemeinsam per PATCH gespeichert. Danach erscheint die Anfrage nicht mehr in der Coach-Ansicht. Die Vergabeansicht zeigt weiterhin, an wen sie freigegeben ist.
- Das Bundle verschickt selbst keine Mails. Der HubSpot-Workflow muss erst auf die Freigabe reagieren; ein Workflow auf `interesse_eingegangen` darf noch keine Zusage versenden. Ein gemeinsamer PATCH stellt Status und ausgewählten Coach zusammen bereit, konfiguriert aber keinen HubSpot-Workflow.

## Inbetriebnahme nach diesem Update

1. Contao-Datenbankaktualisierung im Installtool ausführen: neue Felder `coachPoolReviewers` und `coachPoolIncludeInterested` in `tl_module` sowie neue Tabelle `tl_coach_pool_assignment`. Das bisherige Interessenjournal bleibt bestehen. Alte Spalten `coachPoolOwner` und `coachPoolDescription` sind absichtlich weiterhin definiert und werden nicht gelöscht.
2. Contao-Anwendungscache erneuern.
3. Bestehendes Modul **Coach-Pool** öffnen, Team **C-Pro / Coaching Pro** prüfen und speichern. Der neue Schalter **Anfragen mit gemeldetem Interesse weiterhin anzeigen** ist standardmäßig aktiv, damit mehrere Coaches Interesse melden können. Deaktiviert entspricht der Filter exakt `offen / zurueck_im_pool`; nach dem ersten Interesse verschwindet die Anfrage dann aus der normalen Ansicht.
4. Neues Frontend-Modul **Coach-Pool: Vergabe** erstellen, dasselbe Team wählen und speichern. Unter **Coaches mit Vergaberecht** die gewünschten Prüfer auswählen. Die Auswahl enthält nur aktuelle Mitglieder dieses Teams; die Mitgliedschaft wird auch zur Laufzeit erneut geprüft.
5. Vergabemodul auf einer eigenen geschützten Seite „Anfragen vergeben“ einbinden. Seiten-Cache ausschalten und die Seite auf die passende Mitgliedergruppe begrenzen. Auch ein direkter POST gewährt ohne serverseitige Prüferberechtigung keine Freigabe. Normale Coaches sehen weder diese Tabelle noch die Interessen anderer Coaches.
6. Die unten genannten HubSpot-Felder und die Private-App-Berechtigungen für Kontakte lesen/schreiben und Aufgabenanlage prüfen. **Bei der rein lesenden Feldprüfung am 23.10.2026 fehlte `pool_freigegeben_fuer` (HTTP 404).** Dieses Kontaktfeld vor der ersten Freigabe als Textfeld anlegen; das Bundle legt keine HubSpot-Felder automatisch an.
7. Den Workflow für den Mailversand nach Freigabe in HubSpot einrichten bzw. prüfen. Eine erste echte Freigabe bewusst mit dem Team testen: Sie kann diesen Workflow auslösen. Lokale Tests erzeugen keine produktiven Meldungen oder Freigaben.

### HubSpot-Feldformat

| Kontaktfeld | Format / Inhalt |
| --- | --- |
| `pool_status` | Auswahl: `offen`, `zurueck_im_pool`, `interesse_eingegangen`, `freigegeben` |
| `pool_kurzbeschreibung` | Redaktionell geprüfter, anonymisierter Beschreibungstext |
| `pool_interesse_von` | Textfeld mit eindeutigen E-Mail-Adressen, durch Semikolon getrennt; z. B. `coach.a@digi.camp;coach.b@digi.camp` |
| `pool_freigegeben_fuer` | Textfeld mit der einzelnen E-Mail-Adresse des freigegebenen Coaches |

Die Coach-E-Mail kommt bei einer Interessenmeldung ausschließlich aus dem eingeloggten `tl_member`-Konto. Vor dem Schreiben muss dazu genau ein HubSpot-Kontakt mit übereinstimmender E-Mail gefunden werden. Die gewählte Vergabeadresse wird serverseitig gegen die aktuellen HubSpot-Interessenten, einen eindeutigen lokalen Mitgliedsdatensatz, dessen C-Pro-Mitgliedschaft und den HubSpot-Kontakt geprüft. Namen statt E-Mail-Adressen oder unbekannte Altwerte im Interessenfeld werden nicht still überschrieben.

Die beiden Freigabefelder müssen für den HubSpot-Workflow dieselbe Bedeutung haben: gespeichert werden **E-Mail-Adressen, keine HubSpot-Kontakt-IDs**. Der API-Token benötigt auch Schreibzugriff auf Kontakte. Bei einem ungültigen Token (HTTP 401) funktioniert weder Abruf noch Speicherung.

## Schutz vor doppelten und parallelen Aktionen

- Alle mutierenden Aktionen erfordern Contao-CSRF-Prüfung und eine aktuelle serverseitige Berechtigungsprüfung. Die normale Kartenansicht und die Vergabeansicht werden privat mit `no-store` ausgeliefert und nicht indexiert.
- Eine MySQL-Sitzungssperre pro HubSpot-Kontakt serialisiert Interesse und Vergabe innerhalb dieser Anwendung. So überschreiben zwei gleichzeitig klickende Coaches nicht die Interessen des anderen. Andere Anwendungen, manuelle HubSpot-Änderungen und HubSpot-Workflows müssen dieselben Felder koordiniert nutzen; die lokale Sperre schützt nicht vor externen Schreibern.
- Das bestehende `tl_coach_pool_interest` verhindert doppelte Aufgaben. `syncing` bedeutet Kontakt-Synchronisierung; ein erneuter Versuch liest den HubSpot-Stand und kann die identische Feldaktualisierung sicher fortsetzen. `sending` bedeutet unbestätigte Aufgabenanlage und wird nie automatisch wiederholt; `received` bedeutet bestätigte Anlage oder bereits in HubSpot vorhandenes Interesse. Bestehende Aufgaben aus früheren Versionen werden nicht erneut angelegt.
- `tl_coach_pool_assignment` enthält Kontakt-ID, Prüfer-ID, gewählte Coach-E-Mail/ID, Zeitstempel und Freigabestatus. Wiederholte Freigabe desselben Coaches führt nicht zu einem zweiten PATCH. Ein anderer Coach kann eine bereits freigegebene Anfrage nicht übernehmen.
- Bei unklarem Freigabe-Timeout bleibt `sending` gesperrt. Erst in HubSpot prüfen, ob die Freigabe bereits erfolgt ist. Erfolgreiche identische Freigaben lassen sich durch erneutes Absenden ohne zweiten PATCH bestätigen. Explizite HTTP-400/401/403/404-Ablehnungen geben den lokalen Versuch wieder frei, damit die Konfiguration korrigiert werden kann.
- Beim erneuten Öffnen derselben bereits vergebenen Kontakt-ID sind die bisherigen Interessen und Journale weiterhin vorhanden. Eine neue Vergaberunde erfordert eine bewusste Bereinigung/Abstimmung dieser alten Daten; das Bundle löscht keine alten Freigaben automatisch. Journal und HubSpot-Felder nicht pauschal löschen.
- Die lokale Berechtigung vermittelt keine HubSpot-Benutzerrechte. Für zusätzliche Prüfung direkt in HubSpot müssen dort die passenden Zugriffsrechte bestehen.

## Validierung

```sh
php tests/coach-pool/run.php
# Optionale, vollständig lokale HTML-Vorschau mit erfundenen Daten:
php tests/coach-pool/run.php --preview
# Ergebnis: /tmp/coach-pool-vorschau.html
```

Die Tests verwenden Fake-DB und Mock-HTTP. Geprüft werden Statusfilter/Sortierung/Paginierung, E-Mail-Abgleich, getrennte Sichtbarkeit, Anhängen mehrerer Interessenten, Wiederholungen, Berechtigungen, Freigabe nur an interessierte aktuelle C-Pro-Coaches, API-Ablehnungen/Timeouts, Geheimnisschutz und das Rendern der echten HTML-Vorlage. Der private Symfony-Logger wird per Dependency Injection verwendet. Die relevanten Abläufe sind im Quelltext kommentiert.

Die HTML-Vorlage wurde zusätzlich lokal im Headless-Browser mit erfundenen Daten geprüft. Produktive Kontakte, Aufgaben, Freigaben und Mail-Workflows wurden während der Implementierung nicht verändert oder ausgelöst.

API-Referenzen:
- https://developers.hubspot.com/docs/api-reference/legacy/crm/objects/contacts/guide
- https://developers.hubspot.com/docs/api-reference/legacy/crm/properties/guide
- https://developers.hubspot.com/docs/api-reference/legacy/crm/activities/tasks/guide

## Installation aus diesem Repository

Das Repository enthält das Composer-Bundle im Wurzelverzeichnis. Die CSS-Datei liegt als öffentliches Bundle-Asset unter `src/Resources/public/css/coach-pool.css`. Contao/Symfony veröffentlicht sie bei der Installation unter `bundles/coachpool/css/coach-pool.css`; das Frontend-Modul lädt sie direkt von dort. Manuelles Kopieren in ein Theme-Verzeichnis ist nicht erforderlich.

Die Tests unter `tests/coach-pool/run.php` sind Integrationstests für die oben beschriebene Projektstruktur: zum Ausführen in denselben Pfad des Contao-Projekts kopieren. Sie verwenden dessen `vendor/autoload.php` und erwarten das Bundle unter `src/Koboldsoft/CoachPoolBundle/coach-pool-bundle`.


## Anfragen-Pinnwand: Änderungen zum 9. November 2026

- Förderetiketten folgen dem geprüften HubSpot-Feld „AVGS Status“, einschließlich der alten internen Werte. Eine Zusage und ein laufender Antrag zählen nicht als vorhandener Gutschein. Ein altes Gültigkeitsdatum überschreibt eine Zusage nicht.
- Frontend-Titel „Anfragen-Pinnwand“; Mehrfachformate werden mit ` / ` getrennt. Bestehende individuelle Modulüberschriften bleiben erhalten.
- Oberhalb der Anfragen erscheinen die drei Mitteilungen aus dem gelieferten Entwurf. Texte und Links sind in `coach_pool_notices.html5` pflegbar/übersteuerbar. Die Vergabeansicht enthält keine Mitteilungen.
- Neue Aufgaben übernehmen `hubspot_owner_id` des anfragenden Kontakts. Ohne Kontaktzuständigkeit greift `COACH_POOL_FALLBACK_OWNER_ID` aus der Umgebung. Hier Birtes **Owner-ID** eintragen, keine User-ID. Ohne diese Konfiguration bleibt die Aufgabe wie bisher ohne Zuständigkeit. Der aktuelle API-Zugang erlaubt das Nachschlagen der Owner-ID nicht.

### Automatische Nummern

Ein minütlicher Contao-Cronjob vergibt für Pinnwand-/zurückgekehrte/reservierte Anfragen ohne Nummer `höchste Nummer + 1`. Alle bereits vergebenen Nummern, auch geschlossene und archivierte Kontakte, bestimmen das Maximum. Einfache Ziffern werden in offenen Anfragen zu mindestens zwei Stellen normalisiert; bestehende Nummern werden ansonsten erhalten. `99` folgt `100`. Geschlossene Anfragen ohne Nummer werden nicht nachträglich nummeriert. Verarbeitungszeitpunkt ist der nächste ausgeführte Cronlauf, nicht unmittelbar der HubSpot-Statuswechsel.

`var/coach-pool/numbers.json` enthält ausschließlich Kontakt-IDs, das Maximum und reservierte Nummern. Dieses Verzeichnis dauerhaft behalten und sichern, auch bei Deployments; es gehört **nicht** in den Cache. Eine Dateisperre verhindert parallele Läufe innerhalb einer Installation, eine vor dem PATCH gespeicherte Reservierung sichert Wiederholungen nach unklaren API-Antworten. Mehrere Instanzen müssen dasselbe Verzeichnis samt Dateisperren verwenden. Andere Systeme dürfen nicht parallel Nummern vergeben. Manuelle Doppelnummern oder ungültige Bestandsnummern stoppen den Lauf, statt weitere Nummern zu vergeben. Ein vollständiger Kontaktabruf vermeidet die Verzögerungen des HubSpot-Suchindex; bei großen Kontaktdatenbeständen die Laufzeit überwachen.

Vor Aktivierung Contao-Container/Cache mit dem Benutzer des Webservers erneuern und sicherstellen, dass Contao-Cron regelmäßig läuft (bei Bedarf System-Cron für `contao:cron`). Keine Datenbankmigration nötig. Der Webserverbenutzer benötigt Schreibzugriff auf `var/coach-pool`.

### Contao-Teamübertragung

Die Projekt-Listener `MemberUpdateCallbackListener` und `VertriebsteamMemberUpdateCallbackListener` senden nun das HubSpot-Feld `team` mit. Unterstützt werden C-Pro/Coaching Pro, COBIDA und TWC. Das Entfernen einer Teamzuordnung leert das Feld. Unbekannte Teams werden nicht als ungültige Dropdownwerte übertragen. Bei bereits vorhandenen HubSpot-Kontakten wird nach einem Anlagekonflikt auch aktualisiert. Änderungen direkt in MetaModels übertragen ausschließlich das Team und lösen keinen Sevdesk-Aufruf aus. Bereits fehlende Teamwerte werden durch erneutes Speichern des Mitglieds oder der Teamzuordnung nachgetragen; es erfolgt kein automatischer Massenabgleich. Der lokale Pinnwandzugang bleibt an `mm_vertriebsteam_member` gebunden.

Zusätzliche lokale Regressionstests ohne produktive HubSpot-Schreibzugriffe:

```bash
php tests/coach-pool/release.php
```

Validierung dieser Änderung: 93 lokale Prüfungen bestanden. Der vollständige Contao-Container konnte in dieser Umgebung nicht fertig geprüft/aktiviert werden: Der bestehende Cache gehört einem anderen Benutzer; ein isolierter Containeraufbau scheitert außerdem an der vorhandenen inkompatiblen Methodensignatur `AssetPopulator::populate()` im MetaModels-Paket unter der verfügbaren PHP-Version. Diese Abhängigkeit wurde nicht verändert.

Die außerhalb des Bundles nötigen Contao-Listener-Änderungen sind unter `integration/contao/` als gezielter Patch und Integrationsdateien mitgeliefert. Sie werden nicht automatisch installiert.


## Version 1.1.1: CSS nach Composer-Installation

Der frühere Theme-Pfad wurde bei einer reinen Composer-Installation nicht automatisch befüllt. Das Stylesheet wird jetzt über den Standardmechanismus für öffentliche Bundle-Assets ausgeliefert. Nach dem Update auf 1.1.1 die Composer-/Contao-Installationsschritte ausführen. Falls Composer-Skripte deaktiviert waren, im Contao-Projekt nachholen:

```bash
php vendor/bin/contao-console assets:install web --symlink --relative --env=prod
php vendor/bin/contao-console cache:clear --env=prod
```

`web` gegebenenfalls durch das tatsächliche öffentliche Verzeichnis (z. B. `public`) ersetzen. Beide Befehle mit dem für die Installation vorgesehenen Benutzer ausführen. Anschließend die Seite im Browser neu laden. Der CSS-Aufruf `bundles/coachpool/css/coach-pool.css` muss erfolgreich sein. Eigene Template-Overrides mit einem fest eingebauten alten Theme-Pfad ebenfalls anpassen.
