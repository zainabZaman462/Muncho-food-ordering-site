USE muncho_db;

CREATE INDEX IF NOT EXISTS idx_restaurants_status_cuisine ON restaurants (status, cuisine);
CREATE INDEX IF NOT EXISTS idx_restaurants_location ON restaurants (location);
CREATE INDEX IF NOT EXISTS idx_menu_restaurant_available ON menu_items (restaurant_id, is_available, category);
CREATE INDEX IF NOT EXISTS idx_orders_user_status_created ON orders (user_id, order_status, created_at);
CREATE INDEX IF NOT EXISTS idx_orders_restaurant_status_created ON orders (restaurant_id, order_status, created_at);
CREATE INDEX IF NOT EXISTS idx_reviews_restaurant ON reviews (restaurant_id);
CREATE INDEX IF NOT EXISTS idx_addresses_user_default ON addresses (user_id, is_default);
