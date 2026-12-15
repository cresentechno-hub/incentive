-- The Finance role: signs in, sees Quotations, and (with Admin) is the only one who can enter a payment date.
-- Safe to run more than once. Live: phpMyAdmin > the incentive database > Import, BEFORE uploading the matching files.
-- Does nothing once 009 (the roles module) is in, so an Admin's later role changes are never undone.
SET @old := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'name' AND COLUMN_TYPE LIKE 'enum%');

SET @s := IF(@old > 0, 'ALTER TABLE `roles` MODIFY `name` ENUM(''Admin'',''Manager'',''Agent'',''Finance'') NOT NULL', 'DO 0');
PREPARE stmt FROM @s;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT INTO `roles` (`name`, `permissions`)
SELECT 'Finance', '{"quotations": ["read","payment_date"]}' FROM DUAL
WHERE @old > 0 AND NOT EXISTS (SELECT 1 FROM `roles` WHERE `name` = 'Finance');
