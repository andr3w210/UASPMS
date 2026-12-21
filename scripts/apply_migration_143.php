<?php
require_once __DIR__ . '/../spams/app/config/init.php';

$db = db();
if (!$db) {
    fwrite(STDERR, "Unable to connect to the database for migration 143.\n");
    exit(1);
}

try {
    $databaseResult = $db->query('SELECT DATABASE() AS database_name');
    $databaseRow = $databaseResult ? $databaseResult->fetch_assoc() : null;
    $databaseResult?->free();
    if (($databaseRow['database_name'] ?? '') !== 'spamsdb') {
        throw new RuntimeException('Migration 143 requires the spamsdb database.');
    }

    $columnResult = $db->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_catalog' AND COLUMN_NAME = 'item_description'");
    $columnRow = $columnResult ? $columnResult->fetch_assoc() : null;
    $columnResult?->free();
    $currentType = strtolower((string) ($columnRow['DATA_TYPE'] ?? ''));
    if (!in_array($currentType, ['text', 'mediumtext'], true)) {
        throw new RuntimeException('Unexpected or missing type for stock_catalog.item_description.');
    }

    if ($currentType === 'text' && !$db->query('ALTER TABLE `stock_catalog` MODIFY COLUMN `item_description` MEDIUMTEXT DEFAULT NULL')) {
        throw new RuntimeException('Unable to upgrade stock_catalog.item_description.');
    }

    $verifyResult = $db->query("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_catalog' AND COLUMN_NAME = 'item_description'");
    $verifyRow = $verifyResult ? $verifyResult->fetch_assoc() : null;
    $verifyResult?->free();
    if (strtolower((string) ($verifyRow['DATA_TYPE'] ?? '')) !== 'mediumtext') {
        throw new RuntimeException('Migration 143 post-check failed.');
    }

    echo "Migration 143 applied and verified.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration 143 failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
