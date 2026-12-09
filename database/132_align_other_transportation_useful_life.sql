USE `spamsdb`;

-- COA GAM NGAs gives different useful-life ranges to motor vehicles,
-- military vehicles, ships/boats, and aircraft/trains. Ten years is within
-- every listed subtype range, making it a safe generic account fallback when
-- the more specific asset type is not available. Classification-specific
-- estimates remain authoritative.
CREATE TABLE IF NOT EXISTS `account_codes_useful_life_backup_20261209_transport`
AS
SELECT `id`, `account_code`, `account_name`, `account_group`, `default_useful_life_years`
FROM `account_codes`
WHERE `account_code` = '1.06.06.990.00';

UPDATE `account_codes`
SET `default_useful_life_years` = 10,
    `updated_at` = NOW()
WHERE `account_code` = '1.06.06.990.00'
  AND `account_group` = 'asset'
  AND (`default_useful_life_years` IS NULL OR `default_useful_life_years` <> 10);
