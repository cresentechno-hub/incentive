-- Payment-date incentive. Safe to run more than once.
-- Live: phpMyAdmin > the incentive database > Import, BEFORE uploading the matching files.

-- 1. Payment date on a quotation (entered by a Manager; the daily import never touches these columns).
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'job_quotations' AND COLUMN_NAME = 'payment_date') = 0,
    'ALTER TABLE `job_quotations` ADD COLUMN `payment_date` DATE DEFAULT NULL, ADD COLUMN `payment_set_by` INT UNSIGNED DEFAULT NULL, ADD COLUMN `payment_set_at` DATETIME DEFAULT NULL', 'DO 0');
PREPARE stmt FROM @s;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. A new kind of rule.
ALTER TABLE `incentive_rules` MODIFY `rule_type` ENUM('flat','percentage','tier','payment') NOT NULL;

-- 3. What each ledger entry was worked out from.
SET @s := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'agent_incentives' AND COLUMN_NAME = 'days_to_payment') = 0,
    'ALTER TABLE `agent_incentives` ADD COLUMN `rate_value` DECIMAL(10,4) DEFAULT NULL, ADD COLUMN `base_amount` DECIMAL(15,2) DEFAULT NULL, ADD COLUMN `days_to_payment` INT DEFAULT NULL', 'DO 0');
PREPARE stmt FROM @s;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 4. The two rules. min/max are DAYS from the order posting date to the payment date.
INSERT INTO `incentive_rules` (`name`, `description`, `rule_type`, `target_metric`, `rate_value`, `min_threshold`, `max_threshold`, `start_date`, `is_active`)
SELECT 'Paid within 60 days', 'Client paid within 60 days of the order posting date', 'payment', 'deal_value', 2.0000, 0, 60, '2024-01-01', 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `incentive_rules` WHERE `rule_type` = 'payment' AND `min_threshold` = 0);

INSERT INTO `incentive_rules` (`name`, `description`, `rule_type`, `target_metric`, `rate_value`, `min_threshold`, `max_threshold`, `start_date`, `is_active`)
SELECT 'Paid after 60 days', 'Client paid more than 60 days after the order posting date', 'payment', 'deal_value', 0.4500, 61, NULL, '2024-01-01', 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `incentive_rules` WHERE `rule_type` = 'payment' AND `min_threshold` > 0);
