USE `spamsdb`;

CREATE TABLE IF NOT EXISTS `disposal_requests` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `request_number` VARCHAR(40) NOT NULL,
    `form_type` ENUM('iirup','iirusp','wmr') NOT NULL,
    `status` ENUM('pending_approval','approved','rejected','cancelled','posted') NOT NULL DEFAULT 'pending_approval',
    `requested_by_title` VARCHAR(180) NOT NULL DEFAULT 'Supply Officer',
    `requested_by_name` VARCHAR(180) NOT NULL DEFAULT '',
    `signatories_snapshot` LONGTEXT NULL,
    `approval_reference` VARCHAR(180) NULL,
    `approval_remarks` TEXT NULL,
    `approval_recorded_by` INT UNSIGNED NULL,
    `approval_recorded_at` DATETIME NULL,
    `decision_recorded_by` INT UNSIGNED NULL,
    `decision_recorded_at` DATETIME NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_disposal_requests_number` (`request_number`),
    KEY `idx_disposal_requests_status_created` (`status`, `created_at`),
    KEY `idx_disposal_requests_form_status` (`form_type`, `status`),
    KEY `idx_disposal_requests_approval_recorder` (`approval_recorded_by`),
    CONSTRAINT `fk_disposal_requests_approval_recorder` FOREIGN KEY (`approval_recorded_by`)
        REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_disposal_requests_decision_recorder` FOREIGN KEY (`decision_recorded_by`)
        REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_disposal_requests_creator` FOREIGN KEY (`created_by`)
        REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `disposal_request_items` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `disposal_request_id` BIGINT UNSIGNED NOT NULL,
    `return_id` INT UNSIGNED NOT NULL,
    `status` ENUM('pending_disposal','posted') NOT NULL DEFAULT 'pending_disposal',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `posted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_disposal_request_item` (`disposal_request_id`, `return_id`),
    KEY `idx_disposal_request_items_return` (`return_id`, `status`),
    CONSTRAINT `fk_disposal_request_items_request` FOREIGN KEY (`disposal_request_id`)
        REFERENCES `disposal_requests` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_disposal_request_items_return` FOREIGN KEY (`return_id`)
        REFERENCES `returns` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
