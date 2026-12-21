<?php
require_once __DIR__ . '/../spams/app/config/init.php';

$db = db();
if (!$db) {
    fwrite(STDERR, "Unable to connect to the database for migration 144.\n");
    exit(1);
}

try {
    $databaseResult = $db->query('SELECT DATABASE() AS database_name');
    $databaseRow = $databaseResult ? $databaseResult->fetch_assoc() : null;
    $databaseResult?->free();
    if (($databaseRow['database_name'] ?? '') !== 'spamsdb') {
        throw new RuntimeException('Migration 144 requires the spamsdb database.');
    }

    $columnResult = $db->query("SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_order_items' AND COLUMN_NAME = 'item_name'");
    $columnRow = $columnResult ? $columnResult->fetch_assoc() : null;
    $columnResult?->free();
    if (!$columnRow) {
        if (!$db->query("ALTER TABLE `purchase_order_items` ADD COLUMN `item_name` VARCHAR(255) DEFAULT NULL AFTER `item_type`")) {
            throw new RuntimeException('Unable to add purchase_order_items.item_name.');
        }
    } elseif (strtolower((string) $columnRow['DATA_TYPE']) !== 'varchar' || (int) $columnRow['CHARACTER_MAXIMUM_LENGTH'] !== 255) {
        throw new RuntimeException('Unexpected existing type for purchase_order_items.item_name.');
    }

    $verifyResult = $db->query("SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_order_items' AND COLUMN_NAME = 'item_name'");
    $verifyRow = $verifyResult ? $verifyResult->fetch_assoc() : null;
    $verifyResult?->free();
    if (strtolower((string) ($verifyRow['DATA_TYPE'] ?? '')) !== 'varchar' || (int) ($verifyRow['CHARACTER_MAXIMUM_LENGTH'] ?? 0) !== 255) {
        throw new RuntimeException('Migration 144 post-check failed.');
    }

    echo "Migration 144 applied and verified.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration 144 failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
