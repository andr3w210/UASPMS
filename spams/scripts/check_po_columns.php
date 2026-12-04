<?php
require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../app/config/constants.php';
require_once __DIR__ . '/../app/config/db.php';

$db = db();
if (!$db) { echo "DB connect failed\n"; exit(1); }
$cols = ['supplier_address','place_of_delivery','delivery_term_days','expected_delivery_date','mode_of_procurement_id','purpose','remarks','updated_by','updated_at'];
foreach ($cols as $c) {
    $stmt = $db->prepare('SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
    if (!$stmt) {
        echo "$c: CHECK FAILED\n";
        continue;
    }
    $table = 'purchase_orders';
    $stmt->bind_param('ss', $table, $c);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) echo "$c: FOUND\n"; else echo "$c: NOT FOUND\n";
    $stmt->close();
}
$db->close();
?>
