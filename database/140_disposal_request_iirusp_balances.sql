USE `spamsdb`;

ALTER TABLE `disposal_request_items`
    ADD COLUMN IF NOT EXISTS `accumulated_impairment_losses` DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER `return_id`;
