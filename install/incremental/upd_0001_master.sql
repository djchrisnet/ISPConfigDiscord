ALTER TABLE `discord_webhook` ADD COLUMN `check_ispc` enum('n','y') NOT NULL DEFAULT 'y' AFTER `check_stale`;
