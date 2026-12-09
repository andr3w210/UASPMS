USE `spamsdb`;

-- Semi-expendable life is not a depreciation default. Remove the old blanket
-- three-year account fallback and capture the life on each ICS distribution
-- line, using the classification estimate when one exists.
CREATE TABLE IF NOT EXISTS `account_codes_semi_useful_life_backup_20261209`
AS
SELECT `id`, `account_code`, `account_name`, `account_group`, `default_useful_life_years`
FROM `account_codes`
WHERE `account_group` = 'semi_expendable';

ALTER TABLE `distribution_items`
    ADD COLUMN IF NOT EXISTS `useful_life_years` TINYINT UNSIGNED NULL DEFAULT NULL
        AFTER `line_total`;

UPDATE `account_codes`
SET `default_useful_life_years` = NULL,
    `updated_at` = NOW()
WHERE `account_group` = 'semi_expendable'
  AND `default_useful_life_years` IS NOT NULL;

UPDATE `distribution_items` di
INNER JOIN `distributions` d ON d.`id` = di.`distribution_id`
INNER JOIN `receiving_items` ri ON ri.`id` = di.`receiving_item_id`
INNER JOIN `purchase_order_items` poi ON poi.`id` = ri.`purchase_order_item_id`
INNER JOIN `classifications` c ON c.`id` = poi.`classification_id`
SET di.`useful_life_years` = c.`useful_life_years`
WHERE d.`document_type` = 'ics'
  AND c.`useful_life_years` > 0
  AND di.`useful_life_years` IS NULL;
