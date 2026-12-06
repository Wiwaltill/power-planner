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

## Ziel

Power Planner soll die Planung von Stromverteilungen übersichtlich, nachvollziehbar und effizient gestalten – von kleinen Veranstaltungen bis hin zu komplexen Projekten.

## Lizenz

MIT License