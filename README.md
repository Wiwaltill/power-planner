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

Standardmäßig melden sich Benutzer mit E-Mail-Adresse und Stromplaner-Passwort an. Nach der Aktivierung unter **Einstellungen → Single Sign-on** und mit einer eingerichteten Verbindung zum [Produktionsportal](https://github.com/Wiwaltill/sso) leitet `/login` direkt zum Produktionsportal weiter. Der Passwort-Login ist unter `/login?local=1` erreichbar.

1. Im Stromplaner **Einstellungen → Single Sign-on** öffnen und die angezeigte Rücksprungadresse kopieren.
2. Im Produktionsportal **System → Dienste → Stromplaner** öffnen, die Rücksprungadresse speichern und einen **Kopplungsschlüssel erzeugen**. Die gewünschten Portal-Konten unter **Team** für den Stromplaner freigeben.
3. Im Stromplaner die öffentliche HTTPS-Adresse des Produktionsportals und den Kopplungsschlüssel eintragen. **Verbindung prüfen und speichern** wählen, die Konten zuordnen und SSO aktivieren.

Der Stromplaner kommuniziert ausschließlich per HTTPS mit dem Portal. Beide Anwendungen können auf verschiedenen Servern laufen. Für SSO benötigt der Stromplaner PHP ab 8.2 mit cURL sowie ausgehenden HTTPS-Zugriff. Das Portal muss unter einem öffentlichen DNS-Namen erreichbar sein.

Eine bisherige datei- oder SQLite-basierte Verbindung wird durch die neue Einrichtung im Browser ersetzt. Die Konten müssen dabei erneut zugeordnet werden. Der Passwort-Login funktioniert während der Umstellung.

Bei aktiviertem SSO übernimmt der Stromplaner Hauptfarbe, Headerfarbe und Firmenlogo aus dem Produktionsportal. Designänderungen werden spätestens nach Ablauf des einminütigen Zwischenspeichers beim nächsten Seitenaufruf sichtbar. Das Portal-Logo erscheint auch im PDF-Druck. Wird SSO ausgeschaltet oder ist das Portal-Design nicht erreichbar, verwendet der Stromplaner sein lokales Design.

Der Stromplaner verwendet die bestehende Apache-Rewrite-Regel für den Einstieg über `/sso` und das Logo über `/portal-logo`. Bei Nginx müssen die Routen auf `sso.php` und `portal-logo.php` zeigen. Nach einem SSO-Fehler und nach der Abmeldung im Stromplaner wird das Passwortformular angezeigt. Beide Anwendungen verwalten ihre Sitzungen und Abmeldungen separat.

## Ziel

Power Planner soll die Planung von Stromverteilungen übersichtlich, nachvollziehbar und effizient gestalten – von kleinen Veranstaltungen bis hin zu komplexen Projekten.

## Lizenz

MIT License