-- Repair: 1.2.0 could skip steps 1 and 2 if the tables already existed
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
