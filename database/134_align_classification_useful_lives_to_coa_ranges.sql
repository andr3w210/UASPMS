USE `spamsdb`;

-- The current COA GAM for NGAs gives Buildings and Other Structures a
-- 30-to-50-year range and Machinery and Equipment a 5-to-15-year range.
-- Per the requested recommended schedule, raise only asset-classification
-- overrides below the applicable lower bound. Preserve all values already
-- inside the current COA ranges and keep semi-expendable lives untouched.
-- This snapshot preserves the exact previous values and audit metadata.
CREATE TABLE IF NOT EXISTS `classifications_useful_life_backup_20261209_coa_ranges`
AS
SELECT
    c.`id`,
    c.`classification_code`,
    c.`classification_name`,
    c.`useful_life_years`,
    c.`updated_at`,
    c.`updated_by`
FROM `classifications` c
INNER JOIN `account_codes` ac ON ac.`id` = c.`account_code_id`
WHERE c.`classification_group` = 'asset'
  AND c.`useful_life_years` IS NOT NULL
  AND (
      (ac.`account_code` IN (
          '1.06.04.010.00', '1.06.04.020.00', '1.06.04.030.00',
          '1.06.04.040.00', '1.06.04.050.00', '1.06.04.060.00',
          '1.06.04.990.00'
      ) AND c.`useful_life_years` < 30)
      OR
      (ac.`account_code` IN (
          '1.06.05.010.00', '1.06.05.020.00', '1.06.05.030.00',
          '1.06.05.040.00', '1.06.05.050.00', '1.06.05.060.00',
          '1.06.05.070.00', '1.06.05.080.00', '1.06.05.090.00',
          '1.06.05.100.00', '1.06.05.110.00', '1.06.05.120.00',
          '1.06.05.130.00', '1.06.05.140.00', '1.06.05.990.00'
      ) AND c.`useful_life_years` < 5)
  );

UPDATE `classifications` c
INNER JOIN `account_codes` ac ON ac.`id` = c.`account_code_id`
SET c.`useful_life_years` = CASE
        WHEN ac.`account_code` IN (
            '1.06.04.010.00', '1.06.04.020.00', '1.06.04.030.00',
            '1.06.04.040.00', '1.06.04.050.00', '1.06.04.060.00',
            '1.06.04.990.00'
        ) THEN 30
        ELSE 5
    END,
    c.`updated_at` = NOW()
WHERE c.`classification_group` = 'asset'
  AND c.`useful_life_years` IS NOT NULL
  AND (
      (ac.`account_code` IN (
          '1.06.04.010.00', '1.06.04.020.00', '1.06.04.030.00',
          '1.06.04.040.00', '1.06.04.050.00', '1.06.04.060.00',
          '1.06.04.990.00'
      ) AND c.`useful_life_years` < 30)
      OR
      (ac.`account_code` IN (
          '1.06.05.010.00', '1.06.05.020.00', '1.06.05.030.00',
          '1.06.05.040.00', '1.06.05.050.00', '1.06.05.060.00',
          '1.06.05.070.00', '1.06.05.080.00', '1.06.05.090.00',
          '1.06.05.100.00', '1.06.05.110.00', '1.06.05.120.00',
          '1.06.05.130.00', '1.06.05.140.00', '1.06.05.990.00'
      ) AND c.`useful_life_years` < 5)
  );
