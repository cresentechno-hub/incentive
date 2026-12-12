-- Agent details: IC, address, contact number and bank account (all optional).
-- Run ONCE on the live database (phpMyAdmin > Import) BEFORE uploading the matching code.
-- "Duplicate column name" means it has already been run.

ALTER TABLE `users`
    ADD COLUMN `ic_no`           VARCHAR(20)  DEFAULT NULL COMMENT 'IC or passport no' AFTER `username`,
    ADD COLUMN `contact_no`      VARCHAR(20)  DEFAULT NULL AFTER `ic_no`,
    ADD COLUMN `address`         VARCHAR(500) DEFAULT NULL AFTER `contact_no`,
    ADD COLUMN `bank_name`       VARCHAR(100) DEFAULT NULL AFTER `address`,
    ADD COLUMN `bank_account_no` VARCHAR(30)  DEFAULT NULL AFTER `bank_name`;
