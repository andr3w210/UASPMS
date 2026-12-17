USE `spamsdb`;

CREATE TABLE IF NOT EXISTS `notification_outbox` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `event_key` CHAR(64) NOT NULL,
    `notification_type` VARCHAR(40) NOT NULL,
    `source_type` VARCHAR(40) DEFAULT NULL,
    `source_id` BIGINT UNSIGNED DEFAULT NULL,
    `period_key` VARCHAR(20) NOT NULL DEFAULT '',
    `channel` ENUM('email', 'sms') NOT NULL,
    `recipient` VARCHAR(254) NOT NULL,
    `subject` VARCHAR(255) NOT NULL DEFAULT '',
    `message_body` LONGTEXT NOT NULL,
    `status` ENUM('pending', 'sending', 'sent', 'failed') NOT NULL DEFAULT 'pending',
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `available_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `lease_token_hash` CHAR(64) DEFAULT NULL,
    `lease_expires_at` DATETIME DEFAULT NULL,
    `last_error` VARCHAR(255) DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `sent_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_notification_outbox_event` (`event_key`),
    KEY `idx_notification_outbox_claim` (`status`, `available_at`, `lease_expires_at`, `id`),
    KEY `idx_notification_outbox_source` (`source_type`, `source_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
