USE `spamsdb`;

ALTER TABLE `disposal_requests`
    MODIFY COLUMN `status` ENUM('draft','pending_approval','approved','rejected','cancelled','posted') NOT NULL DEFAULT 'pending_approval';

ALTER TABLE `disposal_request_items`
    MODIFY COLUMN `status` ENUM('draft','pending_disposal','posted') NOT NULL DEFAULT 'pending_disposal';
