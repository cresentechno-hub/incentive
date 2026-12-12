-- Which Job Order companies' quotations are private to a team. Safe to run more than once.
-- Live: phpMyAdmin > the incentive database > Import, after 004 and before uploading the matching files.

CREATE TABLE IF NOT EXISTS `team_companies` (
    `team_id` INT UNSIGNED NOT NULL,
    `company` VARCHAR(50)  NOT NULL COMMENT 'the name given in JOBORDER_SOURCES',
    PRIMARY KEY (`team_id`, `company`),
    FOREIGN KEY (`team_id`) REFERENCES `teams`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
