USE `spamsdb`;

-- Migration 135 initially copied class estimates to ICS distribution lines for
-- compatibility. Keep the classification as the authority: distribution-item
-- values are only for items whose classification has no useful-life value.
-- Preserve the copied rows for rollback before removing the redundant copies.
CREATE TABLE IF NOT EXISTS `distribution_items_classification_life_backup_20261209`
AS
SELECT di.`id`, di.`useful_life_years`
FROM `distribution_items` di
INNER JOIN `distributions` d ON d.`id` = di.`distribution_id`
INNER JOIN `receiving_items` ri ON ri.`id` = di.`receiving_item_id`
INNER JOIN `purchase_order_items` poi ON poi.`id` = ri.`purchase_order_item_id`
INNER JOIN `classifications` c ON c.`id` = poi.`classification_id`
WHERE d.`document_type` = 'ics'
  AND di.`useful_life_years` > 0
  AND c.`useful_life_years` > 0
  AND di.`useful_life_years` = c.`useful_life_years`;

UPDATE `distribution_items` di
INNER JOIN `distributions` d ON d.`id` = di.`distribution_id`
INNER JOIN `receiving_items` ri ON ri.`id` = di.`receiving_item_id`
INNER JOIN `purchase_order_items` poi ON poi.`id` = ri.`purchase_order_item_id`
INNER JOIN `classifications` c ON c.`id` = poi.`classification_id`
SET di.`useful_life_years` = NULL
WHERE d.`document_type` = 'ics'
  AND di.`useful_life_years` > 0
  AND c.`useful_life_years` > 0
  AND di.`useful_life_years` = c.`useful_life_years`;
