# Discord Monitoring for ISPConfig

[Deutsche Version](README.de.md)

Sends ISPConfig monitoring alerts to a Discord channel via webhook. It uses the data the built-in ISPConfig monitor already collects and covers every server of a multiserver setup.

## Checks

* Services offline (web, FTP, SMTP, POP3, IMAP, DNS, MySQL/MariaDB, MongoDB)
* Software RAID problems and resyncs
* Available OS updates
* Low disk space
* Mail queue congestion (optional)
* Server no longer delivers monitoring data
* New ISPConfig version available

Messages are sent on state changes only. Reminders and recovery messages are optional.

Languages: English, German, French, Spanish, Italian, Dutch, Portuguese, Polish. Translations other than English and German have not yet been reviewed by native speakers, corrections are welcome. The message language is set on the settings page, the panel follows the user language. Missing translations fall back to English.

## Requirements

* ISPConfig 3.3.3 or newer (tested up to 3.4.1p1)
* PHP cURL extension
* Install on the master server (or single server)

## Installation

```
unzip ISPConfigDiscord-1.2.2.zip -d /usr/local/ispconfig/extensions/
ispc extension enable discord
```

Then reload the panel and open **System > System > Discord Monitoring**:

1. Create a webhook in Discord: channel settings > Integrations > Webhooks > New Webhook, copy the URL.
2. Paste the URL, enable the extension and choose the checks.
3. Save and click **Send test message**.

## Mentions

The mention field accepts `@here`, `@everyone` or a role as `<@&ROLE_ID>`.

* `@everyone` notifies all members of the channel, `@here` only those who are online.
* Role ID: enable developer mode (User Settings > Advanced), then right click the role > Copy Role ID.
* The role must be mentionable, or the webhook needs the permission to mention all roles.

## Update

```
unzip -o ISPConfigDiscord-1.2.2.zip -d /usr/local/ispconfig/extensions/
ispc extension enable discord
```

Settings are kept, database migrations are applied automatically.

## Uninstall

```
ispc extension uninstall discord
```

Removes all files and database tables.

## Notes

* Checks run every 5 minutes via the ISPConfig cron.
* Undelivered alerts are kept and retried. If Discord rejects the webhook (HTTP 401, 403, 404), sending pauses for 24 hours. A new URL or a successful test message ends the pause.
* The panel's Extension Installer lists only extensions from the official repository. Use `ispc extension list` to see the status.
* Manual run: `php /usr/local/ispconfig/server/cron_debug.php --cronjob=950-discord_monitor.inc.php`
