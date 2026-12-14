-- A Manager's own payment-date % for one deal (empty = the default for the number of days). Safe to run more than once.
-- Live: phpMyAdmin > the incentive database > Import, after 006 and BEFORE uploading the matching files.
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'deals' AND COLUMN_NAME = 'incentive_rate') = 0,
    'ALTER TABLE `deals` ADD COLUMN `incentive_rate` DECIMAL(10,4) DEFAULT NULL, ADD COLUMN `incentive_rate_by` INT UNSIGNED DEFAULT NULL, ADD COLUMN `incentive_rate_at` DATETIME DEFAULT NULL', 'DO 0');
PREPARE stmt FROM @s;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;