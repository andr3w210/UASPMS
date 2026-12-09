USE `spamsdb`;

-- COA GAM NGAs says to depreciate land improvements over the useful life of
-- the related asset, or the improvement's shorter useful life. Those values
-- are asset-specific, so do not impose a blanket account-code default.
-- A classification-specific estimate, when recorded, still takes precedence.
CREATE TABLE IF NOT EXISTS `account_codes_useful_life_backup_20261209_land`
AS
SELECT `id`, `account_code`, `account_name`, `account_group`, `default_useful_life_years`
FROM `account_codes`
WHERE `account_code` IN (
    '1.06.02.010.00',
    '1.06.02.020.00',
    '1.06.02.990.00'
);

UPDATE `account_codes`
SET `default_useful_life_years` = NULL,
    `updated_at` = NOW()
WHERE `account_code` IN (
    '1.06.02.010.00',
    '1.06.02.020.00',
    '1.06.02.990.00'
)
  AND `account_group` = 'fixed_asset'
  AND `default_useful_life_years` IS NOT NULL;
