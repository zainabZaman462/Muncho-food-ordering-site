CREATE DATABASE IF NOT EXISTS muncho_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE muncho_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS review_replies;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS support_messages;
DROP TABLE IF EXISTS seller_support_tickets;
DROP TABLE IF EXISTS admin_login_logs;
DROP TABLE IF EXISTS platform_settings;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS cart;
DROP TABLE IF EXISTS favorite_restaurants;
DROP TABLE IF EXISTS menu_items;
DROP TABLE IF EXISTS discounts;
DROP TABLE IF EXISTS addresses;
DROP TABLE IF EXISTS password_resets;
DROP TABLE IF EXISTS restaurant_operations;
DROP TABLE IF EXISTS restaurants;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS admins;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(30) NOT NULL,
    password VARCHAR(255) NOT NULL,
    status ENUM('active', 'blocked') NOT NULL DEFAULT 'active',
    loyalty_points INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE restaurants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    owner_name VARCHAR(120) NOT NULL,
    name VARCHAR(160) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    phone VARCHAR(30) NOT NULL,
    password VARCHAR(255) NOT NULL,
    location VARCHAR(160) NOT NULL,
    cuisine VARCHAR(100) NOT NULL,
    description TEXT,
    image_url VARCHAR(500),
    opening_hours VARCHAR(100) DEFAULT '10:00 AM - 11:00 PM',
    delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 120.00,
    min_order DECIMAL(10,2) NOT NULL DEFAULT 300.00,
    status ENUM('pending', 'approved', 'rejected', 'suspended') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE menu_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    restaurant_id INT NOT NULL,
    name VARCHAR(160) NOT NULL,
    description TEXT,
    category VARCHAR(80) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    image_url VARCHAR(500),
    is_available TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_menu_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE restaurant_operations (
    restaurant_id INT PRIMARY KEY,
    logo_url VARCHAR(500) NULL,
    banner_url VARCHAR(500) NULL,
    delivery_areas TEXT NULL,
    address_details VARCHAR(255) NULL,
    is_paused TINYINT(1) NOT NULL DEFAULT 0,
    holiday_note VARCHAR(255) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_restaurant_operations_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE addresses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    label VARCHAR(80) NOT NULL DEFAULT 'Home',
    full_name VARCHAR(120) NOT NULL,
    phone VARCHAR(30) NOT NULL,
    address_line VARCHAR(255) NOT NULL,
    city VARCHAR(80) NOT NULL,
    area VARCHAR(120) NOT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_addresses_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE favorite_restaurants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    restaurant_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_restaurant (user_id, restaurant_id),
    CONSTRAINT fk_favorites_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_favorites_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE favorite_menu_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    menu_item_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_menu_item (user_id, menu_item_id),
    INDEX idx_favorite_menu_user (user_id),
    INDEX idx_favorite_menu_item (menu_item_id),
    CONSTRAINT fk_favorite_menu_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_favorite_menu_item FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE cart (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    menu_item_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    item_note VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_item (user_id, menu_item_id),
    CONSTRAINT fk_cart_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_cart_menu FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE discounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    restaurant_id INT NULL,
    code VARCHAR(40) NOT NULL UNIQUE,
    description VARCHAR(255) NOT NULL,
    discount_type ENUM('percentage', 'fixed') NOT NULL DEFAULT 'percentage',
    discount_value DECIMAL(10,2) NOT NULL,
    min_order DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    start_date DATE NULL,
    end_date DATE NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_discounts_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_number VARCHAR(40) NOT NULL UNIQUE,
    user_id INT NOT NULL,
    restaurant_id INT NOT NULL,
    address_id INT NULL,
    delivery_address TEXT NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    discount_id INT NULL,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    delivery_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total DECIMAL(10,2) NOT NULL,
    payment_method VARCHAR(60) NOT NULL DEFAULT 'Cash on Delivery',
    payment_status ENUM('Unpaid', 'Paid') NOT NULL DEFAULT 'Unpaid',
    order_status ENUM('Pending', 'Preparing', 'Out for delivery', 'Delivered', 'Rejected') NOT NULL DEFAULT 'Pending',
    customer_note VARCHAR(255),
    delivery_time_slot VARCHAR(80) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_orders_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE,
    CONSTRAINT fk_orders_address FOREIGN KEY (address_id) REFERENCES addresses(id) ON DELETE SET NULL,
    CONSTRAINT fk_orders_discount FOREIGN KEY (discount_id) REFERENCES discounts(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    menu_item_id INT NULL,
    item_name VARCHAR(160) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    quantity INT NOT NULL,
    item_note VARCHAR(255) NULL,
    item_total DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_order_items_menu FOREIGN KEY (menu_item_id) REFERENCES menu_items(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    restaurant_id INT NOT NULL,
    order_id INT NOT NULL,
    rating TINYINT NOT NULL,
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_review_order (order_id),
    CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_reviews_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE,
    CONSTRAINT fk_reviews_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE review_replies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    review_id INT NOT NULL UNIQUE,
    restaurant_id INT NOT NULL,
    reply TEXT NOT NULL,
    is_reported TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_review_replies_review FOREIGN KEY (review_id) REFERENCES reviews(id) ON DELETE CASCADE,
    CONSTRAINT fk_review_replies_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    recipient_type ENUM('customer', 'seller', 'admin') NOT NULL,
    recipient_id INT NOT NULL,
    title VARCHAR(160) NOT NULL,
    message VARCHAR(500) NOT NULL,
    link VARCHAR(255) NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notifications_recipient (recipient_type, recipient_id, is_read, created_at)
) ENGINE=InnoDB;

CREATE TABLE admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE platform_settings (
    setting_key VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE admin_login_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NULL,
    email VARCHAR(150) NOT NULL,
    ip_address VARCHAR(64) NULL,
    user_agent VARCHAR(255) NULL,
    success TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_admin_login_logs_created (created_at),
    INDEX idx_admin_login_logs_email (email)
) ENGINE=InnoDB;

CREATE TABLE support_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    admin_id INT NULL,
    sender_type ENUM('customer', 'admin') NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_support_user_created (user_id, created_at),
    CONSTRAINT fk_support_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_support_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE seller_support_tickets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    restaurant_id INT NOT NULL,
    admin_id INT NULL,
    sender_type ENUM('seller', 'admin') NOT NULL,
    subject VARCHAR(160) NOT NULL DEFAULT 'Restaurant support',
    message TEXT NOT NULL,
    status ENUM('open', 'resolved') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_seller_support_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE,
    CONSTRAINT fk_seller_support_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL,
    INDEX idx_seller_support_restaurant_created (restaurant_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_type ENUM('customer', 'seller', 'admin') NOT NULL,
    account_id INT NOT NULL,
    email VARCHAR(150) NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_password_resets_lookup (token_hash, used_at, expires_at),
    INDEX idx_password_resets_account (account_type, account_id)
) ENGINE=InnoDB;

-- Demo password for all seeded accounts is: password
SET @demo_hash = '$2y$10$yjNfdCMlMU2jLLgasIwPIeMDjH0a9CQry4nn8oKcw7GLNz6us2f/C';

INSERT INTO admins (name, email, password) VALUES
('System Admin', 'admin@muncho.test', @demo_hash);

INSERT INTO platform_settings (setting_key, setting_value) VALUES
('site_logo', 'Muncho'),
('business_city', 'Lahore'),
('currency_label', 'Rs.'),
('commission_percent', '12'),
('tax_percent', '5'),
('default_delivery_charge', '120'),
('default_min_order', '300'),
('rider_delivery_fee', '150'),
('refund_window_hours', '24'),
('daily_close_time', '23:59'),
('support_phone', '042-0000000'),
('support_whatsapp', '03000000000'),
('support_email', 'support@muncho.test'),
('cod_collection_policy', 'Riders submit COD cash before daily close.'),
('refund_policy', 'Refund requests are reviewed by admin after checking order, payment, and delivery status.'),
('terms_text', 'Orders are confirmed by restaurants and paid through Cash on Delivery in this FYP demo.'),
('privacy_text', 'Muncho stores customer, restaurant, order, and support information for project demonstration purposes.');

INSERT INTO users (name, email, phone, password) VALUES
('Ayesha Khan', 'customer@muncho.test', '03001234567', @demo_hash),
('Hamza Ali', 'hamza@muncho.test', '03111234567', @demo_hash);

INSERT INTO addresses (user_id, label, full_name, phone, address_line, city, area, is_default) VALUES
(1, 'Home', 'Ayesha Khan', '03001234567', 'House 21, Street 4, Gulberg', 'Lahore', 'Gulberg', 1),
(2, 'Hostel', 'Hamza Ali', '03111234567', 'Block B, University Hostel', 'Lahore', 'Johar Town', 1);

INSERT INTO restaurants
(owner_name, name, email, phone, password, location, cuisine, description, image_url, opening_hours, delivery_fee, min_order, status)
VALUES
('Bilal Ahmed', 'Spice Hub', 'spicehub@muncho.test', '03210000001', @demo_hash, 'Gulberg, Lahore', 'Pakistani', 'Fresh biryani, karahi, rolls, and desi comfort meals prepared daily.', 'https://images.unsplash.com/photo-1555396273-367ea4eb4db5?auto=format&fit=crop&w=900&q=80', '11:00 AM - 12:00 AM', 120, 350, 'approved'),
('Sara Malik', 'Burger Lab', 'burgerlab@muncho.test', '03210000002', @demo_hash, 'Johar Town, Lahore', 'Fast Food', 'Stacked burgers, crispy fries, and loaded deals for quick cravings.', 'https://images.unsplash.com/photo-1550547660-d9450f859349?auto=format&fit=crop&w=900&q=80', '12:00 PM - 1:00 AM', 100, 300, 'approved'),
('Usman Raza', 'Pasta Point', 'pastapoint@muncho.test', '03210000003', @demo_hash, 'DHA, Lahore', 'Italian', 'Creamy pastas, pizzas, and baked sides with simple Italian flavors.', 'https://images.unsplash.com/photo-1473093295043-cdd812d0e601?auto=format&fit=crop&w=900&q=80', '1:00 PM - 11:30 PM', 150, 500, 'approved'),
('Noor Fatima', 'Green Bowl', 'greenbowl@muncho.test', '03210000004', @demo_hash, 'Model Town, Lahore', 'Healthy', 'Salads, rice bowls, wraps, and smoothies for lighter meals.', 'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=900&q=80', '9:00 AM - 10:00 PM', 90, 250, 'pending');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available) VALUES
(1, 'Chicken Biryani', 'Aromatic basmati rice cooked with spiced chicken and raita.', 'Biryani', 420, 'https://images.unsplash.com/photo-1563379091339-03246963d96c?auto=format&fit=crop&w=700&q=80', 1),
(1, 'Chicken Karahi', 'Half karahi with tomato masala, green chilies, and naan.', 'Karahi', 1150, 'https://images.unsplash.com/photo-1585937421612-70a008356fbe?auto=format&fit=crop&w=700&q=80', 1),
(1, 'Zinger Roll', 'Crispy chicken wrapped with sauces and fresh salad.', 'Rolls', 290, 'https://images.unsplash.com/photo-1626700051175-6818013e1d4f?auto=format&fit=crop&w=700&q=80', 1),
(2, 'Classic Beef Burger', 'Beef patty, cheese, lettuce, pickles, and house sauce.', 'Burgers', 650, 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=700&q=80', 1),
(2, 'Loaded Fries', 'Crispy fries topped with cheese sauce and grilled chicken.', 'Sides', 480, 'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=700&q=80', 1),
(2, 'Mint Margarita', 'Refreshing lemon mint drink served chilled.', 'Drinks', 220, 'https://images.unsplash.com/photo-1556679343-c7306c1976bc?auto=format&fit=crop&w=700&q=80', 1),
(3, 'Alfredo Pasta', 'Creamy white sauce pasta with grilled chicken and mushrooms.', 'Pasta', 780, 'https://images.unsplash.com/photo-1645112411341-6c4fd023714a?auto=format&fit=crop&w=700&q=80', 1),
(3, 'Margherita Pizza', 'Classic tomato, mozzarella, basil, and olive oil.', 'Pizza', 950, 'https://images.unsplash.com/photo-1604382354936-07c5d9983bd3?auto=format&fit=crop&w=700&q=80', 1),
(3, 'Garlic Bread', 'Toasted bread with garlic butter and herbs.', 'Sides', 260, 'https://images.unsplash.com/photo-1619531038896-deaff53d151b?auto=format&fit=crop&w=700&q=80', 1);

INSERT INTO discounts (restaurant_id, code, description, discount_type, discount_value, min_order, start_date, end_date, is_active) VALUES
(NULL, 'MUNCHO10', '10 percent off on orders above Rs. 800', 'percentage', 10, 800, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 90 DAY), 1),
(2, 'BURGER150', 'Rs. 150 off Burger Lab orders above Rs. 1000', 'fixed', 150, 1000, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 60 DAY), 1);

INSERT INTO orders
(order_number, user_id, restaurant_id, address_id, delivery_address, subtotal, discount_id, discount_amount, delivery_fee, total, payment_method, order_status, customer_note, created_at)
VALUES
('MUNDEMO001', 1, 1, 1, 'Home: Ayesha Khan, 03001234567, House 21, Street 4, Gulberg, Gulberg, Lahore', 1570, 1, 157, 120, 1533, 'Cash on Delivery', 'Delivered', 'Extra raita please', DATE_SUB(NOW(), INTERVAL 2 DAY)),
('MUNDEMO002', 2, 2, 2, 'Hostel: Hamza Ali, 03111234567, Block B, University Hostel, Johar Town, Lahore', 1130, NULL, 0, 100, 1230, 'Cash on Delivery', 'Preparing', 'Call at hostel gate', DATE_SUB(NOW(), INTERVAL 1 DAY));

INSERT INTO order_items (order_id, menu_item_id, item_name, price, quantity, item_total) VALUES
(1, 1, 'Chicken Biryani', 420, 1, 420),
(1, 2, 'Chicken Karahi', 1150, 1, 1150),
(2, 4, 'Classic Beef Burger', 650, 1, 650),
(2, 5, 'Loaded Fries', 480, 1, 480);

INSERT INTO reviews (user_id, restaurant_id, order_id, rating, comment, created_at) VALUES
(1, 1, 1, 5, 'Food was hot, fresh, and delivered on time.', DATE_SUB(NOW(), INTERVAL 1 DAY));

INSERT INTO favorite_restaurants (user_id, restaurant_id) VALUES
(1, 1),
(1, 2),
(2, 2);

-- For a larger presentation dataset, import database/muncho_demo_update.sql after this file.
