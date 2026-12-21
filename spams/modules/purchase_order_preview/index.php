<?php
require_once __DIR__ . '/../../app/config/init.php';

$query = http_build_query($_GET);
redirect('modules/purchase_orders/index.php' . ($query !== '' ? '?' . $query : ''));
