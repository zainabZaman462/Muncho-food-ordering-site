-- Muncho final remaining modules migration
-- Safe extension file: does not drop existing data or tables.
-- Import after database/muncho.sql if you want to create the new modules manually.
-- Demo rider password for seeded riders: Password123

CREATE DATABASE IF NOT EXISTS muncho_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE muncho_db;

ALTER TABLE addresses
    ADD COLUMN IF NOT EXISTS latitude DECIMAL(10,7) NULL AFTER area,
    ADD COLUMN IF NOT EXISTS longitude DECIMAL(10,7) NULL AFTER latitude;

ALTER TABLE restaurants
    ADD COLUMN IF NOT EXISTS city VARCHAR(80) NULL AFTER location,
    ADD COLUMN IF NOT EXISTS latitude DECIMAL(10,7) NULL AFTER city,
    ADD COLUMN IF NOT EXISTS longitude DECIMAL(10,7) NULL AFTER latitude;

ALTER TABLE orders
    MODIFY payment_status ENUM('Unpaid','Paid','Failed','Refund Pending','Refunded') NOT NULL DEFAULT 'Unpaid',
    ADD COLUMN IF NOT EXISTS payment_transaction_id VARCHAR(80) NULL AFTER payment_status,
    ADD COLUMN IF NOT EXISTS refund_status ENUM('none','pending','approved','rejected','completed') NOT NULL DEFAULT 'none' AFTER payment_transaction_id;

ALTER TABLE notifications
    MODIFY recipient_type ENUM('customer','seller','admin','rider') NOT NULL;

CREATE TABLE IF NOT EXISTS platform_settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO platform_settings (setting_key, setting_value) VALUES
    ('commission_percent', '12'),
    ('tax_percent', '5'),
    ('default_delivery_charge', '120'),
    ('default_min_order', '300'),
    ('rider_delivery_fee', '150'),
    ('refund_window_hours', '24'),
    ('daily_close_time', '23:59'),
    ('cod_collection_policy', 'Riders submit COD cash before daily close.')
ON DUPLICATE KEY UPDATE setting_value = setting_value;

CREATE TABLE IF NOT EXISTS delivery_riders (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS delivery_assignments (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS delivery_earnings (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS delivery_tracking_logs (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS delivery_proofs (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS refund_requests (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wallet_transactions (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS chat_messages (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sms_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    recipient_phone VARCHAR(30) NOT NULL,
    recipient_type VARCHAR(30) NOT NULL,
    recipient_id INT NULL,
    message VARCHAR(500) NOT NULL,
    status ENUM('queued','sent','failed') NOT NULL DEFAULT 'sent',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sms_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS email_logs (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS platform_finance_ledger (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS daily_closing_reports (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS seller_payouts (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rider_payouts (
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
) ENGINE=InnoDB;

INSERT IGNORE INTO delivery_riders
    (full_name, email, phone, cnic, vehicle_type, vehicle_number, city, password, availability_status, status, current_lat, current_long)
VALUES
    ('Ali Raza', 'rider1@muncho.test', '03000000001', '35202-0000001-1', 'Bike', 'LEA-1001', 'Lahore', '$2y$10$UQQxgMoNArfVq8yZo7VRNeCtH1hXO1AFdGt3lV/OYInT.doICXTKC', 'Online', 'approved', 31.5204000, 74.3587000),
    ('Sara Khan', 'rider2@muncho.test', '03000000002', '35202-0000002-2', 'Bike', 'LEB-1002', 'Lahore', '$2y$10$UQQxgMoNArfVq8yZo7VRNeCtH1hXO1AFdGt3lV/OYInT.doICXTKC', 'Online', 'approved', 31.5104000, 74.3487000),
    ('Usman Malik', 'rider3@muncho.test', '03000000003', '35202-0000003-3', 'Car', 'LEC-1003', 'Lahore', '$2y$10$UQQxgMoNArfVq8yZo7VRNeCtH1hXO1AFdGt3lV/OYInT.doICXTKC', 'Offline', 'approved', 31.5004000, 74.3387000),
    ('Hina Noor', 'rider4@muncho.test', '03000000004', '35202-0000004-4', 'Bike', 'LED-1004', 'Karachi', '$2y$10$UQQxgMoNArfVq8yZo7VRNeCtH1hXO1AFdGt3lV/OYInT.doICXTKC', 'Online', 'approved', 24.8607000, 67.0011000),
    ('Ahmed Butt', 'rider5@muncho.test', '03000000005', '35202-0000005-5', 'Rickshaw', 'LEE-1005', 'Islamabad', '$2y$10$UQQxgMoNArfVq8yZo7VRNeCtH1hXO1AFdGt3lV/OYInT.doICXTKC', 'Offline', 'approved', 33.6844000, 73.0479000),
    ('Ayesha Iqbal', 'rider6@muncho.test', '03000000006', '35202-0000006-6', 'Bike', 'LEF-1006', 'Lahore', '$2y$10$UQQxgMoNArfVq8yZo7VRNeCtH1hXO1AFdGt3lV/OYInT.doICXTKC', 'Online', 'approved', 31.5304000, 74.3687000),
    ('Bilal Shah', 'rider7@muncho.test', '03000000007', '35202-0000007-7', 'Van', 'LEG-1007', 'Faisalabad', '$2y$10$UQQxgMoNArfVq8yZo7VRNeCtH1hXO1AFdGt3lV/OYInT.doICXTKC', 'Offline', 'approved', 31.4504000, 73.1350000),
    ('Mariam Saeed', 'rider8@muncho.test', '03000000008', '35202-0000008-8', 'Bike', 'LEH-1008', 'Rawalpindi', '$2y$10$UQQxgMoNArfVq8yZo7VRNeCtH1hXO1AFdGt3lV/OYInT.doICXTKC', 'Online', 'approved', 33.5651000, 73.0169000),
    ('Danish Ali', 'rider9@muncho.test', '03000000009', '35202-0000009-9', 'Bike', 'LEI-1009', 'Multan', '$2y$10$UQQxgMoNArfVq8yZo7VRNeCtH1hXO1AFdGt3lV/OYInT.doICXTKC', 'Offline', 'approved', 30.1575000, 71.5249000),
    ('Zoya Sheikh', 'rider10@muncho.test', '03000000010', '35202-0000010-0', 'Car', 'LEJ-1010', 'Lahore', '$2y$10$UQQxgMoNArfVq8yZo7VRNeCtH1hXO1AFdGt3lV/OYInT.doICXTKC', 'Online', 'approved', 31.5404000, 74.3787000);

INSERT IGNORE INTO payments (order_id, user_id, payment_method, amount, transaction_id, payment_status, gateway_response, paid_at)
SELECT o.id, o.user_id, o.payment_method, o.total, CONCAT('DEMO', o.id), IF(o.payment_status = 'Paid', 'Completed', 'Pending'), 'Seeded demo payment', IF(o.payment_status = 'Paid', NOW(), NULL)
FROM orders o
LIMIT 10;

INSERT IGNORE INTO wallet_transactions (user_id, order_id, type, amount, balance_after, description, transaction_id)
SELECT u.id, NULL, 'credit', 1500.00, 1500.00, 'Demo wallet top-up', CONCAT('WALDEMO', u.id)
FROM users u
LIMIT 10;

INSERT IGNORE INTO refund_requests (order_id, user_id, restaurant_id, payment_id, reason, details, amount, status)
SELECT o.id, o.user_id, o.restaurant_id, p.id, 'delayed delivery', 'Demo refund request for testing workflow.', o.total, 'pending'
FROM orders o
LEFT JOIN payments p ON p.order_id = o.id
WHERE o.order_status = 'Delivered'
LIMIT 3;

INSERT IGNORE INTO delivery_assignments (order_id, rider_id, assigned_by, status, delivery_fee, notes)
SELECT o.id, (SELECT id FROM delivery_riders WHERE status = 'approved' ORDER BY id LIMIT 1), (SELECT id FROM admins ORDER BY id LIMIT 1), 'Pending', 150.00, 'Demo assignment'
FROM orders o
WHERE o.order_status IN ('Pending','Preparing','Out for delivery')
LIMIT 5;

INSERT IGNORE INTO delivery_tracking_logs (assignment_id, order_id, rider_id, status, current_lat, current_long, message)
SELECT da.id, da.order_id, da.rider_id, da.status, dr.current_lat, dr.current_long, 'Demo tracking record'
FROM delivery_assignments da
JOIN delivery_riders dr ON dr.id = da.rider_id
LIMIT 10;

INSERT INTO chat_messages (order_id, sender_type, sender_id, receiver_type, receiver_id, message)
SELECT o.id, 'customer', o.user_id, 'seller', o.restaurant_id, 'Demo chat: please keep me updated about this order.'
FROM orders o
LIMIT 5;

INSERT INTO sms_logs (recipient_phone, recipient_type, recipient_id, message, status)
SELECT phone, 'customer', id, 'Demo SMS: your Muncho order updates will appear here.', 'sent'
FROM users
LIMIT 5;

INSERT INTO email_logs (recipient_email, recipient_type, recipient_id, subject, message, status, error_message)
SELECT email, 'customer', id, 'Demo Muncho email', 'Email notifications are logged here for the FYP simulation.', 'queued', 'SMTP placeholders not configured'
FROM users
LIMIT 5;

INSERT INTO platform_finance_ledger (entry_type, direction, amount, category, description, created_by)
SELECT 'capital', 'in', 100000.00, 'Owner Investment', 'Opening business capital for Muncho operations.', id
FROM admins
ORDER BY id
LIMIT 1;

INSERT INTO platform_finance_ledger (entry_type, direction, amount, category, description, created_by)
SELECT 'expense', 'out', 7500.00, 'Marketing', 'Demo launch marketing spend.', id
FROM admins
ORDER BY id
LIMIT 1;
