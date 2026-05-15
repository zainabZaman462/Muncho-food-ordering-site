USE muncho_db;

CREATE TABLE IF NOT EXISTS restaurant_operations (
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

CREATE TABLE IF NOT EXISTS review_replies (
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

CREATE TABLE IF NOT EXISTS seller_support_tickets (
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
