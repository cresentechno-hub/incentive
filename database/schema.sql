-- ============================================================
-- Agent & Salesperson Incentive Management System
-- Database Schema — MySQL 8.0+ / MariaDB 10.4+
-- Local dev: run public/setup.php once to create DB, import schema, and seed demo users.
-- Production: import this file (or a clean dump) via phpMyAdmin, then create the admin user.
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET NAMES utf8mb4;

-- ── Roles ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `roles` (
    `id`          TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name`        VARCHAR(50) NOT NULL UNIQUE,
    `description` VARCHAR(255) DEFAULT NULL,
    `is_system`   TINYINT(1) NOT NULL DEFAULT 0,
    `permissions` JSON,
    `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Users ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
    `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `role_id`       TINYINT UNSIGNED NOT NULL,
    `team_id`       INT UNSIGNED DEFAULT NULL,
    `name`          VARCHAR(100) NOT NULL,
    `email`         VARCHAR(150) NOT NULL UNIQUE,
    `username`      VARCHAR(50) DEFAULT NULL UNIQUE,
    `ic_no`           VARCHAR(20)  DEFAULT NULL COMMENT 'IC or passport no',
    `contact_no`      VARCHAR(20)  DEFAULT NULL,
    `address`         VARCHAR(500) DEFAULT NULL,
    `bank_name`       VARCHAR(100) DEFAULT NULL,
    `bank_account_no` VARCHAR(30)  DEFAULT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `status`        ENUM('active','inactive') DEFAULT 'active',
    `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE RESTRICT,
    INDEX `idx_email` (`email`),
    INDEX `idx_role`  (`role_id`),
    INDEX `idx_team`  (`team_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Teams ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `teams` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name`       VARCHAR(100) NOT NULL,
    `manager_id` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`manager_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `users`
    ADD CONSTRAINT `fk_users_team` FOREIGN KEY (`team_id`) REFERENCES `teams`(`id`) ON DELETE SET NULL;

-- A user can be in several teams. users.team_id above is no longer used.
CREATE TABLE IF NOT EXISTS `user_teams` (
    `user_id` INT UNSIGNED NOT NULL,
    `team_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`user_id`, `team_id`),
    INDEX `idx_user_teams_team` (`team_id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`team_id`) REFERENCES `teams`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Job Order companies whose quotations are private to a team.
CREATE TABLE IF NOT EXISTS `team_companies` (
    `team_id` INT UNSIGNED NOT NULL,
    `company` VARCHAR(50)  NOT NULL,
    PRIMARY KEY (`team_id`, `company`),
    FOREIGN KEY (`team_id`) REFERENCES `teams`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Deals ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `deals` (
    `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `agent_id`        INT UNSIGNED NOT NULL,
    `client_name`     VARCHAR(150) NOT NULL,
    `product_service` VARCHAR(100) DEFAULT NULL,
    `deal_value`      DECIMAL(15,2) NOT NULL,
    `closing_date`    DATE NOT NULL,
    `status`          ENUM('Pending','Approved','Rejected','Paid') DEFAULT 'Pending',
    `notes`           TEXT DEFAULT NULL,
    `approved_by`     INT UNSIGNED DEFAULT NULL,
    `approved_at`     DATETIME DEFAULT NULL,
    `incentive_rate`    DECIMAL(10,4) DEFAULT NULL COMMENT 'Manager''s own payment-date % for this deal',
    `incentive_rate_by` INT UNSIGNED DEFAULT NULL,
    `incentive_rate_at` DATETIME DEFAULT NULL,
    `created_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`agent_id`)    REFERENCES `users`(`id`) ON DELETE RESTRICT,
    FOREIGN KEY (`approved_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_agent`        (`agent_id`),
    INDEX `idx_status`       (`status`),
    INDEX `idx_closing_date` (`closing_date`),
    INDEX `idx_period`       (`agent_id`, `closing_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Quotations copied daily from the Job Order system (see migrations/001) ──
CREATE TABLE IF NOT EXISTS `job_quotations` (
    `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `company`         VARCHAR(50)  NOT NULL COMMENT 'the name given in JOBORDER_SOURCES',
    `quotation_no`    VARCHAR(50)  NOT NULL,
    `client_name`     VARCHAR(150) NOT NULL,
    `subject`         VARCHAR(255) NOT NULL DEFAULT '',
    `invoice_no`      VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'comma separated; empty until invoiced',
    `quotation_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `created_date`    DATE DEFAULT NULL COMMENT 'job order created date',
    `stage_name`      VARCHAR(100) NOT NULL DEFAULT '',
    `first_seen_at`   DATETIME NOT NULL,
    `synced_at`       DATETIME NOT NULL,
    `removed_at`      DATETIME DEFAULT NULL COMMENT 'no longer listed by the Job Order system (deleted there)',
    `payment_date`    DATE DEFAULT NULL COMMENT 'when the client paid, entered by a Manager',
    `payment_set_by`  INT UNSIGNED DEFAULT NULL,
    `payment_set_at`  DATETIME DEFAULT NULL,
    `deleted_at`      DATETIME DEFAULT NULL COMMENT 'deleted here by a user: the import never brings it back',
    `deleted_by`      INT UNSIGNED DEFAULT NULL,
    UNIQUE KEY `uq_company_quotation` (`company`, `quotation_no`),
    INDEX `idx_quotation_no` (`quotation_no`),
    INDEX `idx_created_date` (`created_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Incentive Rules ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `incentive_rules` (
    `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name`          VARCHAR(100) NOT NULL,
    `description`   TEXT DEFAULT NULL,
    `rule_type`     ENUM('flat','percentage','tier','payment') NOT NULL,
    `target_metric` ENUM('deal_value','deal_count','period_total') DEFAULT 'deal_value',
    `rate_value`    DECIMAL(10,4) NOT NULL COMMENT 'Fixed amount (flat) or % rate (percentage/tier)',
    `min_threshold` DECIMAL(15,2) DEFAULT 0.00,
    `max_threshold` DECIMAL(15,2) DEFAULT NULL COMMENT 'NULL = no upper limit',
    `start_date`    DATE NOT NULL,
    `end_date`      DATE DEFAULT NULL,
    `is_active`     TINYINT(1) DEFAULT 1,
    `created_by`    INT UNSIGNED DEFAULT NULL,
    `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_active`     (`is_active`, `start_date`, `end_date`),
    INDEX `idx_rule_type`  (`rule_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Agent Incentives (Ledger) ────────────────────────────────
CREATE TABLE IF NOT EXISTS `agent_incentives` (
    `id`                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `agent_id`           INT UNSIGNED NOT NULL,
    `deal_id`            INT UNSIGNED DEFAULT NULL,
    `rule_id`            INT UNSIGNED NOT NULL,
    `earned_amount`      DECIMAL(15,2) NOT NULL,
    `status`             ENUM('pending','approved','rejected','paid') DEFAULT 'pending',
    `calculation_notes`  TEXT DEFAULT NULL,
    `payout_period`      CHAR(7) NOT NULL COMMENT 'YYYY-MM',
    `payout_batch_id`    INT UNSIGNED DEFAULT NULL,
    `override_by`        INT UNSIGNED DEFAULT NULL,
    `override_at`        DATETIME DEFAULT NULL,
    `rate_value`         DECIMAL(10,4) DEFAULT NULL,
    `base_amount`        DECIMAL(15,2) DEFAULT NULL,
    `days_to_payment`    INT DEFAULT NULL,
    `created_at`         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at`         TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`agent_id`)        REFERENCES `users`(`id`) ON DELETE RESTRICT,
    FOREIGN KEY (`deal_id`)         REFERENCES `deals`(`id`) ON DELETE SET NULL,
    FOREIGN KEY (`rule_id`)         REFERENCES `incentive_rules`(`id`) ON DELETE RESTRICT,
    FOREIGN KEY (`override_by`)     REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_agent_period` (`agent_id`, `payout_period`),
    INDEX `idx_status`       (`status`),
    INDEX `idx_batch`        (`payout_batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Payout Batches ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `payout_batches` (
    `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `batch_date`    DATE NOT NULL,
    `payout_period` CHAR(7) NOT NULL COMMENT 'YYYY-MM',
    `total_amount`  DECIMAL(15,2) DEFAULT 0.00,
    `agent_count`   SMALLINT UNSIGNED DEFAULT 0,
    `status`        ENUM('draft','processing','completed','cancelled') DEFAULT 'draft',
    `processed_by`  INT UNSIGNED DEFAULT NULL,
    `notes`         TEXT DEFAULT NULL,
    `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`processed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_period` (`payout_period`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `agent_incentives`
    ADD CONSTRAINT `fk_incentives_batch`
    FOREIGN KEY (`payout_batch_id`) REFERENCES `payout_batches`(`id`) ON DELETE SET NULL;

-- ── Audit Log ────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `audit_log` (
    `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id`    INT UNSIGNED DEFAULT NULL,
    `action`     VARCHAR(100) NOT NULL,
    `table_name` VARCHAR(50)  DEFAULT NULL,
    `record_id`  INT UNSIGNED DEFAULT NULL,
    `old_values` JSON DEFAULT NULL,
    `new_values` JSON DEFAULT NULL,
    `ip_address` VARCHAR(45)  DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    INDEX `idx_action`  (`action`),
    INDEX `idx_table`   (`table_name`, `record_id`),
    INDEX `idx_user`    (`user_id`),
    INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- ── Seed: Roles ──────────────────────────────────────────────
INSERT INTO `roles` (`id`, `name`, `description`, `is_system`, `permissions`) VALUES
(1, 'Admin',   'Full access to everything.', 1, '{"all": true}'),
(2, 'Manager', 'Approves deals, runs calculations and creates payout batches.', 1, '{"deals": ["read","update"], "agents": ["read"], "payouts": ["read","create"]}'),
(3, 'Agent',   'Logs own deals and sees own earnings.', 1, '{"deals": ["read","create"], "incentives": ["read"]}'),
(4, 'Finance', 'Sees quotations and enters the date each client paid.', 0, '{"allow": ["quotations.view", "quotations.all_teams", "quotations.payment_date"]}');

-- ── Seed: Incentive Rules ────────────────────────────────────
-- Rules are seeded without created_by (set via setup.php after users exist)
INSERT INTO `incentive_rules`
    (`name`, `description`, `rule_type`, `target_metric`, `rate_value`, `min_threshold`, `max_threshold`, `start_date`, `end_date`, `is_active`)
VALUES
-- Flat bonus: close any deal ≥ RM 1,000 → earn RM 50 flat
('Starter Bonus',        'Flat RM 50 bonus for every deal ≥ RM 1,000',          'flat',       'deal_value',   50.0000,  1000.00,  NULL,      '2024-01-01', NULL, 1),
-- Flat bonus: close any deal ≥ RM 10,000 → earn RM 250 flat
('High-Value Bonus',     'Flat RM 250 bonus for deals ≥ RM 10,000',              'flat',       'deal_value', 250.0000, 10000.00,  NULL,      '2024-01-01', NULL, 1),
-- Percentage: 5% on all approved deals
('Standard Commission',  'Base 5% commission on every approved deal',        'percentage', 'deal_value',   5.0000,      0.00,  NULL,      '2024-01-01', NULL, 1),
-- Percentage: extra 3% on deals ≥ RM 5,000
('Premium Commission',   'Extra 3% commission on deals ≥ RM 5,000',           'percentage', 'deal_value',   3.0000,  5000.00,  NULL,      '2024-01-01', NULL, 1),
-- Tier: if monthly total sales RM 0–RM 9,999 → 2% kicker
('Tier Bronze',          'Monthly total RM 0–RM 9,999: 2% kicker on each deal', 'tier',       'period_total', 2.0000,      0.00,  9999.99,   '2024-01-01', NULL, 1),
-- Tier: monthly total RM 10k–RM 24,999 → 4% kicker
('Tier Silver',          'Monthly total RM 10k–RM 24,999: 4% kicker per deal',  'tier',       'period_total', 4.0000, 10000.00, 24999.99,   '2024-01-01', NULL, 1),
-- Tier: monthly total ≥ RM 25k → 6% kicker
('Tier Gold',            'Monthly total ≥ RM 25,000: 6% kicker per deal',     'tier',       'period_total', 6.0000, 25000.00,  NULL,      '2024-01-01', NULL, 1),
-- Payment date: min/max are days from the order posting date to the payment date
('Paid within 60 days',  'Client paid within 60 days of the order posting date',     'payment', 'deal_value', 2.0000,  0.00, 60.00, '2024-01-01', NULL, 1),
('Paid after 60 days',   'Client paid more than 60 days after the order posting date','payment', 'deal_value', 0.4500, 61.00, NULL,  '2024-01-01', NULL, 1);

-- Standard demo login for every system we build: demoadmin / Demo@12345
INSERT INTO users (role_id, name, email, username, password_hash, status)
SELECT (SELECT id FROM roles WHERE name='Admin' LIMIT 1), 'Demo Admin', 'demoadmin@demo.local', 'demoadmin', '$2y$10$4wlJ.XeZrAiERA6RwpcW5uL5ITYxZCc0N/P4Sv0.QoXKStVgqnX7q', 'active' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM users WHERE username = 'demoadmin');
