<?php

function muncho_table_exists($pdo, $table)
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

function muncho_column_exists($pdo, $table, $column)
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function muncho_add_column($pdo, $table, $column, $definition)
{
    if (!muncho_table_exists($pdo, $table) || muncho_column_exists($pdo, $table, $column)) {
        return;
    }

    $pdo->exec('ALTER TABLE `' . str_replace('`', '', $table) . '` ADD COLUMN `' . str_replace('`', '', $column) . '` ' . $definition);
}

function ensure_final_modules_schema($pdo)
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    muncho_add_column($pdo, 'addresses', 'latitude', 'DECIMAL(10,7) NULL AFTER `area`');
    muncho_add_column($pdo, 'addresses', 'longitude', 'DECIMAL(10,7) NULL AFTER `latitude`');
    muncho_add_column($pdo, 'restaurants', 'city', 'VARCHAR(80) NULL AFTER `location`');
    muncho_add_column($pdo, 'restaurants', 'latitude', 'DECIMAL(10,7) NULL AFTER `city`');
    muncho_add_column($pdo, 'restaurants', 'longitude', 'DECIMAL(10,7) NULL AFTER `latitude`');
    muncho_add_column($pdo, 'orders', 'payment_transaction_id', 'VARCHAR(80) NULL AFTER `payment_status`');
    muncho_add_column($pdo, 'orders', 'refund_status', "ENUM('none','pending','approved','rejected','completed') NOT NULL DEFAULT 'none' AFTER `payment_transaction_id`");

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS platform_settings (
            setting_key VARCHAR(80) PRIMARY KEY,
            setting_value TEXT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB"
    );
    $defaultSettings = [
        'commission_percent' => '12',
        'tax_percent' => '5',
        'default_delivery_charge' => '120',
        'default_min_order' => '300',
        'rider_delivery_fee' => '150',
        'refund_window_hours' => '24',
        'daily_close_time' => '23:59',
        'cod_collection_policy' => 'Riders submit COD cash before daily close.',
    ];
    $settingStmt = $pdo->prepare('INSERT IGNORE INTO platform_settings (setting_key, setting_value) VALUES (?, ?)');
    foreach ($defaultSettings as $settingKey => $settingValue) {
        $settingStmt->execute([$settingKey, $settingValue]);
    }

    if (muncho_table_exists($pdo, 'orders')) {
        try {
            $pdo->exec("ALTER TABLE orders MODIFY payment_status ENUM('Unpaid','Paid','Failed','Refund Pending','Refunded') NOT NULL DEFAULT 'Unpaid'");
        } catch (Throwable $exception) {
            // Older local MySQL builds may reject repeated enum alters. Existing columns still work.
        }
    }

    if (muncho_table_exists($pdo, 'notifications')) {
        try {
            $pdo->exec("ALTER TABLE notifications MODIFY recipient_type ENUM('customer','seller','admin','rider') NOT NULL");
        } catch (Throwable $exception) {
        }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS delivery_riders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            full_name VARCHAR(120) NOT NULL,
            email VARCHAR(150) NOT NULL UNIQUE,
            phone VARCHAR(30) NOT NULL,
            cnic VARCHAR(30) NOT NULL,
            vehicle_type VARCHAR(60) NOT NULL,
            vehicle_number VARCHAR(60) NOT NULL,
            city VARCHAR(80) NOT NULL,
            password VARCHAR(255) NOT NULL,
            availability_status ENUM('Online','Offline') NOT NULL DEFAULT 'Offline',
            status ENUM('pending','approved','blocked') NOT NULL DEFAULT 'approved',
            current_lat DECIMAL(10,7) NULL,
            current_long DECIMAL(10,7) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_delivery_riders_city_status (city, status, availability_status)
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS delivery_assignments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            rider_id INT NULL,
            assigned_by INT NULL,
            status ENUM('Pending','Accepted','Picked Up','On The Way','Delivered','Cancelled') NOT NULL DEFAULT 'Pending',
            delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 150.00,
            assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            accepted_at DATETIME NULL,
            picked_up_at DATETIME NULL,
            delivered_at DATETIME NULL,
            cancelled_at DATETIME NULL,
            notes VARCHAR(255) NULL,
            UNIQUE KEY unique_delivery_order (order_id),
            INDEX idx_delivery_rider_status (rider_id, status),
            CONSTRAINT fk_delivery_assignment_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            CONSTRAINT fk_delivery_assignment_rider FOREIGN KEY (rider_id) REFERENCES delivery_riders(id) ON DELETE SET NULL,
            CONSTRAINT fk_delivery_assignment_admin FOREIGN KEY (assigned_by) REFERENCES admins(id) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS delivery_earnings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rider_id INT NOT NULL,
            assignment_id INT NOT NULL,
            order_id INT NOT NULL,
            amount DECIMAL(10,2) NOT NULL DEFAULT 150.00,
            earning_date DATE NOT NULL,
            status ENUM('pending','paid') NOT NULL DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_delivery_earning_assignment (assignment_id),
            INDEX idx_delivery_earnings_rider_date (rider_id, earning_date),
            CONSTRAINT fk_delivery_earning_rider FOREIGN KEY (rider_id) REFERENCES delivery_riders(id) ON DELETE CASCADE,
            CONSTRAINT fk_delivery_earning_assignment FOREIGN KEY (assignment_id) REFERENCES delivery_assignments(id) ON DELETE CASCADE,
            CONSTRAINT fk_delivery_earning_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS delivery_tracking_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            assignment_id INT NOT NULL,
            order_id INT NOT NULL,
            rider_id INT NOT NULL,
            status VARCHAR(40) NOT NULL,
            current_lat DECIMAL(10,7) NULL,
            current_long DECIMAL(10,7) NULL,
            message VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_delivery_tracking_order (order_id, created_at),
            CONSTRAINT fk_delivery_tracking_assignment FOREIGN KEY (assignment_id) REFERENCES delivery_assignments(id) ON DELETE CASCADE,
            CONSTRAINT fk_delivery_tracking_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            CONSTRAINT fk_delivery_tracking_rider FOREIGN KEY (rider_id) REFERENCES delivery_riders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS delivery_proofs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            assignment_id INT NOT NULL,
            order_id INT NOT NULL,
            rider_id INT NOT NULL,
            proof_type ENUM('delivery_image','signature_image') NOT NULL DEFAULT 'delivery_image',
            file_path VARCHAR(255) NOT NULL,
            uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_delivery_proofs_order (order_id),
            CONSTRAINT fk_delivery_proof_assignment FOREIGN KEY (assignment_id) REFERENCES delivery_assignments(id) ON DELETE CASCADE,
            CONSTRAINT fk_delivery_proof_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            CONSTRAINT fk_delivery_proof_rider FOREIGN KEY (rider_id) REFERENCES delivery_riders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS payments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            user_id INT NOT NULL,
            payment_method ENUM('Cash on Delivery','Credit Card','Debit Card','JazzCash','Easypaisa','Wallet Balance') NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            transaction_id VARCHAR(80) NOT NULL UNIQUE,
            payment_status ENUM('Pending','Completed','Failed','Refund Pending','Refunded') NOT NULL DEFAULT 'Pending',
            gateway_response VARCHAR(255) NULL,
            paid_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_payments_order (order_id),
            INDEX idx_payments_user (user_id),
            CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            CONSTRAINT fk_payments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS refund_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            user_id INT NOT NULL,
            restaurant_id INT NOT NULL,
            payment_id INT NULL,
            reason ENUM('wrong order','delayed delivery','missing item','payment issue','other') NOT NULL,
            details TEXT NULL,
            amount DECIMAL(10,2) NOT NULL,
            status ENUM('pending','approved','rejected','completed') NOT NULL DEFAULT 'pending',
            admin_note VARCHAR(255) NULL,
            requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            resolved_at DATETIME NULL,
            INDEX idx_refunds_status (status, requested_at),
            CONSTRAINT fk_refunds_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
            CONSTRAINT fk_refunds_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_refunds_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE,
            CONSTRAINT fk_refunds_payment FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS wallet_transactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            order_id INT NULL,
            type ENUM('credit','debit','refund') NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            balance_after DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            description VARCHAR(255) NOT NULL,
            transaction_id VARCHAR(80) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_wallet_user_created (user_id, created_at),
            CONSTRAINT fk_wallet_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_wallet_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS chat_messages (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            sender_type ENUM('customer','seller','rider','admin') NOT NULL,
            sender_id INT NOT NULL,
            receiver_type ENUM('customer','seller','rider','admin') NOT NULL,
            receiver_id INT NOT NULL,
            message TEXT NOT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_chat_order_created (order_id, created_at),
            INDEX idx_chat_receiver (receiver_type, receiver_id, is_read),
            CONSTRAINT fk_chat_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS sms_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            recipient_phone VARCHAR(30) NOT NULL,
            recipient_type VARCHAR(30) NOT NULL,
            recipient_id INT NULL,
            message VARCHAR(500) NOT NULL,
            status ENUM('queued','sent','failed') NOT NULL DEFAULT 'sent',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_sms_created (created_at)
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS email_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            recipient_email VARCHAR(150) NOT NULL,
            recipient_type VARCHAR(30) NOT NULL,
            recipient_id INT NULL,
            subject VARCHAR(180) NOT NULL,
            message TEXT NOT NULL,
            status ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
            error_message VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_email_created (created_at)
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS platform_finance_ledger (
            id INT AUTO_INCREMENT PRIMARY KEY,
            entry_type ENUM('capital','income','expense','seller_payout','rider_payout','refund','adjustment') NOT NULL,
            direction ENUM('in','out') NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            category VARCHAR(80) NULL,
            reference_type VARCHAR(40) NULL,
            reference_id INT NULL,
            description VARCHAR(255) NOT NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_finance_ledger_type_created (entry_type, created_at),
            INDEX idx_finance_ledger_reference (reference_type, reference_id),
            CONSTRAINT fk_finance_ledger_admin FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS daily_closing_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            close_date DATE NOT NULL UNIQUE,
            orders_count INT NOT NULL DEFAULT 0,
            delivered_orders INT NOT NULL DEFAULT 0,
            open_orders INT NOT NULL DEFAULT 0,
            rejected_orders INT NOT NULL DEFAULT 0,
            gross_sales DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            paid_collections DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            online_collections DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            cod_collections DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            cod_pending DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            item_revenue DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            platform_commission DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            tax_estimate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            delivery_revenue DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            rider_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            seller_payable DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            refunds_completed DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            expenses DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            capital_in DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            seller_payouts_paid DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            rider_payouts_paid DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            net_profit DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            cash_in DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            cash_out DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            cash_movement DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            status ENUM('draft','closed') NOT NULL DEFAULT 'closed',
            notes VARCHAR(255) NULL,
            closed_by INT NULL,
            closed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_daily_close_status (status, close_date),
            CONSTRAINT fk_daily_close_admin FOREIGN KEY (closed_by) REFERENCES admins(id) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS seller_payouts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            restaurant_id INT NOT NULL,
            date_from DATE NOT NULL,
            date_to DATE NOT NULL,
            orders_count INT NOT NULL DEFAULT 0,
            item_revenue DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            commission_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            payout_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            status ENUM('pending','paid','cancelled') NOT NULL DEFAULT 'pending',
            payout_method VARCHAR(60) NULL,
            transaction_id VARCHAR(80) NULL,
            notes VARCHAR(255) NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            paid_at DATETIME NULL,
            INDEX idx_seller_payout_restaurant_status (restaurant_id, status, date_from, date_to),
            CONSTRAINT fk_seller_payout_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE,
            CONSTRAINT fk_seller_payout_admin FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS rider_payouts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rider_id INT NOT NULL,
            date_from DATE NOT NULL,
            date_to DATE NOT NULL,
            deliveries_count INT NOT NULL DEFAULT 0,
            payout_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            status ENUM('pending','paid','cancelled') NOT NULL DEFAULT 'pending',
            payout_method VARCHAR(60) NULL,
            transaction_id VARCHAR(80) NULL,
            notes VARCHAR(255) NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            paid_at DATETIME NULL,
            INDEX idx_rider_payout_rider_status (rider_id, status, date_from, date_to),
            CONSTRAINT fk_rider_payout_rider FOREIGN KEY (rider_id) REFERENCES delivery_riders(id) ON DELETE CASCADE,
            CONSTRAINT fk_rider_payout_admin FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
        ) ENGINE=InnoDB"
    );

    seed_final_modules_demo_data($pdo);
}

function seed_final_modules_demo_data($pdo)
{
    $riderCount = (int) $pdo->query('SELECT COUNT(*) FROM delivery_riders')->fetchColumn();
    if ($riderCount === 0) {
        $hash = password_hash('Password123', PASSWORD_DEFAULT);
        $riders = [
            ['Ali Raza', 'rider1@muncho.test', '03000000001', '35202-0000001-1', 'Bike', 'LEA-1001', 'Lahore', 'Online', 31.5204, 74.3587],
            ['Sara Khan', 'rider2@muncho.test', '03000000002', '35202-0000002-2', 'Bike', 'LEB-1002', 'Lahore', 'Online', 31.5104, 74.3487],
            ['Usman Malik', 'rider3@muncho.test', '03000000003', '35202-0000003-3', 'Car', 'LEC-1003', 'Lahore', 'Offline', 31.5004, 74.3387],
            ['Hina Noor', 'rider4@muncho.test', '03000000004', '35202-0000004-4', 'Bike', 'LED-1004', 'Karachi', 'Online', 24.8607, 67.0011],
            ['Ahmed Butt', 'rider5@muncho.test', '03000000005', '35202-0000005-5', 'Rickshaw', 'LEE-1005', 'Islamabad', 'Offline', 33.6844, 73.0479],
            ['Ayesha Iqbal', 'rider6@muncho.test', '03000000006', '35202-0000006-6', 'Bike', 'LEF-1006', 'Lahore', 'Online', 31.5304, 74.3687],
            ['Bilal Shah', 'rider7@muncho.test', '03000000007', '35202-0000007-7', 'Van', 'LEG-1007', 'Faisalabad', 'Offline', 31.4504, 73.1350],
            ['Mariam Saeed', 'rider8@muncho.test', '03000000008', '35202-0000008-8', 'Bike', 'LEH-1008', 'Rawalpindi', 'Online', 33.5651, 73.0169],
            ['Danish Ali', 'rider9@muncho.test', '03000000009', '35202-0000009-9', 'Bike', 'LEI-1009', 'Multan', 'Offline', 30.1575, 71.5249],
            ['Zoya Sheikh', 'rider10@muncho.test', '03000000010', '35202-0000010-0', 'Car', 'LEJ-1010', 'Lahore', 'Online', 31.5404, 74.3787],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO delivery_riders (full_name, email, phone, cnic, vehicle_type, vehicle_number, city, password, availability_status, status, current_lat, current_long)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($riders as $row) {
            $stmt->execute([$row[0], $row[1], $row[2], $row[3], $row[4], $row[5], $row[6], $hash, $row[7], 'approved', $row[8], $row[9]]);
        }
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn() === 0) {
        $orders = $pdo->query('SELECT id, user_id, payment_method, total, payment_status FROM orders ORDER BY id LIMIT 10')->fetchAll();
        foreach ($orders as $order) {
            $status = $order['payment_status'] === 'Paid' ? 'Completed' : 'Pending';
            $stmt = $pdo->prepare(
                'INSERT IGNORE INTO payments (order_id, user_id, payment_method, amount, transaction_id, payment_status, gateway_response, paid_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $order['id'],
                $order['user_id'],
                in_array($order['payment_method'], ['Cash on Delivery', 'Credit Card', 'Debit Card', 'JazzCash', 'Easypaisa', 'Wallet Balance'], true) ? $order['payment_method'] : 'Cash on Delivery',
                $order['total'],
                'DEMO' . $order['id'],
                $status,
                'Seeded demo payment',
                $status === 'Completed' ? date('Y-m-d H:i:s') : null,
            ]);
        }
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM wallet_transactions')->fetchColumn() === 0) {
        $users = $pdo->query('SELECT id FROM users ORDER BY id LIMIT 10')->fetchAll();
        foreach ($users as $user) {
            record_wallet_transaction($pdo, $user['id'], null, 'credit', 1500, 'Demo wallet top-up');
        }
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM delivery_assignments')->fetchColumn() === 0) {
        $riderId = (int) $pdo->query("SELECT id FROM delivery_riders WHERE status = 'approved' ORDER BY availability_status = 'Online' DESC, id LIMIT 1")->fetchColumn();
        $adminId = (int) ($pdo->query('SELECT id FROM admins ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
        $orders = $pdo->query("SELECT id FROM orders WHERE order_status IN ('Pending','Preparing','Out for delivery') ORDER BY id LIMIT 5")->fetchAll();
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO delivery_assignments (order_id, rider_id, assigned_by, status, delivery_fee, notes)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($orders as $order) {
            $stmt->execute([$order['id'], $riderId ?: null, $adminId ?: null, 'Pending', delivery_fee_amount(), 'Demo assignment']);
        }
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM delivery_tracking_logs')->fetchColumn() === 0) {
        $assignments = $pdo->query(
            'SELECT da.*, dr.current_lat, dr.current_long
             FROM delivery_assignments da
             JOIN delivery_riders dr ON dr.id = da.rider_id
             LIMIT 10'
        )->fetchAll();
        $stmt = $pdo->prepare(
            'INSERT INTO delivery_tracking_logs (assignment_id, order_id, rider_id, status, current_lat, current_long, message)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($assignments as $assignment) {
            $stmt->execute([$assignment['id'], $assignment['order_id'], $assignment['rider_id'], $assignment['status'], $assignment['current_lat'], $assignment['current_long'], 'Demo tracking record']);
        }
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM chat_messages')->fetchColumn() === 0) {
        $orders = $pdo->query('SELECT id, user_id, restaurant_id FROM orders ORDER BY id LIMIT 5')->fetchAll();
        $stmt = $pdo->prepare(
            'INSERT INTO chat_messages (order_id, sender_type, sender_id, receiver_type, receiver_id, message)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($orders as $order) {
            $stmt->execute([$order['id'], 'customer', $order['user_id'], 'seller', $order['restaurant_id'], 'Demo chat: please keep me updated about this order.']);
        }
    }

    if ((int) $pdo->query('SELECT COUNT(*) FROM platform_finance_ledger')->fetchColumn() === 0) {
        $adminId = (int) ($pdo->query('SELECT id FROM admins ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
        record_finance_ledger($pdo, 'capital', 'in', 100000, 'Opening business capital for Muncho operations.', $adminId ?: null, 'Owner Investment');
        record_finance_ledger($pdo, 'expense', 'out', 7500, 'Demo launch marketing spend.', $adminId ?: null, 'Marketing');
    }
}

function delivery_fee_amount($pdoInstance = null)
{
    if (!$pdoInstance) {
        global $pdo;
        $pdoInstance = $pdo ?? null;
    }

    if ($pdoInstance instanceof PDO) {
        try {
            return max(0, (float) platform_setting_value($pdoInstance, 'rider_delivery_fee', 150));
        } catch (Throwable $exception) {
            return 150.00;
        }
    }

    return 150.00;
}

function generate_transaction_id($prefix = 'TXN')
{
    return strtoupper($prefix) . date('YmdHis') . random_int(1000, 9999);
}

function payment_status_for_order($method, $gatewayStatus)
{
    if ($gatewayStatus === 'Completed') {
        return 'Paid';
    }
    if ($gatewayStatus === 'Failed') {
        return 'Failed';
    }
    return 'Unpaid';
}

function wallet_balance($pdo, $userId)
{
    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(CASE WHEN type IN ('credit','refund') THEN amount ELSE -amount END), 0)
         FROM wallet_transactions
         WHERE user_id = ?"
    );
    $stmt->execute([(int) $userId]);
    return (float) $stmt->fetchColumn();
}

function record_wallet_transaction($pdo, $userId, $orderId, $type, $amount, $description)
{
    $amount = max(0, (float) $amount);
    $current = wallet_balance($pdo, $userId);
    $balanceAfter = in_array($type, ['credit', 'refund'], true) ? $current + $amount : $current - $amount;
    $transactionId = generate_transaction_id($type === 'debit' ? 'WDR' : 'WAL');

    $stmt = $pdo->prepare(
        'INSERT INTO wallet_transactions (user_id, order_id, type, amount, balance_after, description, transaction_id)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([(int) $userId, $orderId ?: null, $type, $amount, $balanceAfter, substr($description, 0, 255), $transactionId]);
    return $transactionId;
}

function record_finance_ledger($pdo, $entryType, $direction, $amount, $description, $adminId = null, $category = null, $referenceType = null, $referenceId = null)
{
    $amount = round(max(0, (float) $amount), 2);
    if ($amount <= 0) {
        return null;
    }

    $allowedTypes = ['capital', 'income', 'expense', 'seller_payout', 'rider_payout', 'refund', 'adjustment'];
    $entryType = in_array($entryType, $allowedTypes, true) ? $entryType : 'adjustment';
    $direction = $direction === 'out' ? 'out' : 'in';

    $stmt = $pdo->prepare(
        'INSERT INTO platform_finance_ledger
            (entry_type, direction, amount, category, reference_type, reference_id, description, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $entryType,
        $direction,
        $amount,
        $category ? substr((string) $category, 0, 80) : null,
        $referenceType ? substr((string) $referenceType, 0, 40) : null,
        $referenceId ? (int) $referenceId : null,
        substr((string) $description, 0, 255),
        $adminId ? (int) $adminId : null,
    ]);

    return (int) $pdo->lastInsertId();
}

function platform_setting_value($pdo, $key, $default = null)
{
    $stmt = $pdo->prepare('SELECT setting_value FROM platform_settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return $value !== false ? $value : $default;
}

function record_payment($pdo, $orderId, $userId, $method, $amount, $gatewayStatus, $gatewayResponse = null)
{
    $transactionId = generate_transaction_id(match ($method) {
        'JazzCash' => 'JC',
        'Easypaisa' => 'EP',
        'Wallet Balance' => 'WAL',
        'Credit Card' => 'CC',
        'Debit Card' => 'DC',
        default => 'COD',
    });
    $paidAt = $gatewayStatus === 'Completed' ? date('Y-m-d H:i:s') : null;

    $stmt = $pdo->prepare(
        'INSERT INTO payments (order_id, user_id, payment_method, amount, transaction_id, payment_status, gateway_response, paid_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        (int) $orderId,
        (int) $userId,
        $method,
        (float) $amount,
        $transactionId,
        $gatewayStatus,
        $gatewayResponse ?: 'FYP simulated gateway',
        $paidAt,
    ]);

    $stmt = $pdo->prepare('UPDATE orders SET payment_status = ?, payment_transaction_id = ? WHERE id = ?');
    $stmt->execute([payment_status_for_order($method, $gatewayStatus), $transactionId, (int) $orderId]);

    return ['id' => (int) $pdo->lastInsertId(), 'transaction_id' => $transactionId];
}

function latest_payment_for_order($pdo, $orderId)
{
    $stmt = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([(int) $orderId]);
    return $stmt->fetch() ?: null;
}

function active_delivery_assignment($pdo, $orderId)
{
    $stmt = $pdo->prepare(
        'SELECT da.*, dr.full_name AS rider_name, dr.phone AS rider_phone, dr.vehicle_type, dr.vehicle_number, dr.current_lat, dr.current_long
         FROM delivery_assignments da
         LEFT JOIN delivery_riders dr ON dr.id = da.rider_id
         WHERE da.order_id = ?
         LIMIT 1'
    );
    $stmt->execute([(int) $orderId]);
    return $stmt->fetch() ?: null;
}

function log_delivery_tracking($pdo, $assignment, $status, $message = null)
{
    if (!$assignment || empty($assignment['rider_id'])) {
        return;
    }

    $stmt = $pdo->prepare(
        'SELECT current_lat, current_long FROM delivery_riders WHERE id = ? LIMIT 1'
    );
    $stmt->execute([(int) $assignment['rider_id']]);
    $rider = $stmt->fetch() ?: ['current_lat' => null, 'current_long' => null];

    $insert = $pdo->prepare(
        'INSERT INTO delivery_tracking_logs (assignment_id, order_id, rider_id, status, current_lat, current_long, message)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $insert->execute([
        (int) $assignment['id'],
        (int) $assignment['order_id'],
        (int) $assignment['rider_id'],
        $status,
        $rider['current_lat'],
        $rider['current_long'],
        $message ? substr((string) $message, 0, 255) : null,
    ]);
}

function can_transition_delivery_status($currentStatus, $nextStatus)
{
    if ($currentStatus === $nextStatus) {
        return true;
    }

    $flow = [
        'Pending' => ['Accepted', 'Cancelled'],
        'Accepted' => ['Picked Up', 'Cancelled'],
        'Picked Up' => ['On The Way', 'Cancelled'],
        'On The Way' => ['Delivered', 'Cancelled'],
        'Delivered' => [],
        'Cancelled' => [],
    ];

    return in_array($nextStatus, $flow[$currentStatus] ?? [], true);
}

function update_delivery_status($pdo, $assignment, $nextStatus, $actorMessage = null)
{
    if (!$assignment || !can_transition_delivery_status($assignment['status'], $nextStatus)) {
        return false;
    }

    $timestampColumn = match ($nextStatus) {
        'Accepted' => 'accepted_at',
        'Picked Up' => 'picked_up_at',
        'Delivered' => 'delivered_at',
        'Cancelled' => 'cancelled_at',
        default => null,
    };

    $set = ['status = ?'];
    $params = [$nextStatus];
    if ($timestampColumn) {
        $set[] = $timestampColumn . ' = NOW()';
    }

    $params[] = (int) $assignment['id'];
    $stmt = $pdo->prepare('UPDATE delivery_assignments SET ' . implode(', ', $set) . ' WHERE id = ?');
    $stmt->execute($params);

    if (in_array($nextStatus, ['Accepted', 'Picked Up', 'On The Way'], true)) {
        $stmt = $pdo->prepare("UPDATE orders SET order_status = 'Out for delivery' WHERE id = ? AND order_status <> 'Delivered'");
        $stmt->execute([(int) $assignment['order_id']]);
    }

    if ($nextStatus === 'Delivered') {
        $stmt = $pdo->prepare("UPDATE orders SET order_status = 'Delivered', payment_status = CASE WHEN payment_method = 'Cash on Delivery' THEN 'Paid' ELSE payment_status END WHERE id = ?");
        $stmt->execute([(int) $assignment['order_id']]);

        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO delivery_earnings (rider_id, assignment_id, order_id, amount, earning_date, status)
             VALUES (?, ?, ?, ?, CURDATE(), ?)'
        );
        $stmt->execute([
            (int) $assignment['rider_id'],
            (int) $assignment['id'],
            (int) $assignment['order_id'],
            (float) $assignment['delivery_fee'],
            'pending',
        ]);
    }

    if ($nextStatus === 'Cancelled') {
        $stmt = $pdo->prepare("UPDATE orders SET order_status = 'Rejected' WHERE id = ? AND order_status <> 'Delivered'");
        $stmt->execute([(int) $assignment['order_id']]);
    }

    $fresh = $assignment;
    $fresh['status'] = $nextStatus;
    log_delivery_tracking($pdo, $fresh, $nextStatus, $actorMessage);
    return true;
}

function simulated_sms($pdo, $phone, $recipientType, $recipientId, $message)
{
    if (trim((string) $phone) === '') {
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO sms_logs (recipient_phone, recipient_type, recipient_id, message, status)
         VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        clean_phone($phone),
        substr((string) $recipientType, 0, 30),
        $recipientId ? (int) $recipientId : null,
        substr((string) $message, 0, 500),
        'sent',
    ]);
}

function simulated_email_log($pdo, $email, $recipientType, $recipientId, $subject, $message, $status = 'queued', $error = null)
{
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO email_logs (recipient_email, recipient_type, recipient_id, subject, message, status, error_message)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        normalized_email($email),
        substr((string) $recipientType, 0, 30),
        $recipientId ? (int) $recipientId : null,
        substr((string) $subject, 0, 180),
        (string) $message,
        $status,
        $error ? substr((string) $error, 0, 255) : null,
    ]);
}

function current_actor()
{
    $role = $_SESSION['auth_role'] ?? '';
    $id = $_SESSION['auth_id'] ?? null;
    if (!$role || !$id) {
        return null;
    }
    return ['type' => $role, 'id' => (int) $id];
}
