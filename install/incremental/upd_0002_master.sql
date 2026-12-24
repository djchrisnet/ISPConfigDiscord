-- Re-runnable: adds the column only if it is missing
SET @ddl = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'discord_webhook' AND COLUMN_NAME = 'language') = 0,
  'ALTER TABLE `discord_webhook` ADD COLUMN `language` varchar(2) NOT NULL DEFAULT ''en'' AFTER `mention`', 'DO 0');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
