# Power Planner

Power Planner ist eine webbasierte Anwendung zur Planung und Dokumentation von Stromverteilungen für Veranstaltungen, Produktionen und temporäre Installationen.

## Funktionen

* Projektverwaltung
* Gerätebibliothek
* Stromkreisplanung
* Lastberechnung
* Projektfreigaben für Nutzer
* Öffentliche Web-Freigaben
* PDF-, Excel- und CSV-Export
* QR-Codes für Web-Freigaben
* Rollen- und Benutzerverwaltung
* Projektstatus und Tags
* Mobile Aufbauansicht mit gemeinsamen Häkchen pro Planposition
* Änderungsverlauf mit gespeicherten Planständen und Wiederherstellung
* Planprüfung und Freigabe einzelner Planstände
* Backup & Wiederherstellung
* GitHub-Updater

## Systemanforderungen

* PHP 8+
* MySQL / MariaDB
* Apache oder Nginx

## Installation

1. Dateien auf den Webserver hochladen
2. Datenbank anlegen
3. Installer aufrufen
4. Administrator erstellen

## HTTPS und Update-Backups

Den Stromplaner über HTTPS bereitstellen. Bei einem vorgeschalteten Reverse Proxy muss die vertrauenswürdige Serverkonfiguration für HTTPS-Anfragen den PHP-Parameter `HTTPS=on` setzen.

Der integrierte Updater speichert Sicherungen außerhalb des Webroots. Standardmäßig legt er dafür einen privaten Ordner neben dem Document Root an. Falls PHP dort keine Schreibrechte hat, einen separaten Ordner außerhalb aller öffentlich erreichbaren Verzeichnisse anlegen, nur dem PHP-Benutzer Zugriff geben und den absoluten Pfad in `config/config.php` setzen.

```php
define('UPDATE_BACKUP_DIR', '/pfad/ausserhalb/des/webroots/stromplaner-backups');
```

Ältere Update-Sicherungen können noch im bisherigen Ordner `backups/` liegen. Die mitgelieferte `.htaccess` sperrt diesen Pfad auf Apache. Bei Nginx den Zugriff im Serverblock sperren und den Pfad bei einer Installation im Unterordner anpassen.

```nginx
location = /backups { deny all; }
location ^~ /backups/ { deny all; }
```

## Optionale Anmeldung über das Produktionsportal

1. Im Stromplaner unter **System → Single Sign-on** die HTTPS-Rücksprungadresse kopieren. Im Produktionsportal unter **System → Dienste koppeln** einen Dienst mit dieser Adresse und der gewünschten Startadresse anlegen.
2. Im Produktionsportal unter **Team → Freigegebene Konten** die gewünschten Konten freigeben.
3. Im Stromplaner Portal-Adresse, Dienst-ID und Kopplungsschlüssel eintragen. Die Anmeldung aktivieren. Freigegebene Konten werden beim Öffnen der Nutzerverwaltung und beim ersten Portal-Login automatisch mit der Rolle **Nutzer** angelegt. Unter **Nutzer** kannst du ihre Rolle ändern. Bereits manuell zugeordnete lokale Konten behalten ihre bisherige Zuordnung.

Bei aktivem SSO öffnet `/login` das Portal. Das Passwortformular ist weiterhin unter `/login?local=1` erreichbar. Firmenname, Logo, Farben und Darstellungsstandard können optional vom Portal übernommen werden. Eine im Browser gewählte Darstellung hat Vorrang.

Bei bestehender Kopplung werden neue Konten im Produktionsportal freigegeben. Bei aktivem SSO bietet das Menü **Dienste** einen direkten Weg zum Portal. Nach der SSO-Anmeldung zeigt es zusätzlich die für das Portalkonto verfügbaren Dienste.

Für die Kopplung braucht der Stromplaner HTTPS, PHP ab 8.2 mit cURL und ausgehenden HTTPS-Zugriff auf den öffentlichen DNS-Namen des Portals. Bei Nginx muss `/portal-login` auf `portal-login.php` verweisen. Die Kopplung enthält Zugangsdaten und ist vom Anwendungsbackup ausgenommen.

## Ziel

Power Planner soll die Planung von Stromverteilungen übersichtlich, nachvollziehbar und effizient gestalten – von kleinen Veranstaltungen bis hin zu komplexen Projekten.

## Lizenz

MIT License
## Aufbau und Planfreigaben

Im Projekt öffnen **Aufbau** und **Planstände** die neuen Ansichten. Die Aufbauansicht zeigt Geräte nach Stromkreis und Phase mit Anzahl, Leistung, Spannung und Bemerkungen. Nutzer mit Bearbeitungsrechten können Positionen für das gesamte Team abhaken. Häkchen werden ohne Seitenneuladen gespeichert; Karte und Fortschrittszähler aktualisieren sich nach erfolgreichem Speichern. Ohne JavaScript funktioniert weiterhin das normale Formular. Änderungen an einer Position oder ihrem Stromkreis machen das Häkchen ungültig. Mit **Aktualisieren** wird der aktuelle Teamstand geladen; eine Offline-Nutzung ist nicht vorgesehen.

Planänderungen speichern automatisch einen neuen Entwurf mit Zeitpunkt und Namen des Bearbeiters. Der Verlauf beginnt mit dem Ausgangsstand beim ersten Bearbeiten oder Einreichen nach dem Update; frühere Änderungen können nicht nachträglich rekonstruiert werden. Unter **Planstände** können Bearbeiter den aktuellen Stand zur Prüfung einreichen. Besitzer und Nutzer mit Verwaltungsrechten können ihn freigeben oder zurück zum Entwurf setzen. Der Projektstatus bleibt davon unabhängig. Eine spätere Planänderung erzeugt einen neuen Entwurf, während die frühere Freigabe im Verlauf erhalten bleibt.

Projektverwalter können frühere Planstände als neuen Entwurf übernehmen. Dabei werden Projektname, Kunde, Techniker, Stromkreise und Planpositionen wiederhergestellt und Aufbau-Häkchen zurückgesetzt. Projektstatus, Tags, Zugriffsrechte und Web-Freigaben werden dabei nicht verändert. PDF, Excel, CSV und die öffentliche Ansicht kennzeichnen den aktuellen Planstand. Die öffentliche Ansicht zeigt weiterhin den aktuellen Arbeitsstand, auch wenn dieser noch nicht freigegeben ist. Verlauf, Prüfschritte und Aufbau-Häkchen sind im Anwendungsbackup enthalten.

Die zusätzlichen Tabellen werden bei bestehenden Installationen automatisch angelegt. Bei manuellen Nginx-Routen auch `/setup`, `/plan-history` und `/api/plan-state` auf die entsprechenden PHP-Dateien abbilden.

Die Funktionstests für Planstände laufen mit PHP 8.2+ und `pdo_sqlite`:

```sh
php tests/plan-history.php
```
