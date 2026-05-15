<?php
require_once __DIR__ . '/../includes/init.php';

$admin = require_admin($pdo);

$type = $_GET['type'] ?? 'daily_sales';
$format = $_GET['format'] ?? 'csv';

$reports = [
    'daily_sales' => [
        'title' => 'Daily Sales Report',
        'query' => "SELECT DATE(created_at) AS report_date, COUNT(*) AS orders_count, COALESCE(SUM(total), 0) AS revenue
                    FROM orders
                    WHERE order_status <> 'Rejected'
                    GROUP BY DATE(created_at)
                    ORDER BY report_date DESC",
    ],
    'monthly_revenue' => [
        'title' => 'Monthly Revenue Report',
        'query' => "SELECT DATE_FORMAT(created_at, '%Y-%m') AS report_month, COUNT(*) AS orders_count, COALESCE(SUM(total), 0) AS revenue
                    FROM orders
                    WHERE order_status <> 'Rejected'
                    GROUP BY YEAR(created_at), MONTH(created_at)
                    ORDER BY YEAR(created_at) DESC, MONTH(created_at) DESC",
    ],
    'restaurant_performance' => [
        'title' => 'Restaurant Performance Report',
        'query' => "SELECT r.name, r.cuisine, r.status, COUNT(o.id) AS orders_count, COALESCE(SUM(o.total), 0) AS revenue, ROUND(AVG(rv.rating), 1) AS average_rating
                    FROM restaurants r
                    LEFT JOIN orders o ON o.restaurant_id = r.id AND o.order_status <> 'Rejected'
                    LEFT JOIN reviews rv ON rv.restaurant_id = r.id
                    GROUP BY r.id
                    ORDER BY revenue DESC",
    ],
    'user_growth' => [
        'title' => 'User Growth Report',
        'query' => "SELECT DATE(created_at) AS joined_date, COUNT(*) AS new_users
                    FROM users
                    GROUP BY DATE(created_at)
                    ORDER BY joined_date DESC",
    ],
    'order_completion' => [
        'title' => 'Order Completion Report',
        'query' => "SELECT order_status, COUNT(*) AS orders_count, COALESCE(SUM(total), 0) AS order_value
                    FROM orders
                    GROUP BY order_status
                    ORDER BY orders_count DESC",
    ],
    'payments' => [
        'title' => 'Payment Report',
        'query' => "SELECT order_number, payment_method, payment_status, total, created_at
                    FROM orders
                    ORDER BY created_at DESC",
    ],
    'daily_close' => [
        'title' => 'Daily Closing Report',
        'query' => "SELECT close_date, orders_count, delivered_orders, open_orders, gross_sales,
                           paid_collections, cod_pending, platform_commission, rider_cost,
                           seller_payable, refunds_completed, expenses, net_profit, cash_movement,
                           status, closed_at
                    FROM daily_closing_reports
                    ORDER BY close_date DESC",
    ],
];

$reportParams = [];
if ($type === 'finance') {
    $isValidDate = static function ($date) {
        $parsed = DateTime::createFromFormat('Y-m-d', (string) $date);
        return $parsed && $parsed->format('Y-m-d') === $date;
    };
    $dateFrom = $isValidDate($_GET['date_from'] ?? '') ? $_GET['date_from'] : date('Y-m-01');
    $dateTo = $isValidDate($_GET['date_to'] ?? '') ? $_GET['date_to'] : date('Y-m-d');
    if ($dateFrom > $dateTo) {
        [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
    }

    $allowedStatuses = ['Pending', 'Preparing', 'Out for delivery', 'Delivered', 'Rejected'];
    $paymentStatuses = ['Unpaid', 'Paid', 'Failed', 'Refund Pending', 'Refunded'];
    $statusFilter = trim($_GET['status'] ?? '');
    $paymentFilter = trim($_GET['payment_status'] ?? '');
    $whereParts = ['o.created_at >= ?', 'o.created_at < ?'];
    $reportParams = [
        $dateFrom . ' 00:00:00',
        date('Y-m-d', strtotime($dateTo . ' +1 day')) . ' 00:00:00',
    ];

    if (in_array($statusFilter, $allowedStatuses, true)) {
        $whereParts[] = 'o.order_status = ?';
        $reportParams[] = $statusFilter;
    }
    if (in_array($paymentFilter, $paymentStatuses, true)) {
        $whereParts[] = 'o.payment_status = ?';
        $reportParams[] = $paymentFilter;
    }

    $where = 'WHERE ' . implode(' AND ', $whereParts);
    $report = [
        'title' => 'Finance Detail Report',
        'query' => "SELECT o.order_number, DATE(o.created_at) AS order_date, u.name AS customer,
                           r.name AS restaurant, o.subtotal, o.discount_amount, o.delivery_fee, o.total,
                           o.payment_method, o.payment_status, o.order_status
                    FROM orders o
                    JOIN users u ON u.id = o.user_id
                    JOIN restaurants r ON r.id = o.restaurant_id
                    $where
                    ORDER BY o.created_at DESC",
    ];
} else {
    $report = $reports[$type] ?? $reports['daily_sales'];
}

$stmt = $pdo->prepare($report['query']);
$stmt->execute($reportParams);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$headers = $rows ? array_keys($rows[0]) : ['message'];
if (!$rows) {
    $rows = [['message' => 'No data available']];
}

$fileBase = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $report['title']));

if ($format === 'excel') {
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fileBase . '.xls"');
    echo "<table><thead><tr>";
    foreach ($headers as $header) {
        echo '<th>' . e($header) . '</th>';
    }
    echo "</tr></thead><tbody>";
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($headers as $header) {
            echo '<td>' . e($row[$header] ?? '') . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table>';
    exit;
}

if ($format === 'pdf') {
    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title><?= e($report['title']) ?> | Muncho</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 32px; color: #111827; }
            h1 { margin-bottom: 4px; }
            p { color: #6b7280; }
            table { border-collapse: collapse; width: 100%; margin-top: 24px; }
            th, td { border: 1px solid #d1d5db; padding: 10px; text-align: left; }
            th { background: #f3f4f6; }
            @media print { button { display: none; } }
        </style>
    </head>
    <body>
        <button onclick="window.print()">Print / Save as PDF</button>
        <h1><?= e($report['title']) ?></h1>
        <p>Generated by Muncho Admin Portal on <?= e(date('d M Y, h:i A')) ?>.</p>
        <table>
            <thead><tr><?php foreach ($headers as $header): ?><th><?= e($header) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr><?php foreach ($headers as $header): ?><td><?= e($row[$header] ?? '') ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
    </body>
    </html>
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
