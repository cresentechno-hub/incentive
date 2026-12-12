-- Creates the Tom and Chong teams. Safe to run more than once (an existing team is not added again).
-- Live: phpMyAdmin > the incentive database > Import.

INSERT INTO `teams` (`name`)
SELECT 'Tom' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `teams` WHERE `name` = 'Tom');

INSERT INTO `teams` (`name`)
SELECT 'Chong' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `teams` WHERE `name` = 'Chong');
