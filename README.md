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

1. Im Portal als technische Rücksprungadresse des Stromplaners die öffentliche HTTPS-Adresse mit `/sso` hinterlegen, zum Beispiel `https://stromplaner.example.org/sso`. Bei einem Unterordner muss dieser in der Adresse enthalten sein.
2. `config/portal-sso.example.php` in eine private Datei außerhalb des Webroots kopieren. In `portal_path` den absoluten Pfad zum Portalverzeichnis oberhalb von `public/` eintragen. Beide Anwendungen müssen auf demselben Webspace laufen. PHP braucht Zugriff auf den privaten Portalcode und Schreibzugriff auf die Portal-SQLite.
3. In der privaten Datei unter `accounts` die Portal-Benutzer-IDs den IDs vorhandener Stromplaner-Konten zuordnen. Beispielsweise verknüpft `7 => 42` Portal-Konto 7 mit Stromplaner-Konto 42. Das Portal-Konto braucht die Stromplaner-Freigabe. Die Rolle ergibt sich aus dem aktiven Stromplaner-Konto.
4. Den Pfad zur privaten Datei in der bestehenden `config/config.php` eintragen.

```php
define('PORTAL_SSO_CONFIG', '/privater/pfad/stromplaner-sso.php');
```

5. Im Stromplaner als Administrator **Einstellungen → Single Sign-on** öffnen, die Anmeldung über das Produktionsportal aktivieren und speichern.

Bei aktiviertem SSO übernimmt der Stromplaner Hauptfarbe, Headerfarbe und Firmenlogo aus dem Produktionsportal. Änderungen des Portal-Designs werden beim nächsten Seitenaufruf sichtbar. Das Portal-Logo erscheint auch im PDF-Druck. Wird SSO ausgeschaltet oder ist das Portal-Design nicht erreichbar, verwendet der Stromplaner sein lokales Design.

Der Stromplaner verwendet die bestehende Apache-Rewrite-Regel für den Einstieg über `/sso` und das Logo über `/portal-logo`. Bei Nginx müssen die Routen auf `sso.php` und `portal-logo.php` zeigen. Nach einem SSO-Fehler und nach der Abmeldung im Stromplaner wird das Passwortformular angezeigt. Beide Anwendungen verwalten ihre Sitzungen und Abmeldungen separat.

## Ziel

Power Planner soll die Planung von Stromverteilungen übersichtlich, nachvollziehbar und effizient gestalten – von kleinen Veranstaltungen bis hin zu komplexen Projekten.

## Lizenz

MIT License