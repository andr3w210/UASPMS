USE `spamsdb`;

ALTER TABLE `purchase_order_items`
  ADD COLUMN `item_name` VARCHAR(255) DEFAULT NULL AFTER `item_type`;
