<?php
require_once __DIR__ . '/../includes/init.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$currentCustomer = customer($pdo);
$count = $currentCustomer ? cart_count($pdo, $currentCustomer['id']) : 0;

echo json_encode([
    'success' => true,
    'count' => $count,
]);
