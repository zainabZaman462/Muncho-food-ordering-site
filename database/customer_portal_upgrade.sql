USE muncho_db;

CREATE TABLE IF NOT EXISTS favorite_menu_items (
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

ALTER TABLE cart
    ADD COLUMN IF NOT EXISTS item_note VARCHAR(255) NULL AFTER quantity;

ALTER TABLE order_items
    ADD COLUMN IF NOT EXISTS item_note VARCHAR(255) NULL AFTER quantity;

ALTER TABLE orders
    ADD COLUMN IF NOT EXISTS delivery_time_slot VARCHAR(80) NULL AFTER customer_note;

INSERT IGNORE INTO favorite_menu_items (user_id, menu_item_id)
SELECT u.id, mi.id
FROM users u
JOIN (
    SELECT mi2.id
    FROM menu_items mi2
    JOIN restaurants r2 ON r2.id = mi2.restaurant_id AND r2.status = 'approved'
    WHERE mi2.is_available = 1
    ORDER BY mi2.id
    LIMIT 12
) mi
WHERE u.email IN ('customer@muncho.test', 'ammar@bigdemo.muncho.test')
ORDER BY u.id, mi.id;

UPDATE orders
SET delivery_time_slot = CASE MOD(id, 4)
    WHEN 0 THEN 'ASAP - 30 to 45 minutes'
    WHEN 1 THEN 'Today - 45 to 60 minutes'
    WHEN 2 THEN 'Today - 60 to 90 minutes'
    ELSE 'Schedule for evening'
END
WHERE delivery_time_slot IS NULL;

UPDATE order_items
SET item_note = CASE MOD(id, 5)
    WHEN 0 THEN 'Less spicy'
    WHEN 1 THEN 'Extra sauce'
    WHEN 2 THEN 'No onions'
    ELSE NULL
END
WHERE item_note IS NULL;
