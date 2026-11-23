-- Currency: dollars -> Malaysian Ringgit (RM) in the TEXT of incentive rule descriptions.
-- The screens and forms already show RM; this only changes wording stored in the database, e.g.
--   "Flat $50 bonus for every deal >= $1,000"  ->  "Flat RM 50 bonus for every deal >= RM 1,000"
--
-- Run once in phpMyAdmin (select the incentive database -> SQL tab -> paste -> Go). Safe to run twice:
-- once there is no "$" left nothing changes. Only rule descriptions are touched - no amounts, no rules.
-- Back up the database first (Export).

UPDATE `incentive_rules`
   SET `description` = REPLACE(`description`, '$', 'RM ')
 WHERE `description` LIKE '%$%';

-- Check: the rule descriptions now.
SELECT `id`, `name`, `description` FROM `incentive_rules` ORDER BY `id`;
