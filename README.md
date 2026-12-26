# Power Planner

Für die zusätzliche SAML-Anmeldung und die verbindliche SSO-Pflicht bei aktiver Kopplung gilt der [zentrale SAML-Leitfaden](https://github.com/Wiwaltill/sso/blob/main/integrations/saml.md). Zuerst das Portal mit PHP 8.3+ aktualisieren, anschließend dieses Tool (PHP 8.2+, OpenSSL, DOM, zlib, cURL). Bestehende Kontenzuordnungen und Rollen bleiben erhalten. Lokale Passwortanmeldungen und `local=1` sind bei aktiver Kopplung gesperrt; ohne aktive Kopplung bleibt die lokale Anmeldung verfügbar. Ein Portalausfall aktiviert keinen lokalen Zugang.

Power Planner ist eine webbasierte Anwendung zur Planung und Dokumentation von Stromverteilungen für Veranstaltungen, Produktionen und temporäre Installationen.

## Leitfäden für Entwicklung und Portal-Integration

Für neue Integrationen, die gemeinsame Oberfläche und beauftragte Fremdagenten gelten die zentralen Leitfäden des Produktionsportals:

- [Verbindliche Agentenübergabe und Abnahme](https://github.com/Wiwaltill/sso/blob/main/integrations/AGENT-HANDOFF.md)
- [Integrationsleitfaden](https://github.com/Wiwaltill/sso/blob/main/integrations/README.md)
- [Dienste-Menüs: Layout, Bootstrap-Beispiel und Browser-Abnahme](https://github.com/Wiwaltill/sso/blob/main/integrations/header-menus.md)
- [API-Vertrag v1](https://github.com/Wiwaltill/sso/blob/main/integrations/portal-api-v1.md)

Sie enthalten die verbindlichen Vorgaben zu SSO, Freigaben, Gestaltung, Dienste-Menüs, mobiler Bedienung, Footer, Updater und Abnahme. Vor Änderungen den aktuellen Stand lesen und mit dem Code abgleichen.

## Funktionen

* Projektverwaltung
* Gerätebibliothek mit durchsuchbaren Bootstrap-Auswahllisten und direktem Anlegen von Marken, Kategorien und Anschlüssen
* Stromkreisplanung
* Lastberechnung
* Automatische Einzelgeräteplanung mit aufteilbaren Gruppen und Anschlussgruppierung
* Projektfreigaben für Nutzer
* Öffentliche Web-Freigaben
* PDF-, Excel- und CSV-Export
* QR-Codes für Web-Freigaben
* Rollen- und Benutzerverwaltung
* Projektstatus und Tags
* Mobile Aufbauansicht mit gemeinsamen Häkchen pro Planposition
* Backup & Wiederherstellung
* GitHub-Updater

## Systemanforderungen

* PHP 8+
* MySQL / MariaDB
* Apache oder Nginx

## Installation

1. Das vollständige Projekt hochladen und eine MySQL-/MariaDB-Datenbank anlegen.
2. Den Document Root der Domain auf den Unterordner `public/` setzen. Der Projektstamm ist bewusst gesperrt.
3. `/install` aufrufen und den Administrator erstellen. PHP benötigt Schreibrechte auf `config/`.

### Verzeichnisstruktur

```text
app/         Interner PHP-Code, SAML, Ansichten und Updater
public/      Web-Einstiegspunkte, API und statische Assets (Document Root)
config/      Privates config.php, installed.lock und neutrales Beispiel
database/    Installationsschema
tests/       Automatisierte Prüfungen
```

`uploads/` und gegebenenfalls `backups/` bleiben private Laufzeitverzeichnisse im Projektstamm. Konfiguration, Datenbankverbindung und bestehende Konten behalten ihre bisherigen Werte. URLs wie `/projects`, `/portal-login`, `/api/plan-state` und `/updater` bleiben gleich; **`public` gehört nicht in die öffentliche URL**. Bei einer Installation unter einem URL-Unterpfad diesen Pfad weiterhin auf `public/` abbilden.

### Bestehende Installation einmalig umstellen

Vorher Datenbank und private Dateien sichern. Die neue Fassung vollständig in einen separaten Projektordner hochladen. `config/config.php`, `config/installed.lock` und vorhandene `uploads/` aus der bisherigen Installation übernehmen, ohne private Dateien aus einer anderen Installation zu verwenden. Die Datenbank bleibt dieselbe. Einen vorhandenen `UPDATE_BACKUP_DIR` prüfen: Er muss innerhalb des neuen privaten Projekts liegen. Bisherige externe Sicherungen aufbewahren und bei Bedarf bewusst übernehmen; den Eintrag für den Standardpfad entfernen. Private Update-Sicherungen nicht öffentlich ablegen. Anschließend den bisherigen Domain-/Unterpfad auf den neuen Unterordner `public/` umstellen und Anmeldung, Projekte, Freigaben, Exporte und `/updater` prüfen. Den alten Ordner erst nach erfolgreicher Prüfung über den Serverzugriff entfernen.

**Der bisherige Updater kann die neue Verzeichnisstruktur nicht installieren**, weil seine erlaubten Programmverzeichnisse noch auf die alte Struktur begrenzt sind. Diese einmalige Umstellung erfolgt deshalb manuell. Danach arbeitet der Updater mit `app/` und `public/`. Ein Upload über die bisherige Installation ohne Webroot-Wechsel genügt nicht. Bei Problemen den Document Root auf die unveränderte vorherige Installation zurückstellen; keine Datenbank zurücksetzen.

Für Apache muss `AllowOverride` für die mitgelieferten `.htaccess`-Dateien erlaubt sein. Bei Nginx ausschließlich `public/` als `root` setzen und die bisherigen Extensionless-Routen sowie die API unter diesem Root auf die zugehörigen PHP-Dateien abbilden. Private Verzeichnisse niemals über Aliase veröffentlichen.

## HTTPS und Update-Backups

Den Stromplaner über HTTPS bereitstellen. Bei einem vorgeschalteten Reverse Proxy muss die vertrauenswürdige Serverkonfiguration für HTTPS-Anfragen den PHP-Parameter `HTTPS=on` setzen.

Der integrierte Updater speichert Sicherungen außerhalb des Webroots. Standardmäßig verwendet er `.portal-updater/` im privaten Projektstamm, außerhalb von `public/`. Dieser Ordner enthält auch Statusdateien und die Quarantäne der Hintergrundbereinigung; er kann deshalb bereits bei normalen Seitenaufrufen entstehen. Es werden standardmäßig keine zusätzlichen `stromplaner-backups-*`-Ordner neben der Anwendung angelegt. Falls ein anderer Speicher nötig ist, ausschließlich einen privaten Unterordner innerhalb des Projektordners verwenden und nur dem PHP-Benutzer Zugriff geben. Der Ordner darf nicht unter `public/` liegen. In `config/config.php` kann beispielsweise stehen:

```php
define('UPDATE_BACKUP_DIR', dirname(__DIR__).'/private-updates');
```

Ein ausdrücklich gesetzter `UPDATE_BACKUP_DIR` hat nur dann Vorrang, wenn er innerhalb des privaten Projekts liegt. Externe Altpfade werden nicht mehr für neue Schreibzugriffe akzeptiert. Soll der neue Standard gelten, diesen Eintrag aus der privaten Konfiguration entfernen. Bereits vorhandene externe Backup-Ordner werden nicht automatisch verschoben oder gelöscht. Vor dem Wechsel sicherstellen, dass kein Update läuft, und vorhandene Sicherungen aufbewahren.

Ältere Update-Sicherungen können noch im bisherigen Ordner `backups/` liegen. Die mitgelieferte `.htaccess` sperrt diesen Pfad auf Apache. Bei Nginx den Zugriff im Serverblock sperren und den Pfad bei einer Installation im Unterordner anpassen.

```nginx
location = /backups { deny all; }
location ^~ /backups/ { deny all; }
```

## Optionale Anmeldung über das Produktionsportal

1. Im Stromplaner unter **System → Single Sign-on** die HTTPS-Rücksprungadresse kopieren. Im Produktionsportal unter **System → Dienste koppeln** einen Dienst mit dieser Adresse und der gewünschten Startadresse anlegen.
2. Im Produktionsportal unter **Team → Freigegebene Konten** die gewünschten Konten freigeben.
3. Im Stromplaner Portal-Adresse, Dienst-ID und Kopplungsschlüssel eintragen. Die Anmeldung aktivieren. Freigegebene Konten werden beim Öffnen der Nutzerverwaltung und beim ersten Portal-Login automatisch mit der Rolle **Nutzer** angelegt. Unter **Nutzer** kannst du ihre Rolle ändern. Bereits manuell zugeordnete lokale Konten behalten ihre bisherige Zuordnung.

Bei aktivem SSO öffnet `/login` das Portal. Bei aktiver Kopplung ist das lokale Passwortformular gesperrt, auch mit `local=1`. Firmenname, Logo, Farben und Darstellungsstandard können optional vom Portal übernommen werden. Eine im Browser gewählte Darstellung hat Vorrang.

Bei bestehender Kopplung werden neue Konten im Produktionsportal freigegeben. Bei aktivem SSO bietet das Menü **Dienste** einen direkten Weg zum Portal. Nach der SSO-Anmeldung zeigt es zusätzlich die für das Portalkonto verfügbaren Dienste.

Für die Kopplung braucht der Stromplaner HTTPS, PHP ab 8.2 mit cURL und ausgehenden HTTPS-Zugriff auf den öffentlichen DNS-Namen des Portals. Bei Nginx muss `/portal-login` auf `portal-login.php` verweisen. Die Kopplung enthält Zugangsdaten und ist vom Anwendungsbackup ausgenommen.

## Ziel

Power Planner soll die Planung von Stromverteilungen übersichtlich, nachvollziehbar und effizient gestalten – von kleinen Veranstaltungen bis hin zu komplexen Projekten.

## Lizenz

MIT License
## Mobile Aufbauansicht

Im Projekt öffnet **Aufbau** die Handyansicht. Sie zeigt Geräte nach Stromkreis und Phase mit Anzahl, Leistung, Spannung und Bemerkungen. Nutzer mit Bearbeitungsrechten können Positionen für das gesamte Team abhaken. Häkchen werden ohne Seitenneuladen gespeichert; Karte und Fortschrittszähler aktualisieren sich nach erfolgreichem Speichern. Ohne JavaScript funktioniert weiterhin das normale Formular. Änderungen an einer Position oder ihrem Stromkreis machen das Häkchen ungültig. Mit **Aktualisieren** wird der aktuelle Teamstand geladen; eine Offline-Nutzung ist nicht vorgesehen.

Aufbau-Häkchen sind im Anwendungsbackup enthalten. Die zusätzliche Tabelle wird bei bestehenden Installationen automatisch angelegt. Bei manuellen Nginx-Routen auch `/setup` und `/api/plan-state` auf die entsprechenden PHP-Dateien abbilden.

Die Funktionstests für die Aufbau-Häkchen laufen mit PHP 8.2+ und `pdo_sqlite`:

```sh
php tests/plan-setup.php
```

## Automatisch planen

Neben **Automatisch verteilen** steht in der Stromplanung **Automatisch planen** zur Verfügung. Beide Aktionen betreffen den ausgewählten Stromkreis. Verteilen verschiebt vorhandene Gruppen als Ganzes. Planen berücksichtigt jedes Gerät einzeln und darf Stückzahlen auf mehrere Phasen aufteilen. Gleichartige Positionen mit identischen Gerätedaten und Bemerkungen werden je Phase zusammengefasst.

Die Vorschau zeigt Last, Stückzahl und Anschlüsse pro Phase. Der Planer vergleicht mehrere Verteilungen: Er bevorzugt zuerst die geringste Überlastung, anschließend möglichst wenig gemischte Anschlussarten pro Phase und danach eine gleichmäßige Last. Eine Anschlussart darf auf mehreren Phasen liegen; dies zählt nicht als Mischung. Für bis zu drei bekannte Anschlussarten werden auch getrennte Phasenzuordnungen geprüft. Größere Phasenunterschiede sind zugunsten reiner Anschlüsse möglich. Es handelt sich um eine Heuristik, nicht um eine Garantie für die mathematisch beste Lösung.

Ein Vorschlag mit überschrittener Stromgrenze kann nicht übernommen werden. Fehlende Anschlussdaten werden angezeigt und ohne Anschlusspräferenz eingeplant. Die Aktion unterstützt bis zu 10.000 Einzelgeräte pro Stromkreis. Vor dem Übernehmen wird geprüft, ob der Vorschau noch der aktuelle Plan zugrunde liegt. Geänderte oder zusammengefasste Positionen verlieren ihre Aufbau-Häkchen.

Anschlüsse werden beim Hinzufügen eines Geräts im Projekt gespeichert und bei Projektimporten, Exporten und Kopien mitgeführt. Bestehende Planpositionen übernehmen beim Update einmalig den Anschluss ihres noch vorhandenen Bibliotheksgeräts; ohne diese Zuordnung bleibt er unbekannt. Für manuell konfigurierte Nginx-Routen auch `/api/auto-plan` auf `api/auto-plan.php` abbilden.

```sh
php tests/auto-planner.php
```

## Projektarchiv und Suche

Archivierte Projekte stehen auf der eigenen Seite **Archiv** in der Hauptnavigation. Dort lassen sie sich durchsuchen, öffnen und mit Verwaltungsrechten reaktivieren. Auf der Projektstartseite zeigt die Suche passende aktive und archivierte Projekte; archivierte Treffer erscheinen separat als **Treffer im Archiv**. Ohne Suchbegriff bleiben sie auf der Startseite ausgeblendet. Beide Suchen berücksichtigen Name, Kunde, Techniker, Besitzer und Tags und zeigen nur Projekte mit eigener Berechtigung. Gelöschte Projekte bleiben im Papierkorb.

Bei manuellen Nginx-Routen `/archive` auf `archive.php` abbilden.

## Grafische Freigabe und Druck

Die öffentliche Web-Freigabe zeigt alle Stromkreise mit drei Phasenkarten, Lastbalken, Stromstärke, Leistung, Anschlüssen und Geräteblöcken. Die Darstellung bleibt schreibgeschützt. Die Ansicht prüft alle drei Sekunden automatisch auf Änderungen und aktualisiert Bildschirm- und Druckdaten nur bei einem neuen Stand. In inaktiven Tabs und während des Druckens pausieren die Abrufe. Nach Verbindungsfehlern wird automatisch erneut versucht; bei entzogener Freigabe oder geändertem Passwortschutz werden die bisherigen Projektdaten ausgeblendet. **Aktualisieren** bleibt zusätzlich verfügbar. Passwortschutz, Ablaufdatum und Deaktivierung gelten weiterhin. Die grafischen Phasenkarten werden auch in der Druck-/PDF-Ansicht verwendet, gefolgt von der vollständigen Geräteliste mit Anschlüssen und Bemerkungen; Lastsummen berücksichtigen die jeweilige Gerätespannung. Lange Pläne dürfen über mehrere Druckseiten laufen.

## Bedienung ohne Seitenneuladen

Die normale Navigation und Formularaktionen auf Projekte, Archiv, Projekt, Geräte, Team, Profil, System, Papierkorb, Aufbau und öffentlicher Freigabe laden ihre Inhalte asynchron. Bestehende API-Aktionen bleiben erhalten. Bestätigungsdialoge, Dateiimporte, Browser-Zurück und der aktive Projekt-Reiter werden berücksichtigt. Bei Netzwerk- oder Serverfehlern bleibt die bisherige Ansicht erhalten. Ohne JavaScript funktionieren Links und klassische Formulare weiter. Anmeldung/Abmeldung, Downloads und Wartungsseiten wie Backup und Updater behalten ihren normalen Ablauf.

```sh
php tests/phase-overview.php
```

## Direkter PDF-Download

Die PDF-Schaltflächen im Editor und in der Web-Freigabe erzeugen eine eigenständige PDF-Datei zum Herunterladen, ohne Browser-Druckdialog. Die Ausgabe enthält keine automatischen Browser-Kopf-/Fußzeilen, Seiten-URL oder Browser-Seitenmarkierungen. Die Geräteliste beginnt immer auf einer neuen Seite nach der grafischen Übersicht – bei einer einseitigen Übersicht also auf Seite 2. Lange Grafiken und Tabellen werden ohne Abschneiden auf weitere Seiten verteilt.

Die Erzeugung läuft lokal im Browser mit der gebündelten jsPDF-Version und eingebetteten Roboto-Schriften; Projektdaten werden dabei an keinen externen PDF-Dienst gesendet. Firmenlogos werden über den berechtigungsgeprüften Endpunkt `/pdf-logo` vom konfigurierten Portal geladen. Dieser akzeptiert keine frei übergebene Bild-URL. Die Regeln für öffentlichen Link, Passwort und Ablaufdatum gelten auch für diesen Abruf. Bei manuellen Nginx-Routen `/pdf-logo` auf `pdf-logo.php` abbilden. Für Updates auch die neuen Dateien unter `assets/fonts/` und `assets/js/vendor/` mit ausliefern.

Quellen und Lizenzen: jsPDF 4.2.1 (MIT, https://github.com/parallax/jsPDF; Paketintegrität beim Übernehmen geprüft), Roboto Regular/Bold (Apache 2.0, https://github.com/googlefonts/roboto-2). Die Lizenztexte liegen neben den jeweiligen Dateien.

### Nutzerrollen

- **Nutzer:** alle aktiven Projekte sehen und bearbeiten; alle archivierten Projekte sehen. Freigaben und Löschen bleiben Verwaltungs- bzw. Besitzerrechte.
- **Freelancer:** bisherige Nutzerrechte: eigene Projekte und ausdrücklich freigegebene Projekte, entsprechend deren Berechtigung. Neue lokale und SSO-Konten starten als Freelancer.
- **Admin:** Zugriff auf alle Projekte, Archiv, Papierkorb und Teamverwaltung.

Bestehende Nutzerkonten bleiben Nutzer und erhalten damit die erweiterten Rechte. Die Datenbank ergänzt die Rolle Freelancer automatisch, ohne Konten umzubenennen. Archivierte Projekte bleiben schreibgeschützt bis zur Reaktivierung.

Das Dienste-Menü übernimmt alle vom Portal für das angemeldete Konto bestätigten HTTPS-Dienste. Es lädt die Freigaben spätestens nach 60 Sekunden beim nächsten Seitenaufruf neu. Bei fehlendem, abgelaufenem oder abgelehntem Dienste-Zugang erneuert der Stromplaner diesen beim nächsten Seitenaufruf automatisch über SSO und kehrt danach zur geöffneten Seite zurück. Bei bestehender Portal-Anmeldung ist kein manueller Klick nötig. Nach fehlgeschlagenen Versuchen verhindert eine zehnminütige Pause Weiterleitungsschleifen. Lokale Konten ohne Portalzuordnung bleiben davon unberührt. Die Bestätigung muss mit demselben Konto erfolgen.

## Einheitlicher Portal-Updater

Dieses Tool verwendet denselben lokal gebündelten Updater-Kern wie Produktionsportal, Stromplaner, Production Cloud, vCard CMS und Tourlabel Creator. Einmalig alle neuen Programmdateien hochladen; danach den Updater über **Updates** öffnen. Es werden ausschließlich veröffentlichte stabile GitHub-Releases aus dem eigenen festen Projekt-Repository verwendet. Ein Push auf `main` allein stellt kein installierbares Release bereit.

- **Auf Updates prüfen** lädt Release, stabile Versionsnummer, Hinweise und den zum Tag gehörenden Commit. Eine Installation lädt ausschließlich das ZIP dieses geprüften Commits. Hat sich das Release zwischen Prüfung und Installation geändert, ist eine erneute Prüfung nötig.
- **Release installieren** fragt im Portaldesign nach Bestätigung, prüft ZIP-Pfade, Größen, erforderliche Programmdateien, PHP-Mindestversion und Versionsdatei. Vor dem Austausch wird der betroffene alte Code privat gesichert. Konfiguration, Datenbanken, Uploads und lokale Backups werden nicht aus dem Release übernommen.
- Bei Schreibfehlern wird der alte Code automatisch wiederhergestellt. Ein abgebrochener Updatevorgang sperrt die normalen Seiten; Anmeldung und Updater bleiben für die Wiederherstellung erreichbar. **Vorherigen Code wiederherstellen** setzt nur den letzten beziehungsweise unterbrochenen Code-Schritt zurück, niemals Nutzdaten oder Datenbankänderungen. Code-Backups lassen sich herunterladen. Ältere Stromplaner-Backups im bisherigen Format bleiben im privaten Backup-Ordner zur manuellen Wiederherstellung erhalten.
- Versionsprüfung und Statusanzeigen funktionieren asynchron mit Meldungen und Fortschrittsanzeige. Nach Installation oder Wiederherstellung wird die Updateansicht neu geladen, damit sie den tatsächlich installierten Code verwendet. Keine Installation oder Hintergrundaktualisierung ohne ausdrückliche Bestätigung.

Voraussetzungen: PHP 8.2+, ZipArchive, HTTPS-Zugriff auf GitHub (cURL oder HTTPS-Streams) und Schreibrechte für Programmdateien und den privaten Update-Ordner. Zertifikatsprüfung bleibt aktiv. Vor produktiven Updates zusätzlich Datenbank und Nutzdaten mit dem eigenen Backup-Verfahren sichern. Beim vCard CMS wird weiterhin die vorhandene Datensicherung vor dem Codeaustausch erstellt. Neue Datenbankmigrationen werden durch eine Code-Rücksetzung nicht rückgängig gemacht.

Release-Erstellung: Die Versionsnummer im Manifest muss dem stabilen Tag entsprechen (`1.2`, `v1.2.0` und `1.2.0` werden zu `1.2.0` normalisiert). Produktionsportal, Stromplaner und Production Cloud verwenden `portal-version.json`; vCard CMS verwendet weiter `public/includes/version.json`. Ein Release muss den gemeinsamen Kern inklusive Browserdatei sowie alle app-spezifischen Einstiegspunkte enthalten. Private Laufzeitdateien gehören niemals in das Release. Die neuen Manifeste starten beim vorhandenen Stromplaner-Stand 2.0.0, bei SSO und Production Cloud als Updater-Basis bei 1.0.0; sie erklären keinen älteren, noch nicht gebündelten GitHub-Stand automatisch zum installierbaren Update.

Private Status- und Backup-Pfade liegen innerhalb des jeweiligen Projekts außerhalb von `public/`: Produktionsportal und Stromplaner standardmäßig `.portal-updater/`; Production Cloud im privaten projektinternen `storage` oder andernfalls `.portal-updater/` im Projektstamm; Tourlabel Creator und Rider Generator `storage/.portal-updater/`; vCard CMS im privaten `data/`-Ordner. Keine automatischen Geschwisterordner anlegen. Statusdateien und Backups nicht öffentlich ausliefern und bei manueller Aktualisierung erhalten.

Footer und Updates verwenden gemeinsame Vorlagen in `portal-updater/`: Copyright, GitHub und für Admins Updates. Der Footer führt keine Release-Abfragen durch und zeigt keine ungeprüfte „Aktuell“-Plakette. Die Versionsanzeige steht ausschließlich auf der Update-Seite. Der alte vCard-Updater wurde entfernt; beim ersten Update wird seine Datei ebenfalls mitgesichert und gelöscht.

## Lokale Anmeldung

Bei der lokalen Anmeldung kannst du E-Mail-Adresse oder Benutzername verwenden. Einen optionalen lokalen Benutzernamen legst du unter **Profil / Mein Konto** fest (3–64 Zeichen aus a–z, 0–9, Punkt, Bindestrich oder Unterstrich). Bestehende Konten behalten ihre E-Mail-Anmeldung. Der lokale Benutzername ist unabhängig vom Portal-Konto; SSO-Konten melden sich weiterhin über das Produktionsportal an.

## Suchmaschinen und geschützte Bereiche

Login, Einrichtung, SSO-Einstiege und interne Verwaltungsbereiche senden `X-Robots-Tag: noindex, nofollow`, auch bei Weiterleitungen und Fehlerantworten. Dies ersetzt keine Zugriffskontrolle. Keine zusätzliche Crawl-Sperre per `robots.txt` setzen, damit Suchmaschinen den Header lesen können. Bereits indexierte URLs werden erst nach erneutem Crawlen entfernt.

Öffentliche Projektfreigaben (`public-project.php`) und deren Logo-Ressource (`pdf-logo.php`) erhalten diese neue Indexierungssperre nicht. Ihr bestehender Zugriffsschutz bleibt erhalten.

## Automatische Bereinigung nach Uploads

Nach einem vollständig übertragenen und zweimal geprüften Programmstand läuft eine gedrosselte Hintergrundbereinigung. Nachweislich veralteter, unveränderter Programmcode wird außerhalb des Webroots gesichert; Nutzdaten und Konfiguration bleiben geschützt. Unbekannte Dateien werden nur privat protokolliert. Beim ersten Durchlauf entsteht zunächst die Ausgangsbasis. Das mitgelieferte `app/portal-updater/program-files.php` beim Upload mit übertragen. [Betrieb und Entwicklungsregeln](https://github.com/Wiwaltill/sso/blob/main/integrations/background-cleanup.md).

## Geführte Portal-Einrichtung

Unter **Portal verbinden – Schritt für Schritt** genügt die Portal-Adresse. Ein Portaladministrator bestätigt im neuen Tab die Verbindung und bei einem neuen Dienst die persönlichen Freigaben. Danach die Verbindung im Tool übernehmen, Kontozuordnungen und Adminrechte prüfen und SSO ausdrücklich aktivieren. Vorhandene Kopplungen, Dienst-IDs und Freigaben bleiben erhalten; die manuelle Einrichtung bleibt verfügbar. [Gemeinsamer Ablauf und Integrationsvertrag](https://github.com/Wiwaltill/sso/blob/main/integrations/guided-pairing.md).
