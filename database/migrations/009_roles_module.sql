-- Roles module: Admin can add, change and remove roles. Safe to run more than once.
-- Live: phpMyAdmin > the incentive database > Import, after 008 and BEFORE uploading the matching files.

-- a role name is no longer limited to the four built-in words
ALTER TABLE `roles` MODIFY `name` VARCHAR(50) NOT NULL;

SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'is_system') = 0,
    'ALTER TABLE `roles` ADD COLUMN `description` VARCHAR(255) DEFAULT NULL AFTER `name`, ADD COLUMN `is_system` TINYINT(1) NOT NULL DEFAULT 0 AFTER `description`', 'DO 0');
PREPARE stmt FROM @s;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Admin, Manager and Agent are built in: their access is fixed in the program and they cannot be changed or removed
UPDATE `roles` SET `is_system` = 1 WHERE `name` IN ('Admin', 'Manager', 'Agent');
UPDATE `roles` SET `description` = 'Full access to everything.' WHERE `name` = 'Admin' AND `description` IS NULL;
UPDATE `roles` SET `description` = 'Approves deals, runs calculations and creates payout batches.' WHERE `name` = 'Manager' AND `description` IS NULL;
UPDATE `roles` SET `description` = 'Logs own deals and sees own earnings.' WHERE `name` = 'Agent' AND `description` IS NULL;

-- Finance becomes an ordinary editable role: it may see quotations and enter payment dates
UPDATE `roles` SET `permissions` = '{"allow": ["quotations.view", "quotations.payment_date"]}',
       `description` = COALESCE(`description`, 'Sees quotations and enters the date each client paid.')
 WHERE `name` = 'Finance' AND JSON_EXTRACT(`permissions`, '$.allow') IS NULL;
