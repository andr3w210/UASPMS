<?php
require_once __DIR__ . '/../spams/app/config/init.php';

$db = db();
$sql = file_get_contents(__DIR__ . '/../database/138_return_disposal_requests.sql');
if (!$db || $sql === false) {
    fwrite(STDERR, "Unable to load migration 138 or connect to the database.\n");
    exit(1);
}

try {
    $existingRequests = $db->query("SHOW TABLES LIKE 'disposal_requests'");
    $existingItems = $db->query("SHOW TABLES LIKE 'disposal_request_items'");
    if (!$existingRequests || !$existingItems) {
        throw new RuntimeException('Unable to verify whether migration 138 was already applied.');
    }
    $requestsExist = $existingRequests->num_rows > 0;
    $itemsExist = $existingItems->num_rows > 0;
    $existingRequests->free();
    $existingItems->free();

    if ($requestsExist !== $itemsExist) {
        throw new RuntimeException('Migration 138 is partially present; inspect the disposal request tables before applying it.');
    }

    if (!$requestsExist) {
        if (!$db->multi_query($sql)) {
            throw new RuntimeException('Migration 138 failed while creating disposal request tables.');
        }
        do {
            if ($result = $db->store_result()) {
                $result->free();
            }
            if ($db->more_results() && !$db->next_result()) {
                throw new RuntimeException('Migration 138 failed while applying SQL statements.');
            }
        } while ($db->more_results());
    }

    $check = $db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('disposal_requests', 'disposal_request_items')");
    if (!$check || $check->num_rows !== 2) {
        throw new RuntimeException('Migration 138 post-check failed; both disposal request tables were not found.');
    }
    $check->free();
    echo $requestsExist ? "Migration 138 tables already exist; verified.\n" : "Migration 138 applied and verified.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration 138 failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
