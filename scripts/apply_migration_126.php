<?php
require_once __DIR__ . '/../spams/app/config/init.php';

$db = db();
$sql = file_get_contents(__DIR__ . '/../database/126_audit_logs_append_only.sql');
if (!$db || $sql === false) {
    fwrite(STDERR, "Unable to apply migration 126.\n");
    exit(1);
}

$statements = preg_split('/;\s*(?=(?:DROP\s+TRIGGER|CREATE\s+TRIGGER|$))/i', trim($sql));
if (!is_array($statements)) {
    fwrite(STDERR, "Unable to parse migration 126 statements.\n");
    exit(1);
}

foreach ($statements as $statement) {
    $statement = trim($statement);
    if ($statement === '') {
        continue;
    }
    if (!$db->query($statement)) {
        fwrite(STDERR, 'Migration 126 failed: ' . $db->error . PHP_EOL);
        exit(1);
    }
}

echo "Migration 126 applied.\n";
