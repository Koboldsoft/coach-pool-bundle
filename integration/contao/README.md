# Contao-Projektintegration der Teamübertragung

Diese Anpassungen gehören zum Contao-Projekt und werden vom Composer-Bundle nicht automatisch installiert. Sie enthalten keine Zugangsdaten.

1. Im Contao-Projekt `git apply --check vendor/koboldsoft/coach-pool-bundle/integration/contao/member-team-sync.patch` ausführen, anschließend mit `git apply` anwenden. Bei abweichenden Listener-Versionen die Änderungen manuell übernehmen. Im Entwicklungsprojekt digicamp sind sie bereits angewendet; dort nicht erneut anwenden.
2. Die beiden mitgelieferten `VertriebsteamMember…CallbackListener.php` nach `src/EventListener/DataContainer/` übernehmen bzw. mit den dortigen Dateien abgleichen.
3. Contao-Cache als Webserverbenutzer erneuern. Ein vorhandenes Mitglied oder eine Teamzuordnung erneut speichern und das HubSpot-Feld `team` prüfen. Es erfolgt kein Massenabgleich.

Die Synchronisation verwendet die vorhandene HubSpot-Verbindung des Projekt-Listeners. Lokale Konfigurationsdateien und Zugangsdaten bleiben im Projekt. Für Aufgaben ohne Kontaktzuständigkeit `COACH_POOL_FALLBACK_OWNER_ID` in der lokalen Umgebung auf Birtes Owner-ID setzen.

Die Regressionstests des Bundles erwarten bei Ausführung im Contao-Projekt diese Integration.
