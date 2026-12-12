-- A user can be in several teams. Safe to run more than once.
-- Live: phpMyAdmin > the incentive database > Import, after 003 and before uploading the matching files.

CREATE TABLE IF NOT EXISTS `user_teams` (
    `user_id` INT UNSIGNED NOT NULL,
    `team_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`user_id`, `team_id`),
    INDEX `idx_user_teams_team` (`team_id`),
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`team_id`) REFERENCES `teams`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Move the one team each user had into the new table. users.team_id is then left empty and no longer used,
-- so running this again cannot bring back a team that was removed later.
INSERT IGNORE INTO `user_teams` (`user_id`, `team_id`)
    SELECT u.`id`, u.`team_id` FROM `users` u JOIN `teams` t ON t.`id` = u.`team_id`;

UPDATE `users` SET `team_id` = NULL WHERE `team_id` IS NOT NULL;
