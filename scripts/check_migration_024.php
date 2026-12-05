<?php
require_once __DIR__ . '/../spams/app/config/db.php';
$db = db_connect();
if (!$db) {
    echo "DB connection failed\n";
    exit(1);
}
$tables = ['distribution_item_details', 'receiving_item_details'];
foreach ($tables as $t) {
    echo "Columns in $t:\n";
    $stmt = $db->prepare('SELECT COLUMN_NAME AS Field, COLUMN_TYPE AS Type, IS_NULLABLE AS is_nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
    if ($stmt) {
        $stmt->bind_param('s', $t);
        $stmt->execute();
        $res = $stmt->get_result();
        $columnCount = $res->num_rows;
        while ($row = $res->fetch_assoc()) {
            echo " - " . $row['Field'] . " (" . $row['Type'] . ")" . ($row['is_nullable'] === 'NO' ? ' NOT NULL' : '') . "\n";
        }
        $stmt->close();
        if ($columnCount === 0) {
            echo "  (table not found)\n";
        }
    } else {
        echo "  (unable to inspect table)\n";
    }
    echo "\n";
}
exit(0);
