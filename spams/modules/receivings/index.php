<?php
require_once __DIR__ . '/../../app/config/init.php';
require_login();
require_role('Administrator', 'Supply Officer', 'Property Officer', 'Viewer');

// Keep existing bookmarks and old form submissions working while the Receiving
// Desk is the sole supported screen.
if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['export'])) {
    $receivingWorkbenchMode = true;
    require __DIR__ . '/../receiving/controller.php';
    return;
}

$query = $_GET;
redirect('modules/receiving/index.php' . ($query ? '?' . http_build_query($query) : ''));
