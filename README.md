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

1. Im Stromplaner **Einstellungen → Single Sign-on** öffnen. Die HTTPS-Adresse des Portals und den absoluten Pfad zum privaten Portalordner oberhalb von `public/` eintragen. **Verbindung prüfen und speichern** wählen. Beide Anwendungen laufen auf demselben Webspace. PHP benötigt PDO SQLite ab SQLite 3.35 und Schreibzugriff auf die Portal-Datenbank.
2. Im Produktionsportal unter **System → Dienste → Stromplaner** die im Stromplaner angezeigte **SSO-Rücksprungadresse** speichern. Im Portal unter **Team** die gewünschten Konten für den Stromplaner freigeben.
3. Im Stromplaner unter **Kontozuordnungen** die freigegebenen Portal-Konten mit bestehenden aktiven Stromplaner-Konten verbinden. Danach SSO aktivieren und speichern.

Bestehende Dateikonfigurationen bleiben nutzbar. Wer im Stromplaner dieselbe Portal-Installation über das Frontend speichert, übernimmt die bisherigen Kontozuordnungen.

Bei aktiviertem SSO übernimmt der Stromplaner Hauptfarbe, Headerfarbe und Firmenlogo aus dem Produktionsportal. Änderungen des Portal-Designs werden beim nächsten Seitenaufruf sichtbar. Das Portal-Logo erscheint auch im PDF-Druck. Wird SSO ausgeschaltet oder ist das Portal-Design nicht erreichbar, verwendet der Stromplaner sein lokales Design.

Der Stromplaner verwendet die bestehende Apache-Rewrite-Regel für den Einstieg über `/sso` und das Logo über `/portal-logo`. Bei Nginx müssen die Routen auf `sso.php` und `portal-logo.php` zeigen. Nach einem SSO-Fehler und nach der Abmeldung im Stromplaner wird das Passwortformular angezeigt. Beide Anwendungen verwalten ihre Sitzungen und Abmeldungen separat.

## Ziel

Power Planner soll die Planung von Stromverteilungen übersichtlich, nachvollziehbar und effizient gestalten – von kleinen Veranstaltungen bis hin zu komplexen Projekten.

## Lizenz

MIT License