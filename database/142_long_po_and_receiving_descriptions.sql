USE `spamsdb`;

ALTER TABLE `purchase_order_items`
  MODIFY COLUMN `item_description` MEDIUMTEXT NOT NULL;

ALTER TABLE `receiving_items`
  MODIFY COLUMN `actual_item_description` MEDIUMTEXT NULL;
