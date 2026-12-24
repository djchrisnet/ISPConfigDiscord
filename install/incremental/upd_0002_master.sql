ALTER TABLE `discord_webhook` ADD COLUMN `language` varchar(2) NOT NULL DEFAULT 'en' AFTER `mention`;
