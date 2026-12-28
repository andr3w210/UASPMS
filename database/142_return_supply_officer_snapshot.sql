USE `spamsdb`;

ALTER TABLE `returns`
    ADD COLUMN IF NOT EXISTS `supply_officer_name` VARCHAR(180) NULL AFTER `employee_id`;
