-- Roles now have detailed per-module permissions. A role added before this could see every company's quotations
-- (it had no team limit), so it keeps that: the new "see other teams' quotations" permission is added to it.
-- Safe to run more than once. Live: phpMyAdmin > the incentive database > Import, after 009 and BEFORE uploading the matching files.
UPDATE `roles`
   SET `permissions` = JSON_ARRAY_APPEND(`permissions`, '$.allow', 'quotations.all_teams')
 WHERE `is_system` = 0
   AND JSON_SEARCH(`permissions`, 'one', 'quotations.view', NULL, '$.allow') IS NOT NULL
   AND JSON_SEARCH(`permissions`, 'one', 'quotations.all_teams', NULL, '$.allow') IS NULL;
