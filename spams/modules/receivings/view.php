<?php
require_once __DIR__ . '/../../app/config/init.php';
require_login();
require_role('Administrator', 'Supply Officer', 'Property Officer', 'Viewer');

$receivingId = max(0, (int) ($_GET['id'] ?? 0));
redirect('modules/receiving/view.php?id=' . $receivingId);
