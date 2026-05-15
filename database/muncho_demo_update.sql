USE muncho_db;

-- Safe demo-data update. Import this after muncho.sql if you already created the database.
-- Demo password for all new seeded accounts is: password
SET @demo_hash = '$2y$10$yjNfdCMlMU2jLLgasIwPIeMDjH0a9CQry4nn8oKcw7GLNz6us2f/C';

CREATE TABLE IF NOT EXISTS favorite_restaurants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    restaurant_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_restaurant (user_id, restaurant_id),
    CONSTRAINT fk_favorites_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_favorites_restaurant FOREIGN KEY (restaurant_id) REFERENCES restaurants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO users (name, email, phone, password, status) VALUES
('Zara Sheikh', 'zara@muncho.test', '03331234567', @demo_hash, 'active'),
('Danish Iqbal', 'danish@muncho.test', '03441234567', @demo_hash, 'active'),
('Maham Tariq', 'maham@muncho.test', '03551234567', @demo_hash, 'active')
ON DUPLICATE KEY UPDATE name = VALUES(name), phone = VALUES(phone), status = VALUES(status);

SET @zara = (SELECT id FROM users WHERE email = 'zara@muncho.test');
SET @danish = (SELECT id FROM users WHERE email = 'danish@muncho.test');
SET @maham = (SELECT id FROM users WHERE email = 'maham@muncho.test');

INSERT INTO addresses (user_id, label, full_name, phone, address_line, city, area, is_default)
SELECT @zara, 'Office', 'Zara Sheikh', '03331234567', 'Floor 4, Software House, MM Alam Road', 'Lahore', 'Gulberg', 1
WHERE NOT EXISTS (SELECT 1 FROM addresses WHERE user_id = @zara AND label = 'Office');

INSERT INTO addresses (user_id, label, full_name, phone, address_line, city, area, is_default)
SELECT @danish, 'Home', 'Danish Iqbal', '03441234567', 'House 17, Block H', 'Lahore', 'DHA', 1
WHERE NOT EXISTS (SELECT 1 FROM addresses WHERE user_id = @danish AND label = 'Home');

INSERT INTO addresses (user_id, label, full_name, phone, address_line, city, area, is_default)
SELECT @maham, 'Apartment', 'Maham Tariq', '03551234567', 'Apartment 8B, Canal View', 'Lahore', 'Model Town', 1
WHERE NOT EXISTS (SELECT 1 FROM addresses WHERE user_id = @maham AND label = 'Apartment');

INSERT INTO restaurants
(owner_name, name, email, phone, password, location, cuisine, description, image_url, opening_hours, delivery_fee, min_order, status)
VALUES
('Adeel Mir', 'Taco Fiesta', 'tacofiesta@muncho.test', '03210000005', @demo_hash, 'Bahria Town, Lahore', 'Mexican', 'Crunchy tacos, loaded nachos, burrito bowls, and bright sauces made for late-night cravings.', 'https://images.unsplash.com/photo-1565299585323-38d6b0865b47?auto=format&fit=crop&w=900&q=80', '12:00 PM - 12:00 AM', 130, 450, 'approved'),
('Hira Saleem', 'Sweet Crust Bakery', 'sweetcrust@muncho.test', '03210000006', @demo_hash, 'Liberty Market, Lahore', 'Bakery', 'Fresh cakes, brownies, croissants, donuts, and celebration boxes baked every morning.', 'https://images.unsplash.com/photo-1486427944299-d1955d23e34d?auto=format&fit=crop&w=900&q=80', '8:00 AM - 11:00 PM', 80, 250, 'approved'),
('Rayyan Siddiqui', 'Sushi Street', 'sushistreet@muncho.test', '03210000007', @demo_hash, 'DHA Phase 5, Lahore', 'Japanese', 'Sushi rolls, rice bowls, crispy tempura, and miso soup with a modern casual feel.', 'https://images.unsplash.com/photo-1579584425555-c3ce17fd4351?auto=format&fit=crop&w=900&q=80', '1:00 PM - 11:45 PM', 160, 650, 'approved'),
('Minaal Qureshi', 'Chai Junction', 'chaijunction@muncho.test', '03210000008', @demo_hash, 'University Road, Lahore', 'Cafe', 'Karak chai, parathas, sandwiches, fries, and student-friendly evening snacks.', 'https://images.unsplash.com/photo-1544787219-7f47ccb76574?auto=format&fit=crop&w=900&q=80', '7:00 AM - 2:00 AM', 70, 220, 'approved'),
('Fahad Javed', 'Royal BBQ House', 'royalbbq@muncho.test', '03210000009', @demo_hash, 'Township, Lahore', 'BBQ', 'Smoky seekh kabab, malai boti, tikka, naan, and family BBQ platters.', 'https://images.unsplash.com/photo-1529692236671-f1f6cf9683ba?auto=format&fit=crop&w=900&q=80', '5:00 PM - 1:00 AM', 140, 600, 'pending')
ON DUPLICATE KEY UPDATE
    owner_name = VALUES(owner_name),
    name = VALUES(name),
    phone = VALUES(phone),
    location = VALUES(location),
    cuisine = VALUES(cuisine),
    description = VALUES(description),
    image_url = VALUES(image_url),
    opening_hours = VALUES(opening_hours),
    delivery_fee = VALUES(delivery_fee),
    min_order = VALUES(min_order),
    status = VALUES(status);

SET @spice = (SELECT id FROM restaurants WHERE email = 'spicehub@muncho.test');
SET @burger = (SELECT id FROM restaurants WHERE email = 'burgerlab@muncho.test');
SET @pasta = (SELECT id FROM restaurants WHERE email = 'pastapoint@muncho.test');
SET @green = (SELECT id FROM restaurants WHERE email = 'greenbowl@muncho.test');
SET @taco = (SELECT id FROM restaurants WHERE email = 'tacofiesta@muncho.test');
SET @sweet = (SELECT id FROM restaurants WHERE email = 'sweetcrust@muncho.test');
SET @sushi = (SELECT id FROM restaurants WHERE email = 'sushistreet@muncho.test');
SET @chai = (SELECT id FROM restaurants WHERE email = 'chaijunction@muncho.test');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @spice, 'Beef Seekh Kabab', 'Charcoal-grilled kababs served with chutney, salad, and naan.', 'BBQ', 520, 'https://images.unsplash.com/photo-1544025162-d76694265947?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @spice AND name = 'Beef Seekh Kabab');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @spice, 'Family Biryani Bucket', 'Large biryani bucket with chicken pieces, raita, salad, and drinks.', 'Deals', 1550, 'https://images.unsplash.com/photo-1631515243349-e0cb75fb8d3a?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @spice AND name = 'Family Biryani Bucket');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @burger, 'Double Smash Burger', 'Two smashed beef patties, cheddar, pickles, onions, and house sauce.', 'Burgers', 890, 'https://images.unsplash.com/photo-1594212699903-ec8a3eca50f5?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @burger AND name = 'Double Smash Burger');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @burger, 'Crispy Chicken Box', 'Zinger burger, fries, coleslaw, and a chilled drink.', 'Deals', 990, 'https://images.unsplash.com/photo-1571091718767-18b5b1457add?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @burger AND name = 'Crispy Chicken Box');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @pasta, 'Chicken Lasagna', 'Layered pasta baked with chicken, tomato sauce, cream, and cheese.', 'Pasta', 920, 'https://images.unsplash.com/photo-1619895092538-128341789043?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @pasta AND name = 'Chicken Lasagna');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @green, 'Protein Power Bowl', 'Grilled chicken, brown rice, greens, chickpeas, and lemon herb dressing.', 'Healthy Bowls', 740, 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @green AND name = 'Protein Power Bowl');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @green, 'Berry Smoothie', 'Strawberry, banana, yogurt, honey, and chia seeds blended cold.', 'Drinks', 390, 'https://images.unsplash.com/photo-1505252585461-04db1eb84625?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @green AND name = 'Berry Smoothie');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @taco, 'Loaded Beef Tacos', 'Three crispy tacos filled with beef, salsa, cheese, and jalapenos.', 'Tacos', 820, 'https://images.unsplash.com/photo-1551504734-5ee1c4a1479b?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @taco AND name = 'Loaded Beef Tacos');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @taco, 'Chicken Burrito Bowl', 'Mexican rice, grilled chicken, beans, corn, salsa, and sour cream.', 'Bowls', 760, 'https://images.unsplash.com/photo-1600891964599-f61ba0e24092?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @taco AND name = 'Chicken Burrito Bowl');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @sweet, 'Chocolate Fudge Cake', 'Rich chocolate sponge layered with fudge frosting and ganache.', 'Cakes', 1450, 'https://images.unsplash.com/photo-1578985545062-69928b1d9587?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @sweet AND name = 'Chocolate Fudge Cake');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @sweet, 'Assorted Donut Box', 'Six soft donuts with chocolate, caramel, glaze, and sprinkles.', 'Desserts', 980, 'https://images.unsplash.com/photo-1551024506-0bccd828d307?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @sweet AND name = 'Assorted Donut Box');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @sushi, 'California Roll', 'Crab stick, cucumber, avocado, rice, nori, and sesame topping.', 'Sushi', 1180, 'https://images.unsplash.com/photo-1617196034796-73dfa7b1fd56?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @sushi AND name = 'California Roll');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @sushi, 'Tempura Prawn Bowl', 'Crispy prawns served over rice with vegetables and spicy mayo.', 'Rice Bowls', 1350, 'https://images.unsplash.com/photo-1553621042-f6e147245754?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @sushi AND name = 'Tempura Prawn Bowl');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @chai, 'Karak Chai', 'Strong tea cooked with milk, cardamom, and a rich desi finish.', 'Tea', 180, 'https://images.unsplash.com/photo-1571934811356-5cc061b6821f?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @chai AND name = 'Karak Chai');

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT @chai, 'Cheese Paratha Roll', 'Flaky paratha filled with cheese, omelette, herbs, and chutney.', 'Snacks', 360, 'https://images.unsplash.com/photo-1601050690597-df0568f70950?auto=format&fit=crop&w=700&q=80', 1
WHERE NOT EXISTS (SELECT 1 FROM menu_items WHERE restaurant_id = @chai AND name = 'Cheese Paratha Roll');

INSERT INTO discounts (restaurant_id, code, description, discount_type, discount_value, min_order, start_date, end_date, is_active) VALUES
(NULL, 'WELCOME200', 'Rs. 200 off on orders above Rs. 1500', 'fixed', 200, 1500, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 120 DAY), 1),
(@sweet, 'SWEET15', '15 percent off bakery boxes above Rs. 1200', 'percentage', 15, 1200, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 90 DAY), 1),
(@sushi, 'SUSHI300', 'Rs. 300 off Sushi Street orders above Rs. 2000', 'fixed', 300, 2000, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 60 DAY), 1),
(@chai, 'CHAI50', 'Rs. 50 off student snack orders above Rs. 400', 'fixed', 50, 400, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 90 DAY), 1)
ON DUPLICATE KEY UPDATE
    restaurant_id = VALUES(restaurant_id),
    description = VALUES(description),
    discount_type = VALUES(discount_type),
    discount_value = VALUES(discount_value),
    min_order = VALUES(min_order),
    start_date = VALUES(start_date),
    end_date = VALUES(end_date),
    is_active = VALUES(is_active);

SET @zara_address = (SELECT id FROM addresses WHERE user_id = @zara ORDER BY is_default DESC, id DESC LIMIT 1);
SET @danish_address = (SELECT id FROM addresses WHERE user_id = @danish ORDER BY is_default DESC, id DESC LIMIT 1);
SET @maham_address = (SELECT id FROM addresses WHERE user_id = @maham ORDER BY is_default DESC, id DESC LIMIT 1);
SET @tacos = (SELECT id FROM menu_items WHERE restaurant_id = @taco AND name = 'Loaded Beef Tacos' LIMIT 1);
SET @bowl = (SELECT id FROM menu_items WHERE restaurant_id = @taco AND name = 'Chicken Burrito Bowl' LIMIT 1);
SET @cake = (SELECT id FROM menu_items WHERE restaurant_id = @sweet AND name = 'Chocolate Fudge Cake' LIMIT 1);
SET @donuts = (SELECT id FROM menu_items WHERE restaurant_id = @sweet AND name = 'Assorted Donut Box' LIMIT 1);
SET @sushi_roll = (SELECT id FROM menu_items WHERE restaurant_id = @sushi AND name = 'California Roll' LIMIT 1);
SET @chai_item = (SELECT id FROM menu_items WHERE restaurant_id = @chai AND name = 'Karak Chai' LIMIT 1);
SET @paratha = (SELECT id FROM menu_items WHERE restaurant_id = @chai AND name = 'Cheese Paratha Roll' LIMIT 1);

INSERT IGNORE INTO orders
(order_number, user_id, restaurant_id, address_id, delivery_address, subtotal, discount_id, discount_amount, delivery_fee, total, payment_method, order_status, customer_note, created_at)
VALUES
('MUNDEMO003', @zara, @taco, @zara_address, 'Office: Zara Sheikh, 03331234567, Floor 4, Software House, MM Alam Road, Gulberg, Lahore', 1580, NULL, 0, 130, 1710, 'Cash on Delivery', 'Out for delivery', 'Please send extra salsa', DATE_SUB(NOW(), INTERVAL 10 HOUR)),
('MUNDEMO004', @danish, @sweet, @danish_address, 'Home: Danish Iqbal, 03441234567, House 17, Block H, DHA, Lahore', 2430, (SELECT id FROM discounts WHERE code = 'SWEET15'), 364.50, 80, 2145.50, 'Cash on Delivery', 'Delivered', 'Birthday box packaging', DATE_SUB(NOW(), INTERVAL 3 DAY)),
('MUNDEMO005', @maham, @sushi, @maham_address, 'Apartment: Maham Tariq, 03551234567, Apartment 8B, Canal View, Model Town, Lahore', 2530, (SELECT id FROM discounts WHERE code = 'SUSHI300'), 300, 160, 2390, 'Cash on Delivery', 'Delivered', 'No wasabi', DATE_SUB(NOW(), INTERVAL 5 DAY)),
('MUNDEMO006', @zara, @chai, @zara_address, 'Office: Zara Sheikh, 03331234567, Floor 4, Software House, MM Alam Road, Gulberg, Lahore', 720, (SELECT id FROM discounts WHERE code = 'CHAI50'), 50, 70, 740, 'Cash on Delivery', 'Pending', 'Deliver before meeting', NOW());

SET @order3 = (SELECT id FROM orders WHERE order_number = 'MUNDEMO003');
SET @order4 = (SELECT id FROM orders WHERE order_number = 'MUNDEMO004');
SET @order5 = (SELECT id FROM orders WHERE order_number = 'MUNDEMO005');
SET @order6 = (SELECT id FROM orders WHERE order_number = 'MUNDEMO006');

INSERT INTO order_items (order_id, menu_item_id, item_name, price, quantity, item_total)
SELECT @order3, @tacos, 'Loaded Beef Tacos', 820, 1, 820
WHERE NOT EXISTS (SELECT 1 FROM order_items WHERE order_id = @order3 AND item_name = 'Loaded Beef Tacos');

INSERT INTO order_items (order_id, menu_item_id, item_name, price, quantity, item_total)
SELECT @order3, @bowl, 'Chicken Burrito Bowl', 760, 1, 760
WHERE NOT EXISTS (SELECT 1 FROM order_items WHERE order_id = @order3 AND item_name = 'Chicken Burrito Bowl');

INSERT INTO order_items (order_id, menu_item_id, item_name, price, quantity, item_total)
SELECT @order4, @cake, 'Chocolate Fudge Cake', 1450, 1, 1450
WHERE NOT EXISTS (SELECT 1 FROM order_items WHERE order_id = @order4 AND item_name = 'Chocolate Fudge Cake');

INSERT INTO order_items (order_id, menu_item_id, item_name, price, quantity, item_total)
SELECT @order4, @donuts, 'Assorted Donut Box', 980, 1, 980
WHERE NOT EXISTS (SELECT 1 FROM order_items WHERE order_id = @order4 AND item_name = 'Assorted Donut Box');

INSERT INTO order_items (order_id, menu_item_id, item_name, price, quantity, item_total)
SELECT @order5, @sushi_roll, 'California Roll', 1180, 1, 1180
WHERE NOT EXISTS (SELECT 1 FROM order_items WHERE order_id = @order5 AND item_name = 'California Roll');

INSERT INTO order_items (order_id, menu_item_id, item_name, price, quantity, item_total)
SELECT @order5, (SELECT id FROM menu_items WHERE restaurant_id = @sushi AND name = 'Tempura Prawn Bowl' LIMIT 1), 'Tempura Prawn Bowl', 1350, 1, 1350
WHERE NOT EXISTS (SELECT 1 FROM order_items WHERE order_id = @order5 AND item_name = 'Tempura Prawn Bowl');

INSERT INTO order_items (order_id, menu_item_id, item_name, price, quantity, item_total)
SELECT @order6, @chai_item, 'Karak Chai', 180, 2, 360
WHERE NOT EXISTS (SELECT 1 FROM order_items WHERE order_id = @order6 AND item_name = 'Karak Chai');

INSERT INTO order_items (order_id, menu_item_id, item_name, price, quantity, item_total)
SELECT @order6, @paratha, 'Cheese Paratha Roll', 360, 1, 360
WHERE NOT EXISTS (SELECT 1 FROM order_items WHERE order_id = @order6 AND item_name = 'Cheese Paratha Roll');

INSERT INTO reviews (user_id, restaurant_id, order_id, rating, comment, created_at)
VALUES
(@danish, @sweet, @order4, 5, 'Beautiful packaging and the cake tasted premium.', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(@maham, @sushi, @order5, 4, 'Fresh rolls and good portions. Delivery was careful.', DATE_SUB(NOW(), INTERVAL 4 DAY))
ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment), created_at = VALUES(created_at);

INSERT IGNORE INTO favorite_restaurants (user_id, restaurant_id) VALUES
(1, @spice),
(1, @burger),
(@zara, @taco),
(@zara, @chai),
(@danish, @sweet),
(@maham, @sushi);
