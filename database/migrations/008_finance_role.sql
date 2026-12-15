-- The Finance role: signs in, sees Quotations, and (with Admin) is the only one who can enter a payment date.
-- Safe to run more than once. Live: phpMyAdmin > the incentive database > Import, BEFORE uploading the matching files.
ALTER TABLE `roles` MODIFY `name` ENUM('Admin','Manager','Agent','Finance') NOT NULL;

INSERT INTO `roles` (`name`, `permissions`)
SELECT 'Finance', '{"quotations": ["read","payment_date"]}' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `roles` WHERE `name` = 'Finance');