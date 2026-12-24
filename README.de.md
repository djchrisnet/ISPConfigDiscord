# Discord Monitoring für ISPConfig

[English version](README.md)

Sendet Meldungen des ISPConfig Monitorings per Webhook in einen Discord Kanal. Die Extension nutzt die Daten, die das ISPConfig Monitoring ohnehin sammelt, und deckt alle Server eines Multiserver Setups ab.

## Prüfungen

* Dienste offline (Web, FTP, SMTP, POP3, IMAP, DNS, MySQL/MariaDB, MongoDB)
* Software Raid Probleme und Resync
* Verfügbare Betriebssystem Updates
* Festplatte fast voll
* Mail Queue staut sich (optional)
* Server liefert keine Monitoring Daten mehr
* Neue ISPConfig Version verfügbar

Gemeldet wird nur bei Statuswechsel. Erinnerungen und Entwarnungen sind optional.

Sprachen: Englisch, Deutsch, Französisch, Spanisch, Italienisch, Niederländisch, Portugiesisch, Polnisch. Die Übersetzungen außer Englisch und Deutsch wurden noch nicht von Muttersprachlern geprüft, Korrekturen sind willkommen. Die Sprache der Meldungen wird in den Einstellungen gewählt, das Panel folgt der Sprache des Benutzers. Fehlende Übersetzungen fallen auf Englisch zurück.

## Voraussetzungen

* ISPConfig 3.3.3 oder neuer (getestet bis 3.4.1)
* PHP cURL Erweiterung
* Installation auf dem Master Server (oder Single Server)

## Installation

```
unzip ISPConfigDiscord-1.2.2.zip -d /usr/local/ispconfig/extensions/
ispc extension enable discord
```

Danach das Panel neu laden und **System > System > Discord Monitoring** öffnen:

1. In Discord einen Webhook anlegen: Kanaleinstellungen > Integrationen > Webhooks > Neuer Webhook, URL kopieren.
2. URL eintragen, Extension aktivieren und die Prüfungen wählen.
3. Speichern und **Testnachricht senden** klicken.

## Erwähnungen

Das Feld Erwähnung akzeptiert `@here`, `@everyone` oder eine Rolle als `<@&ROLLEN_ID>`.

* `@everyone` benachrichtigt alle Mitglieder des Kanals, `@here` nur die, die gerade online sind.
* Rollen ID: Entwicklermodus aktivieren (Benutzereinstellungen > Erweitert), dann Rechtsklick auf die Rolle > Rollen ID kopieren.
* Die Rolle muss erwähnbar sein, oder der Webhook braucht die Berechtigung, alle Rollen zu erwähnen.

## Update

```
unzip -o ISPConfigDiscord-1.2.2.zip -d /usr/local/ispconfig/extensions/
ispc extension enable discord
```

Einstellungen bleiben erhalten, Datenbank Migrationen laufen automatisch.

## Deinstallation

```
ispc extension uninstall discord
```

Entfernt alle Dateien und Datenbanktabellen.

## Hinweise

* Die Prüfungen laufen alle 5 Minuten über den ISPConfig Cron.
* Nicht zugestellte Meldungen bleiben erhalten und werden erneut versucht. Lehnt Discord den Webhook ab (HTTP 401, 403, 404), pausiert der Versand 24 Stunden. Eine neue URL oder eine erfolgreiche Testnachricht beendet die Pause.
* Der Extension Installer im Panel zeigt nur Extensions aus dem offiziellen Repository. Den Status zeigt `ispc extension list`.
* Manueller Lauf: `php /usr/local/ispconfig/server/cron_debug.php --cronjob=950-discord_monitor.inc.php`
