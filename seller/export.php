<?php
require_once __DIR__ . '/../includes/init.php';

$restaurant = require_seller($pdo);
$restaurantId = (int) $restaurant['id'];
$type = $_GET['type'] ?? 'best_items';
$format = $_GET['format'] ?? 'csv';

$reports = [
    'best_items' => ['Best Selling Items', 'SELECT oi.item_name, SUM(oi.quantity) AS qty, SUM(oi.item_total) AS revenue FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.restaurant_id = ? GROUP BY oi.item_name ORDER BY qty DESC'],
    'monthly_sales' => ['Monthly Sales', "SELECT DATE_FORMAT(created_at, '%Y-%m') AS report_month, COUNT(*) AS orders_count, COALESCE(SUM(total), 0) AS revenue FROM orders WHERE restaurant_id = ? AND order_status <> 'Rejected' GROUP BY YEAR(created_at), MONTH(created_at) ORDER BY YEAR(created_at) DESC, MONTH(created_at) DESC"],
    'order_trends' => ['Order Trends', 'SELECT order_status, COUNT(*) AS orders_count, COALESCE(SUM(total), 0) AS revenue FROM orders WHERE restaurant_id = ? GROUP BY order_status ORDER BY orders_count DESC'],
    'peak_hours' => ['Peak Ordering Hours', 'SELECT HOUR(created_at) AS order_hour, COUNT(*) AS orders_count FROM orders WHERE restaurant_id = ? GROUP BY HOUR(created_at) ORDER BY orders_count DESC'],
    'retention' => ['Customer Retention', 'SELECT u.name, u.email, COUNT(o.id) AS orders_count, COALESCE(SUM(o.total), 0) AS spent FROM orders o JOIN users u ON u.id = o.user_id WHERE o.restaurant_id = ? GROUP BY u.id HAVING orders_count > 1 ORDER BY orders_count DESC, spent DESC'],
    'earnings' => ['Earnings Report', "SELECT order_number, created_at, subtotal, discount_amount, delivery_fee, total, payment_status, order_status FROM orders WHERE restaurant_id = ? ORDER BY created_at DESC"],
];

[$title, $query] = $reports[$type] ?? $reports['best_items'];
$stmt = $pdo->prepare($query);
$stmt->execute([$restaurantId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (!$rows) {
    $rows = [['message' => 'No data available']];
}
$headers = array_keys($rows[0]);
$fileBase = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title));

if ($format === 'excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fileBase . '.xls"');
    echo '<table><thead><tr>';
    foreach ($headers as $header) echo '<th>' . e($header) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($headers as $header) echo '<td>' . e($row[$header] ?? '') . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
    exit;
}

if ($format === 'pdf') {
    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title><?= e($title) ?> | Muncho</title><style>body{font-family:Arial,sans-serif;margin:32px;color:#111827}table{border-collapse:collapse;width:100%;margin-top:22px}th,td{border:1px solid #d1d5db;padding:10px;text-align:left}th{background:#f3f4f6}@media print{button{display:none}}</style></head><body><button onclick="window.print()">Print / Save as PDF</button><h1><?= e($title) ?></h1><p><?= e($restaurant['name']) ?> - generated <?= e(date('d M Y, h:i A')) ?></p><table><thead><tr><?php foreach ($headers as $header): ?><th><?= e($header) ?></th><?php endforeach; ?></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><?php foreach ($headers as $header): ?><td><?= e($row[$header] ?? '') ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table><script>window.addEventListener('load',function(){setTimeout(function(){window.print();},300);});</script></body></html>
    <?php
    exit;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $fileBase . '.csv"');
$output = fopen('php://output', 'w');
fputcsv($output, $headers);
foreach ($rows as $row) {
    fputcsv($output, array_map(static fn($header) => $row[$header] ?? '', $headers));
}
fclose($output);
exit;
