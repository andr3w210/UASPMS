<?php
require_once __DIR__ . '/../spams/app/config/init.php';

$db = db();
if (!$db) {
    fwrite(STDERR, "Unable to connect to the database for migration 142.\n");
    exit(1);
}

try {
    $databaseResult = $db->query('SELECT DATABASE() AS database_name');
    $databaseRow = $databaseResult ? $databaseResult->fetch_assoc() : null;
    $databaseResult?->free();
    if (($databaseRow['database_name'] ?? '') !== 'spamsdb') {
        throw new RuntimeException('Migration 142 requires the spamsdb database.');
    }

    $columns = [
        'purchase_order_items' => ['item_description' => 'NOT NULL'],
        'receiving_items' => ['actual_item_description' => 'NULL'],
    ];
    $currentTypes = [];
    foreach ($columns as $table => $fields) {
        foreach ($fields as $column => $_nullability) {
            $stmt = $db->prepare(
                'SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
            );
            if (!$stmt) {
                throw new RuntimeException('Unable to inspect migration 142 columns.');
            }
            $stmt->bind_param('ss', $table, $column);
            if (!$stmt->execute()) {
                throw new RuntimeException('Unable to inspect migration 142 columns.');
            }
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $type = strtolower((string) ($row['DATA_TYPE'] ?? ''));
            if (!in_array($type, ['text', 'mediumtext'], true)) {
                throw new RuntimeException("Unexpected or missing type for {$table}.{$column}; found " . ($type !== '' ? $type : 'no column') . '.');
            }
            $currentTypes[$table][$column] = $type;
        }
    }

    foreach ($currentTypes as $table => $fields) {
        foreach ($fields as $column => $type) {
            if ($type === 'mediumtext') {
                continue;
            }
            $nullability = $columns[$table][$column];
            if (!$db->query("ALTER TABLE `{$table}` MODIFY COLUMN `{$column}` MEDIUMTEXT {$nullability}")) {
                throw new RuntimeException("Unable to upgrade {$table}.{$column}.");
            }
        }
    }

    foreach ($currentTypes as $table => $fields) {
        foreach ($fields as $column => $_type) {
            $stmt = $db->prepare(
                'SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
            );
            if (!$stmt) {
                throw new RuntimeException('Unable to verify migration 142.');
            }
            $stmt->bind_param('ss', $table, $column);
            if (!$stmt->execute()) {
                throw new RuntimeException('Unable to verify migration 142.');
            }
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (strtolower((string) ($row['DATA_TYPE'] ?? '')) !== 'mediumtext') {
                throw new RuntimeException("Migration 142 post-check failed for {$table}.{$column}.");
            }
        }
    }

    echo "Migration 142 applied and verified.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration 142 failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
