USE `spamsdb`;

-- The current COA GAM for NGAs gives Buildings and Other Structures a
-- 30-to-50-year guideline range. Use its lower bound as the account fallback;
-- classification-specific asset estimates remain authoritative.
-- Preserve the pre-change account value for an exact rollback.
CREATE TABLE IF NOT EXISTS `account_codes_useful_life_backup_20261209` AS
SELECT `id`, `account_code`, `account_name`, `account_group`, `default_useful_life_years`
FROM `account_codes`
WHERE `account_code` = '1.06.04.990.00';

UPDATE `account_codes`
SET `default_useful_life_years` = 30,
    `updated_at` = NOW()
WHERE `account_code` = '1.06.04.990.00'
  AND `account_group` = 'fixed_asset'
  AND (`default_useful_life_years` IS NULL OR `default_useful_life_years` < 30);
