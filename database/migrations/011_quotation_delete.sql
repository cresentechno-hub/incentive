-- Deleting a quotation on the Quotations page. A deleted quotation is hidden for good: the daily import
-- from the Job Order system no longer brings it back. Safe to run more than once.
-- Live: phpMyAdmin > the incentive database > Import, after 010 and BEFORE uploading the matching files.
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'job_quotations' AND COLUMN_NAME = 'deleted_at') = 0,
    'ALTER TABLE `job_quotations` ADD COLUMN `deleted_at` DATETIME DEFAULT NULL COMMENT ''deleted here by a user: the import never brings it back'', ADD COLUMN `deleted_by` INT UNSIGNED DEFAULT NULL', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
