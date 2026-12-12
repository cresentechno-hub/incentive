-- Daily copy of the quotation list from the Job Order system (read-only mirror, rebuilt by cron/sync_quotations.php).
-- Deals link to it by Quotation No (deals.product_service); no existing table changes.
-- Safe to run more than once. Production: import in phpMyAdmin BEFORE uploading the matching code.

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
    UNIQUE KEY `uq_company_quotation` (`company`, `quotation_no`),
    INDEX `idx_quotation_no` (`quotation_no`),
    INDEX `idx_created_date` (`created_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
