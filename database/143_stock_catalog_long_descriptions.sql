USE `spamsdb`;

ALTER TABLE `stock_catalog`
  MODIFY COLUMN `item_description` MEDIUMTEXT DEFAULT NULL;
