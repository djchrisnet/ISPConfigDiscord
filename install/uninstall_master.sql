DROP TABLE IF EXISTS `discord_webhook_state`;
DROP TABLE IF EXISTS `discord_webhook`;
DELETE FROM `sys_cron` WHERE `name` = 'cronjob_discord_monitor';
