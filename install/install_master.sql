CREATE TABLE IF NOT EXISTS `discord_webhook` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `sys_userid` int(11) unsigned NOT NULL DEFAULT 1,
  `sys_groupid` int(11) unsigned NOT NULL DEFAULT 1,
  `sys_perm_user` varchar(5) NOT NULL DEFAULT 'riud',
  `sys_perm_group` varchar(5) NOT NULL DEFAULT 'riud',
  `sys_perm_other` varchar(5) NOT NULL DEFAULT '',
  `active` enum('n','y') NOT NULL DEFAULT 'n',
  `webhook_url` varchar(512) NOT NULL DEFAULT '',
  `bot_name` varchar(80) NOT NULL DEFAULT 'ISPConfig Monitor',
  `mention` varchar(80) NOT NULL DEFAULT '',
  `language` varchar(2) NOT NULL DEFAULT 'en',
  `check_services` enum('n','y') NOT NULL DEFAULT 'y',
  `check_raid` enum('n','y') NOT NULL DEFAULT 'y',
  `check_updates` enum('n','y') NOT NULL DEFAULT 'y',
  `check_disk` enum('n','y') NOT NULL DEFAULT 'y',
  `check_mailq` enum('n','y') NOT NULL DEFAULT 'n',
  `check_stale` enum('n','y') NOT NULL DEFAULT 'y',
  `check_ispc` enum('n','y') NOT NULL DEFAULT 'y',
  `notify_recovery` enum('n','y') NOT NULL DEFAULT 'y',
  `reminder_hours` int(11) unsigned NOT NULL DEFAULT 24,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `discord_webhook` (`id`) VALUES (1);

CREATE TABLE IF NOT EXISTS `discord_webhook_state` (
  `server_id` int(11) unsigned NOT NULL,
  `check_key` varchar(64) NOT NULL,
  `state` varchar(20) NOT NULL DEFAULT 'ok',
  `last_notified` int(11) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`server_id`,`check_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tables of an older version are kept by CREATE TABLE IF NOT EXISTS, add missing columns
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'discord_webhook' AND COLUMN_NAME = 'check_ispc') = 0,
  'ALTER TABLE `discord_webhook` ADD COLUMN `check_ispc` enum(''n'',''y'') NOT NULL DEFAULT ''y'' AFTER `check_stale`', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'discord_webhook' AND COLUMN_NAME = 'language') = 0,
  'ALTER TABLE `discord_webhook` ADD COLUMN `language` varchar(2) NOT NULL DEFAULT ''en'' AFTER `mention`', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
