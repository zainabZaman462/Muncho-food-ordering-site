USE muncho_db;

-- Big presentation dataset for Muncho.
-- Import after database/muncho.sql. Safe to re-import: it replaces only BIGDEMO data.
-- Demo password for all seeded customer/seller accounts is: password
SET @demo_hash = '$2y$10$yjNfdCMlMU2jLLgasIwPIeMDjH0a9CQry4nn8oKcw7GLNz6us2f/C';

ALTER TABLE restaurants
    MODIFY status ENUM('pending', 'approved', 'rejected', 'suspended') NOT NULL DEFAULT 'pending';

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

SET FOREIGN_KEY_CHECKS = 0;
DELETE rr FROM review_replies rr JOIN reviews rv ON rv.id = rr.review_id JOIN orders o ON o.id = rv.order_id WHERE o.order_number LIKE 'BIGORD%';
DELETE rv FROM reviews rv JOIN orders o ON o.id = rv.order_id WHERE o.order_number LIKE 'BIGORD%';
DELETE oi FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE o.order_number LIKE 'BIGORD%';
DELETE FROM orders WHERE order_number LIKE 'BIGORD%';
DELETE FROM notifications WHERE title LIKE 'Demo:%' OR message LIKE '%big demo%';
DELETE st FROM seller_support_tickets st JOIN restaurants r ON r.id = st.restaurant_id WHERE r.email LIKE '%@bigdemo.muncho.test';
DELETE sm FROM support_messages sm JOIN users u ON u.id = sm.user_id WHERE u.email LIKE '%@bigdemo.muncho.test';
DELETE c FROM cart c JOIN users u ON u.id = c.user_id WHERE u.email LIKE '%@bigdemo.muncho.test';
DELETE f FROM favorite_restaurants f JOIN users u ON u.id = f.user_id WHERE u.email LIKE '%@bigdemo.muncho.test';
DELETE a FROM addresses a JOIN users u ON u.id = a.user_id WHERE u.email LIKE '%@bigdemo.muncho.test';
DELETE mi FROM menu_items mi JOIN restaurants r ON r.id = mi.restaurant_id WHERE r.email LIKE '%@bigdemo.muncho.test';
DELETE d FROM discounts d LEFT JOIN restaurants r ON r.id = d.restaurant_id WHERE d.code LIKE 'BIG%' OR r.email LIKE '%@bigdemo.muncho.test';
DELETE ro FROM restaurant_operations ro JOIN restaurants r ON r.id = ro.restaurant_id WHERE r.email LIKE '%@bigdemo.muncho.test';
DELETE FROM restaurants WHERE email LIKE '%@bigdemo.muncho.test';
DELETE FROM users WHERE email LIKE '%@bigdemo.muncho.test';
SET FOREIGN_KEY_CHECKS = 1;

INSERT INTO users (name, email, phone, password, status, loyalty_points) VALUES
('Ammar Siddiqui', 'ammar@bigdemo.muncho.test', '03000010001', @demo_hash, 'active', 180),
('Hania Farooq', 'hania@bigdemo.muncho.test', '03000010002', @demo_hash, 'active', 240),
('Rida Salman', 'rida@bigdemo.muncho.test', '03000010003', @demo_hash, 'active', 90),
('Sameer Khan', 'sameer@bigdemo.muncho.test', '03000010004', @demo_hash, 'active', 310),
('Iqra Jamil', 'iqra@bigdemo.muncho.test', '03000010005', @demo_hash, 'active', 150),
('Taha Nadeem', 'taha@bigdemo.muncho.test', '03000010006', @demo_hash, 'active', 70),
('Noor Rehman', 'noor@bigdemo.muncho.test', '03000010007', @demo_hash, 'active', 210),
('Hassan Tariq', 'hassan@bigdemo.muncho.test', '03000010008', @demo_hash, 'active', 420),
('Mehak Zafar', 'mehak@bigdemo.muncho.test', '03000010009', @demo_hash, 'active', 55),
('Usama Shah', 'usama@bigdemo.muncho.test', '03000010010', @demo_hash, 'active', 125),
('Laiba Arif', 'laiba@bigdemo.muncho.test', '03000010011', @demo_hash, 'active', 260),
('Bilal Qureshi', 'bilal@bigdemo.muncho.test', '03000010012', @demo_hash, 'active', 175),
('Mariam Anwar', 'mariam@bigdemo.muncho.test', '03000010013', @demo_hash, 'active', 300),
('Saad Waseem', 'saad@bigdemo.muncho.test', '03000010014', @demo_hash, 'active', 95),
('Eman Akhtar', 'eman@bigdemo.muncho.test', '03000010015', @demo_hash, 'active', 145),
('Rayyan Ahmed', 'rayyan@bigdemo.muncho.test', '03000010016', @demo_hash, 'active', 85),
('Musa Ilyas', 'musa@bigdemo.muncho.test', '03000010017', @demo_hash, 'active', 60),
('Alina Saeed', 'alina@bigdemo.muncho.test', '03000010018', @demo_hash, 'active', 330),
('Zunair Malik', 'zunair@bigdemo.muncho.test', '03000010019', @demo_hash, 'blocked', 10),
('Fiza Noor', 'fiza@bigdemo.muncho.test', '03000010020', @demo_hash, 'active', 205);

INSERT INTO addresses (user_id, label, full_name, phone, address_line, city, area, is_default)
SELECT id, 'Home', name, phone, CONCAT('House ', id + 20, ', Block ', CHAR(65 + MOD(id, 5)), ', Main Road'), 'Lahore',
       ELT(1 + MOD(id, 8), 'Gulberg', 'DHA', 'Johar Town', 'Model Town', 'Bahria Town', 'Wapda Town', 'Liberty', 'University Road'), 1
FROM users
WHERE email LIKE '%@bigdemo.muncho.test';

INSERT INTO restaurants
(owner_name, name, email, phone, password, location, cuisine, description, image_url, opening_hours, delivery_fee, min_order, status)
VALUES
('Hamza Butt', 'Noodle Nest', 'noodlenest@bigdemo.muncho.test', '03220020001', @demo_hash, 'Gulberg, Lahore', 'Chinese', 'Noodles, dumplings, rice bowls, and spicy wok specials for quick comfort meals.', 'https://images.unsplash.com/photo-1569718212165-3a8278d5f624?auto=format&fit=crop&w=900&q=80', '12:00 PM - 12:00 AM', 120, 450, 'approved'),
('Sadia Noor', 'Urban Pizza Co', 'urbanpizza@bigdemo.muncho.test', '03220020002', @demo_hash, 'DHA Phase 4, Lahore', 'Pizza', 'Stone-style pizzas, cheesy sides, family deals, and late-night slices.', 'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=900&q=80', '11:00 AM - 2:00 AM', 140, 650, 'approved'),
('Arslan Mir', 'Kebabistan', 'kebabistan@bigdemo.muncho.test', '03220020003', @demo_hash, 'Township, Lahore', 'BBQ', 'Smoky kababs, malai boti, tikka, naan, and family platters.', 'https://images.unsplash.com/photo-1529692236671-f1f6cf9683ba?auto=format&fit=crop&w=900&q=80', '5:00 PM - 1:30 AM', 130, 550, 'approved'),
('Hira Khan', 'Breakfast Barn', 'breakfastbarn@bigdemo.muncho.test', '03220020004', @demo_hash, 'Model Town, Lahore', 'Breakfast', 'All-day parathas, omelettes, pancakes, chai, and hearty breakfast trays.', 'https://images.unsplash.com/photo-1533089860892-a7c6f0a88666?auto=format&fit=crop&w=900&q=80', '7:00 AM - 4:00 PM', 80, 250, 'approved'),
('Daniyal Raza', 'Wrap Republic', 'wraprepublic@bigdemo.muncho.test', '03220020005', @demo_hash, 'Johar Town, Lahore', 'Wraps', 'Loaded wraps, shawarma, fries, sauces, and student-friendly combo meals.', 'https://images.unsplash.com/photo-1626700051175-6818013e1d4f?auto=format&fit=crop&w=900&q=80', '12:00 PM - 1:00 AM', 90, 300, 'approved'),
('Areeba Tariq', 'Green Spoon', 'greenspoon@bigdemo.muncho.test', '03220020006', @demo_hash, 'Liberty, Lahore', 'Healthy', 'Fresh salads, smoothie bowls, grilled protein plates, and clean lunch boxes.', 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=900&q=80', '9:00 AM - 10:30 PM', 100, 420, 'approved'),
('Omer Khalid', 'Burger Forge', 'burgerforge@bigdemo.muncho.test', '03220020007', @demo_hash, 'Bahria Town, Lahore', 'Burgers', 'Smash burgers, crispy chicken, loaded fries, and heavy-duty burger deals.', 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=900&q=80', '1:00 PM - 2:00 AM', 120, 500, 'approved'),
('Sana Iqbal', 'Curry Club', 'curryclub@bigdemo.muncho.test', '03220020008', @demo_hash, 'Wapda Town, Lahore', 'Desi', 'Karahi, handi, biryani, nihari, naan, and family desi portions.', 'https://images.unsplash.com/photo-1585937421612-70a008356fbe?auto=format&fit=crop&w=900&q=80', '12:00 PM - 12:30 AM', 110, 450, 'approved'),
('Moiz Farhan', 'Dessert Orbit', 'dessertorbit@bigdemo.muncho.test', '03220020009', @demo_hash, 'MM Alam Road, Lahore', 'Desserts', 'Waffles, brownies, shakes, sundaes, cakes, and sweet sharing boxes.', 'https://images.unsplash.com/photo-1551024506-0bccd828d307?auto=format&fit=crop&w=900&q=80', '2:00 PM - 1:00 AM', 95, 350, 'approved'),
('Rimsha Ali', 'Sea Salt Grill', 'seasalt@bigdemo.muncho.test', '03220020010', @demo_hash, 'DHA Phase 6, Lahore', 'Seafood', 'Grilled fish, prawns, rice bowls, lemon butter plates, and seafood platters.', 'https://images.unsplash.com/photo-1559737558-2f5a35f4523b?auto=format&fit=crop&w=900&q=80', '3:00 PM - 12:00 AM', 170, 900, 'approved'),
('Ayan Malik', 'Student Bites', 'studentbites@bigdemo.muncho.test', '03220020011', @demo_hash, 'University Road, Lahore', 'Fast Food', 'Budget burgers, rolls, fries, pasta cups, chai, and campus snack boxes.', 'https://images.unsplash.com/photo-1512152272829-e3139592d56f?auto=format&fit=crop&w=900&q=80', '10:00 AM - 3:00 AM', 60, 180, 'approved'),
('Mishal Javed', 'Pasta Palace', 'pastapalace@bigdemo.muncho.test', '03220020012', @demo_hash, 'Gulberg III, Lahore', 'Italian', 'Creamy pasta, baked pasta trays, pizzas, garlic bread, and Italian desserts.', 'https://images.unsplash.com/photo-1473093295043-cdd812d0e601?auto=format&fit=crop&w=900&q=80', '12:00 PM - 11:45 PM', 140, 600, 'approved'),
('Shayan Haider', 'Sushi Harbor', 'sushiharbor@bigdemo.muncho.test', '03220020013', @demo_hash, 'DHA Phase 5, Lahore', 'Japanese', 'Sushi rolls, ramen, tempura, rice bowls, and Japanese-style drinks.', 'https://images.unsplash.com/photo-1579584425555-c3ce17fd4351?auto=format&fit=crop&w=900&q=80', '1:00 PM - 12:00 AM', 180, 850, 'approved'),
('Nida Batool', 'Tandoor Tales', 'tandoortales@bigdemo.muncho.test', '03220020014', @demo_hash, 'Anarkali, Lahore', 'Pakistani', 'Fresh naan, tikka, handi, pulao, seekh kabab, and tandoori platters.', 'https://images.unsplash.com/photo-1626777552726-4a6b54c97e46?auto=format&fit=crop&w=900&q=80', '11:00 AM - 12:30 AM', 100, 400, 'approved'),
('Faraz Ahmed', 'Vegan Valley', 'veganvalley@bigdemo.muncho.test', '03220020015', @demo_hash, 'Garden Town, Lahore', 'Vegan', 'Plant-based wraps, bowls, smoothies, tofu plates, and vegan desserts.', 'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=900&q=80', '10:00 AM - 10:00 PM', 120, 500, 'pending'),
('Maham Gill', 'Cloud Biryani', 'cloudbiryani@bigdemo.muncho.test', '03220020016', @demo_hash, 'Online Kitchen, Lahore', 'Biryani', 'Cloud kitchen focused on biryani buckets, pulao, raita, and quick desi delivery.', 'https://images.unsplash.com/photo-1563379091339-03246963d96c?auto=format&fit=crop&w=900&q=80', '12:00 PM - 11:00 PM', 90, 350, 'suspended');

INSERT INTO restaurant_operations (restaurant_id, logo_url, banner_url, delivery_areas, address_details, is_paused, holiday_note)
SELECT id, image_url, image_url, 'Gulberg, DHA, Johar Town, Model Town, Bahria Town, University Road', CONCAT(location, ' commercial kitchen'), IF(status = 'suspended', 1, 0), IF(status = 'suspended', 'Temporarily paused for quality review.', NULL)
FROM restaurants
WHERE email LIKE '%@bigdemo.muncho.test';

CREATE TEMPORARY TABLE demo_menu_seed (
    restaurant_email VARCHAR(150),
    item_name VARCHAR(160),
    item_description TEXT,
    category VARCHAR(80),
    price DECIMAL(10,2),
    image_url VARCHAR(500),
    is_available TINYINT(1)
);

INSERT INTO demo_menu_seed VALUES
('noodlenest@bigdemo.muncho.test','Chicken Chow Mein','Wok-tossed noodles with chicken, vegetables, and house sauce.','Noodles',690,'https://images.unsplash.com/photo-1585032226651-759b368d7246?auto=format&fit=crop&w=700&q=80',1),
('noodlenest@bigdemo.muncho.test','Beef Chili Dry','Crispy beef strips with green chilies and garlic sauce.','Mains',980,'https://images.unsplash.com/photo-1525755662778-989d0524087e?auto=format&fit=crop&w=700&q=80',1),
('noodlenest@bigdemo.muncho.test','Dumpling Basket','Steamed chicken dumplings with spicy dipping sauce.','Dumplings',620,'https://images.unsplash.com/photo-1496116218417-1a781b1c416c?auto=format&fit=crop&w=700&q=80',1),
('noodlenest@bigdemo.muncho.test','Thai Basil Rice','Fragrant rice with chicken, basil, egg, and chili paste.','Rice Bowls',740,'https://images.unsplash.com/photo-1512058564366-18510be2db19?auto=format&fit=crop&w=700&q=80',1),
('noodlenest@bigdemo.muncho.test','Hot and Sour Soup','Classic soup with chicken, mushrooms, egg, and black pepper.','Soups',360,'https://images.unsplash.com/photo-1547592166-23ac45744acd?auto=format&fit=crop&w=700&q=80',1),
('noodlenest@bigdemo.muncho.test','Honey Sesame Chicken','Sticky sesame chicken bites served with plain rice.','Mains',880,'https://images.unsplash.com/photo-1604908554027-33e08a958b87?auto=format&fit=crop&w=700&q=80',1),
('urbanpizza@bigdemo.muncho.test','Pepperoni Max Pizza','Loaded pepperoni, mozzarella, oregano, and chili flakes.','Pizza',1350,'https://images.unsplash.com/photo-1628840042765-356cda07504e?auto=format&fit=crop&w=700&q=80',1),
('urbanpizza@bigdemo.muncho.test','Creamy Fajita Pizza','Chicken fajita topping with onions, peppers, and creamy sauce.','Pizza',1250,'https://images.unsplash.com/photo-1594007654729-407eedc4be65?auto=format&fit=crop&w=700&q=80',1),
('urbanpizza@bigdemo.muncho.test','Cheesy Garlic Bread','Toasted bread topped with garlic butter and mozzarella.','Sides',420,'https://images.unsplash.com/photo-1619531038896-deaff53d151b?auto=format&fit=crop&w=700&q=80',1),
('urbanpizza@bigdemo.muncho.test','Pizza Fries','Fries loaded with pizza sauce, cheese, chicken, and olives.','Sides',650,'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=700&q=80',1),
('urbanpizza@bigdemo.muncho.test','Family Slice Deal','Large pizza, garlic bread, fries, and two drinks.','Deals',2450,'https://images.unsplash.com/photo-1565299624946-b28f40a0ae38?auto=format&fit=crop&w=700&q=80',1),
('urbanpizza@bigdemo.muncho.test','Nutella Calzone','Sweet folded pizza filled with chocolate hazelnut spread.','Desserts',590,'https://images.unsplash.com/photo-1606890737304-57a1ca8a5b62?auto=format&fit=crop&w=700&q=80',1),
('kebabistan@bigdemo.muncho.test','Malai Boti','Creamy grilled chicken boti served with naan and chutney.','BBQ',790,'https://images.unsplash.com/photo-1599487488170-d11ec9c172f0?auto=format&fit=crop&w=700&q=80',1),
('kebabistan@bigdemo.muncho.test','Beef Seekh Kabab','Charcoal grilled beef kababs with mint chutney.','BBQ',620,'https://images.unsplash.com/photo-1544025162-d76694265947?auto=format&fit=crop&w=700&q=80',1),
('kebabistan@bigdemo.muncho.test','Chicken Tikka Leg','Smoky tikka leg with salad, raita, and naan.','BBQ',540,'https://images.unsplash.com/photo-1598515214211-89d3c73ae83b?auto=format&fit=crop&w=700&q=80',1),
('kebabistan@bigdemo.muncho.test','BBQ Family Platter','Assorted kabab, tikka, malai boti, naan, rice, and drinks.','Platters',2850,'https://images.unsplash.com/photo-1555939594-58d7cb561ad1?auto=format&fit=crop&w=700&q=80',1),
('kebabistan@bigdemo.muncho.test','Afghani Boti','Mild grilled boti with yogurt marinade and lemon.','BBQ',850,'https://images.unsplash.com/photo-1603360946369-dc9bb6258143?auto=format&fit=crop&w=700&q=80',1),
('kebabistan@bigdemo.muncho.test','Garlic Naan','Fresh tandoor naan brushed with garlic butter.','Breads',180,'https://images.unsplash.com/photo-1601050690117-94f5f6fa8bd7?auto=format&fit=crop&w=700&q=80',1),
('breakfastbarn@bigdemo.muncho.test','Aloo Paratha','Stuffed potato paratha served with yogurt and pickle.','Parathas',280,'https://images.unsplash.com/photo-1601050690597-df0568f70950?auto=format&fit=crop&w=700&q=80',1),
('breakfastbarn@bigdemo.muncho.test','Cheese Omelette','Three-egg omelette with cheese, herbs, and toast.','Eggs',390,'https://images.unsplash.com/photo-1525351484163-7529414344d8?auto=format&fit=crop&w=700&q=80',1),
('breakfastbarn@bigdemo.muncho.test','Pancake Stack','Fluffy pancakes with maple syrup, butter, and berries.','Pancakes',560,'https://images.unsplash.com/photo-1528207776546-365bb710ee93?auto=format&fit=crop&w=700&q=80',1),
('breakfastbarn@bigdemo.muncho.test','Halwa Puri Tray','Puri, chana, halwa, achar, and lassi for one.','Desi Breakfast',520,'https://images.unsplash.com/photo-1631515242808-497c3fbd3972?auto=format&fit=crop&w=700&q=80',1),
('breakfastbarn@bigdemo.muncho.test','French Toast','Golden toast with cinnamon, cream, and honey.','Sweet Breakfast',430,'https://images.unsplash.com/photo-1484723091739-30a097e8f929?auto=format&fit=crop&w=700&q=80',1),
('breakfastbarn@bigdemo.muncho.test','Karak Breakfast Tea','Strong milk tea with cardamom and brown sugar.','Drinks',170,'https://images.unsplash.com/photo-1571934811356-5cc061b6821f?auto=format&fit=crop&w=700&q=80',1),
('wraprepublic@bigdemo.muncho.test','Chicken Shawarma Wrap','Grilled chicken, garlic sauce, pickles, and fries in pita.','Wraps',430,'https://images.unsplash.com/photo-1529006557810-274b9b2fc783?auto=format&fit=crop&w=700&q=80',1),
('wraprepublic@bigdemo.muncho.test','Zinger Tortilla Wrap','Crispy chicken, lettuce, cheese, and spicy mayo.','Wraps',520,'https://images.unsplash.com/photo-1626700051175-6818013e1d4f?auto=format&fit=crop&w=700&q=80',1),
('wraprepublic@bigdemo.muncho.test','Loaded Shawarma Fries','Fries topped with chicken, garlic mayo, olives, and sauces.','Fries',690,'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=700&q=80',1),
('wraprepublic@bigdemo.muncho.test','Falafel Wrap','Falafel, hummus, tahini, cucumber, and fresh salad.','Veggie Wraps',450,'https://images.unsplash.com/photo-1543339308-43e59d6b73a6?auto=format&fit=crop&w=700&q=80',1),
('wraprepublic@bigdemo.muncho.test','Student Combo Wrap','Chicken wrap, fries, and cold drink.','Deals',780,'https://images.unsplash.com/photo-1628294895950-9805252327bc?auto=format&fit=crop&w=700&q=80',1),
('wraprepublic@bigdemo.muncho.test','Chipotle Beef Wrap','Beef strips, chipotle sauce, rice, beans, and cheese.','Wraps',610,'https://images.unsplash.com/photo-1626700051180-9828fe5057ea?auto=format&fit=crop&w=700&q=80',1),
('greenspoon@bigdemo.muncho.test','Grilled Chicken Salad','Greens, grilled chicken, cherry tomatoes, olives, and lemon dressing.','Salads',690,'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=700&q=80',1),
('greenspoon@bigdemo.muncho.test','Protein Power Bowl','Brown rice, chicken, chickpeas, greens, and herb dressing.','Bowls',790,'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=700&q=80',1),
('greenspoon@bigdemo.muncho.test','Avocado Toast','Sourdough, avocado, egg, chili flakes, and lemon.','Breakfast',580,'https://images.unsplash.com/photo-1525351484163-7529414344d8?auto=format&fit=crop&w=700&q=80',1),
('greenspoon@bigdemo.muncho.test','Berry Smoothie Bowl','Yogurt, berries, banana, granola, honey, and chia.','Smoothie Bowls',620,'https://images.unsplash.com/photo-1494597564530-871f2b93ac55?auto=format&fit=crop&w=700&q=80',1),
('greenspoon@bigdemo.muncho.test','Detox Green Juice','Apple, spinach, cucumber, lemon, ginger, and mint.','Drinks',360,'https://images.unsplash.com/photo-1610970881699-44a5587cabec?auto=format&fit=crop&w=700&q=80',1),
('greenspoon@bigdemo.muncho.test','Tuna Rice Bowl','Tuna, rice, cucumber, corn, lettuce, and sesame dressing.','Bowls',850,'https://images.unsplash.com/photo-1505253716362-afaea1d3d1af?auto=format&fit=crop&w=700&q=80',0),
('burgerforge@bigdemo.muncho.test','Classic Smash Burger','Smashed beef patty, cheddar, pickles, onion, and house sauce.','Burgers',720,'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=700&q=80',1),
('burgerforge@bigdemo.muncho.test','Double Forge Burger','Double beef, double cheese, caramelized onions, and spicy mayo.','Burgers',980,'https://images.unsplash.com/photo-1594212699903-ec8a3eca50f5?auto=format&fit=crop&w=700&q=80',1),
('burgerforge@bigdemo.muncho.test','Crispy Chicken Burger','Crunchy chicken fillet, lettuce, cheese, and ranch sauce.','Burgers',680,'https://images.unsplash.com/photo-1571091718767-18b5b1457add?auto=format&fit=crop&w=700&q=80',1),
('burgerforge@bigdemo.muncho.test','Loaded Animal Fries','Fries with cheese sauce, grilled onions, and beef bits.','Sides',590,'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=700&q=80',1),
('burgerforge@bigdemo.muncho.test','Burger Duo Deal','Two burgers, two fries, and two drinks.','Deals',1850,'https://images.unsplash.com/photo-1550547660-d9450f859349?auto=format&fit=crop&w=700&q=80',1),
('burgerforge@bigdemo.muncho.test','Salted Caramel Shake','Thick caramel shake topped with cream.','Shakes',430,'https://images.unsplash.com/photo-1572490122747-3968b75cc699?auto=format&fit=crop&w=700&q=80',1),
('curryclub@bigdemo.muncho.test','Chicken Karahi','Tomato-based chicken karahi with green chilies and naan.','Karahi',1250,'https://images.unsplash.com/photo-1585937421612-70a008356fbe?auto=format&fit=crop&w=700&q=80',1),
('curryclub@bigdemo.muncho.test','Mutton Handi','Creamy mutton handi cooked with spices and butter.','Handi',1680,'https://images.unsplash.com/photo-1604908176997-125f25cc6f3d?auto=format&fit=crop&w=700&q=80',1),
('curryclub@bigdemo.muncho.test','Chicken Biryani','Spiced rice with chicken, potatoes, raita, and salad.','Biryani',450,'https://images.unsplash.com/photo-1563379091339-03246963d96c?auto=format&fit=crop&w=700&q=80',1),
('curryclub@bigdemo.muncho.test','Nihari Bowl','Slow-cooked beef nihari served with naan and garnish.','Desi Mains',780,'https://images.unsplash.com/photo-1604909052743-94e838986d24?auto=format&fit=crop&w=700&q=80',1),
('curryclub@bigdemo.muncho.test','Family Desi Deal','Karahi, biryani, naan, raita, salad, and drinks.','Deals',2750,'https://images.unsplash.com/photo-1631515242808-497c3fbd3972?auto=format&fit=crop&w=700&q=80',1),
('curryclub@bigdemo.muncho.test','Sweet Lassi','Chilled yogurt drink with cardamom and cream.','Drinks',260,'https://images.unsplash.com/photo-1553530666-ba11a7da3888?auto=format&fit=crop&w=700&q=80',1),
('dessertorbit@bigdemo.muncho.test','Belgian Waffle','Crispy waffle with chocolate sauce, berries, and cream.','Waffles',690,'https://images.unsplash.com/photo-1562376552-0d160a2f238d?auto=format&fit=crop&w=700&q=80',1),
('dessertorbit@bigdemo.muncho.test','Molten Lava Cake','Warm chocolate cake with melted center and ice cream.','Cakes',620,'https://images.unsplash.com/photo-1606313564200-e75d5e30476c?auto=format&fit=crop&w=700&q=80',1),
('dessertorbit@bigdemo.muncho.test','Brownie Sundae','Brownies, vanilla ice cream, chocolate sauce, and nuts.','Sundaes',580,'https://images.unsplash.com/photo-1563805042-7684c019e1cb?auto=format&fit=crop&w=700&q=80',1),
('dessertorbit@bigdemo.muncho.test','Lotus Cheesecake Slice','Creamy cheesecake topped with Lotus spread and crumbs.','Cheesecake',540,'https://images.unsplash.com/photo-1533134242443-d4fd215305ad?auto=format&fit=crop&w=700&q=80',1),
('dessertorbit@bigdemo.muncho.test','Oreo Shake','Thick Oreo milkshake with whipped cream.','Shakes',450,'https://images.unsplash.com/photo-1572490122747-3968b75cc699?auto=format&fit=crop&w=700&q=80',1),
('dessertorbit@bigdemo.muncho.test','Mini Donut Box','Mini donuts with chocolate, glaze, and sprinkles.','Donuts',760,'https://images.unsplash.com/photo-1551024506-0bccd828d307?auto=format&fit=crop&w=700&q=80',1),
('seasalt@bigdemo.muncho.test','Grilled Fish Fillet','Lemon herb grilled fish with rice and vegetables.','Seafood',1350,'https://images.unsplash.com/photo-1519708227418-c8fd9a32b7a2?auto=format&fit=crop&w=700&q=80',1),
('seasalt@bigdemo.muncho.test','Butter Garlic Prawns','Prawns cooked in garlic butter with toasted bread.','Seafood',1680,'https://images.unsplash.com/photo-1565680018434-b513d5e5fd47?auto=format&fit=crop&w=700&q=80',1),
('seasalt@bigdemo.muncho.test','Fish and Chips','Crispy fish strips served with fries and tartar sauce.','Seafood',1120,'https://images.unsplash.com/photo-1579208030886-b937da0925dc?auto=format&fit=crop&w=700&q=80',1),
('seasalt@bigdemo.muncho.test','Seafood Rice Bowl','Rice bowl with fish, prawns, vegetables, and chili sauce.','Rice Bowls',1490,'https://images.unsplash.com/photo-1547496502-affa22d38842?auto=format&fit=crop&w=700&q=80',1),
('seasalt@bigdemo.muncho.test','Tartar Fries','Fries topped with tartar sauce and crispy fish chunks.','Sides',620,'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=700&q=80',1),
('seasalt@bigdemo.muncho.test','Lemon Mint Cooler','Chilled lemon mint drink with crushed ice.','Drinks',280,'https://images.unsplash.com/photo-1556679343-c7306c1976bc?auto=format&fit=crop&w=700&q=80',1),
('studentbites@bigdemo.muncho.test','Budget Zinger','Crispy chicken burger with mayo and lettuce.','Burgers',390,'https://images.unsplash.com/photo-1571091718767-18b5b1457add?auto=format&fit=crop&w=700&q=80',1),
('studentbites@bigdemo.muncho.test','Masala Fries','Crispy fries with masala seasoning and sauces.','Fries',220,'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=700&q=80',1),
('studentbites@bigdemo.muncho.test','Pasta Cup','Creamy chicken pasta served in a student-size cup.','Pasta',350,'https://images.unsplash.com/photo-1645112411341-6c4fd023714a?auto=format&fit=crop&w=700&q=80',1),
('studentbites@bigdemo.muncho.test','Campus Roll','Paratha roll with chicken, egg, and chutney.','Rolls',280,'https://images.unsplash.com/photo-1626700051175-6818013e1d4f?auto=format&fit=crop&w=700&q=80',1),
('studentbites@bigdemo.muncho.test','Hostel Deal','Burger, fries, roll, and drink at student pricing.','Deals',850,'https://images.unsplash.com/photo-1512152272829-e3139592d56f?auto=format&fit=crop&w=700&q=80',1),
('studentbites@bigdemo.muncho.test','Iced Coffee','Cold coffee with chocolate drizzle.','Drinks',250,'https://images.unsplash.com/photo-1461023058943-07fcbe16d735?auto=format&fit=crop&w=700&q=80',1),
('pastapalace@bigdemo.muncho.test','Alfredo Pasta','Creamy white sauce pasta with grilled chicken and mushrooms.','Pasta',850,'https://images.unsplash.com/photo-1645112411341-6c4fd023714a?auto=format&fit=crop&w=700&q=80',1),
('pastapalace@bigdemo.muncho.test','Arrabbiata Pasta','Spicy tomato pasta with olives, herbs, and parmesan.','Pasta',760,'https://images.unsplash.com/photo-1473093295043-cdd812d0e601?auto=format&fit=crop&w=700&q=80',1),
('pastapalace@bigdemo.muncho.test','Chicken Lasagna','Layered baked pasta with chicken, tomato sauce, and cheese.','Baked Pasta',980,'https://images.unsplash.com/photo-1619895092538-128341789043?auto=format&fit=crop&w=700&q=80',1),
('pastapalace@bigdemo.muncho.test','Margherita Pizza','Tomato, mozzarella, basil, and olive oil.','Pizza',990,'https://images.unsplash.com/photo-1604382354936-07c5d9983bd3?auto=format&fit=crop&w=700&q=80',1),
('pastapalace@bigdemo.muncho.test','Garlic Breadsticks','Breadsticks with garlic butter and marinara dip.','Sides',360,'https://images.unsplash.com/photo-1619531038896-deaff53d151b?auto=format&fit=crop&w=700&q=80',1),
('pastapalace@bigdemo.muncho.test','Tiramisu Cup','Coffee-soaked dessert cup with mascarpone cream.','Desserts',520,'https://images.unsplash.com/photo-1571877227200-a0d98ea607e9?auto=format&fit=crop&w=700&q=80',1),
('sushiharbor@bigdemo.muncho.test','California Roll','Crab, cucumber, avocado, rice, nori, and sesame.','Sushi',1180,'https://images.unsplash.com/photo-1617196034796-73dfa7b1fd56?auto=format&fit=crop&w=700&q=80',1),
('sushiharbor@bigdemo.muncho.test','Spicy Tuna Roll','Tuna, spicy mayo, cucumber, and sesame topping.','Sushi',1420,'https://images.unsplash.com/photo-1579584425555-c3ce17fd4351?auto=format&fit=crop&w=700&q=80',1),
('sushiharbor@bigdemo.muncho.test','Chicken Ramen','Noodles in broth with chicken, egg, mushrooms, and greens.','Ramen',1290,'https://images.unsplash.com/photo-1569718212165-3a8278d5f624?auto=format&fit=crop&w=700&q=80',1),
('sushiharbor@bigdemo.muncho.test','Tempura Prawns','Crispy prawns served with dipping sauce.','Tempura',1550,'https://images.unsplash.com/photo-1553621042-f6e147245754?auto=format&fit=crop&w=700&q=80',1),
('sushiharbor@bigdemo.muncho.test','Teriyaki Chicken Bowl','Rice bowl with teriyaki chicken and vegetables.','Rice Bowls',980,'https://images.unsplash.com/photo-1512058564366-18510be2db19?auto=format&fit=crop&w=700&q=80',1),
('sushiharbor@bigdemo.muncho.test','Miso Soup','Warm miso soup with tofu, seaweed, and spring onion.','Soups',320,'https://images.unsplash.com/photo-1547592166-23ac45744acd?auto=format&fit=crop&w=700&q=80',1),
('tandoortales@bigdemo.muncho.test','Chicken Tandoori','Tandoor-roasted chicken with naan and chutney.','Tandoor',690,'https://images.unsplash.com/photo-1598515214211-89d3c73ae83b?auto=format&fit=crop&w=700&q=80',1),
('tandoortales@bigdemo.muncho.test','Seekh Kabab Naan','Seekh kabab wrapped in naan with onions and sauce.','Rolls',440,'https://images.unsplash.com/photo-1544025162-d76694265947?auto=format&fit=crop&w=700&q=80',1),
('tandoortales@bigdemo.muncho.test','Beef Pulao','Spiced rice cooked with beef, stock, and fried onions.','Rice',560,'https://images.unsplash.com/photo-1631515243349-e0cb75fb8d3a?auto=format&fit=crop&w=700&q=80',1),
('tandoortales@bigdemo.muncho.test','Chicken Handi','Creamy chicken handi served with naan.','Handi',1180,'https://images.unsplash.com/photo-1604908176997-125f25cc6f3d?auto=format&fit=crop&w=700&q=80',1),
('tandoortales@bigdemo.muncho.test','Roghni Naan','Soft roghni naan baked fresh in tandoor.','Breads',160,'https://images.unsplash.com/photo-1601050690117-94f5f6fa8bd7?auto=format&fit=crop&w=700&q=80',1),
('tandoortales@bigdemo.muncho.test','Tandoori Family Box','Tandoori chicken, kabab, pulao, naan, raita, and drink.','Deals',2250,'https://images.unsplash.com/photo-1626777552726-4a6b54c97e46?auto=format&fit=crop&w=700&q=80',1),
('veganvalley@bigdemo.muncho.test','Tofu Buddha Bowl','Tofu, rice, greens, chickpeas, avocado, and tahini dressing.','Bowls',860,'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=700&q=80',1),
('veganvalley@bigdemo.muncho.test','Vegan Falafel Wrap','Falafel, hummus, pickles, salad, and tahini in flatbread.','Wraps',540,'https://images.unsplash.com/photo-1543339308-43e59d6b73a6?auto=format&fit=crop&w=700&q=80',1),
('veganvalley@bigdemo.muncho.test','Plant Burger','Plant patty, lettuce, tomato, vegan mayo, and fries.','Burgers',790,'https://images.unsplash.com/photo-1520072959219-c595dc870360?auto=format&fit=crop&w=700&q=80',1),
('veganvalley@bigdemo.muncho.test','Mango Chia Cup','Mango puree, coconut milk, chia, and granola.','Desserts',420,'https://images.unsplash.com/photo-1494597564530-871f2b93ac55?auto=format&fit=crop&w=700&q=80',1),
('veganvalley@bigdemo.muncho.test','Green Protein Smoothie','Spinach, banana, vegan protein, apple, and almond milk.','Drinks',480,'https://images.unsplash.com/photo-1610970881699-44a5587cabec?auto=format&fit=crop&w=700&q=80',1),
('veganvalley@bigdemo.muncho.test','Vegan Pasta','Tomato basil pasta with mushrooms and olive oil.','Pasta',720,'https://images.unsplash.com/photo-1473093295043-cdd812d0e601?auto=format&fit=crop&w=700&q=80',1),
('cloudbiryani@bigdemo.muncho.test','Chicken Biryani Box','Chicken biryani with raita, salad, and shami kabab.','Biryani',480,'https://images.unsplash.com/photo-1563379091339-03246963d96c?auto=format&fit=crop&w=700&q=80',1),
('cloudbiryani@bigdemo.muncho.test','Beef Biryani Box','Spiced beef biryani with raita and salad.','Biryani',620,'https://images.unsplash.com/photo-1631515243349-e0cb75fb8d3a?auto=format&fit=crop&w=700&q=80',1),
('cloudbiryani@bigdemo.muncho.test','Family Biryani Bucket','Large bucket serving four with raita and drinks.','Deals',1780,'https://images.unsplash.com/photo-1599043513900-ed6fe01d3833?auto=format&fit=crop&w=700&q=80',1),
('cloudbiryani@bigdemo.muncho.test','Chicken Pulao','Yakhni pulao with chicken, fried onions, and raita.','Rice',430,'https://images.unsplash.com/photo-1631515242808-497c3fbd3972?auto=format&fit=crop&w=700&q=80',1),
('cloudbiryani@bigdemo.muncho.test','Raita Bowl','Fresh yogurt raita with cucumber and herbs.','Sides',120,'https://images.unsplash.com/photo-1553530666-ba11a7da3888?auto=format&fit=crop&w=700&q=80',1),
('cloudbiryani@bigdemo.muncho.test','Shami Kabab Pair','Two shami kababs with chutney.','Sides',240,'https://images.unsplash.com/photo-1544025162-d76694265947?auto=format&fit=crop&w=700&q=80',1);

INSERT INTO menu_items (restaurant_id, name, description, category, price, image_url, is_available)
SELECT r.id, m.item_name, m.item_description, m.category, m.price, m.image_url, m.is_available
FROM demo_menu_seed m
JOIN restaurants r ON r.email = m.restaurant_email;

DROP TEMPORARY TABLE demo_menu_seed;

INSERT INTO discounts (restaurant_id, code, description, discount_type, discount_value, min_order, start_date, end_date, is_active)
SELECT NULL, 'BIGWELCOME', 'Rs. 200 off selected big demo orders above Rs. 1200', 'fixed', 200, 1200, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 120 DAY), 1
UNION ALL SELECT id, CONCAT('BIG', UPPER(SUBSTRING(REPLACE(name, ' ', ''), 1, 6))), CONCAT('Special demo offer from ', name), 'percentage', 12, min_order, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 90 DAY), 1
FROM restaurants
WHERE email LIKE '%@bigdemo.muncho.test' AND status = 'approved';

CREATE TEMPORARY TABLE demo_seq (n INT PRIMARY KEY);
INSERT INTO demo_seq (n) VALUES
(1),(2),(3),(4),(5),(6),(7),(8),(9),(10),(11),(12),(13),(14),(15),(16),(17),(18),(19),(20),
(21),(22),(23),(24),(25),(26),(27),(28),(29),(30),(31),(32),(33),(34),(35),(36),(37),(38),(39),(40),
(41),(42),(43),(44),(45),(46),(47),(48),(49),(50),(51),(52),(53),(54),(55),(56),(57),(58),(59),(60),
(61),(62),(63),(64),(65),(66),(67),(68),(69),(70),(71),(72),(73),(74),(75),(76),(77),(78),(79),(80),
(81),(82),(83),(84),(85),(86),(87),(88),(89),(90),(91),(92),(93),(94),(95),(96),(97),(98),(99),(100),
(101),(102),(103),(104),(105),(106),(107),(108),(109),(110),(111),(112),(113),(114),(115),(116),(117),(118),(119),(120);

INSERT INTO orders
(order_number, user_id, restaurant_id, address_id, delivery_address, subtotal, discount_id, discount_amount, delivery_fee, total, payment_method, payment_status, order_status, customer_note, created_at)
SELECT
    CONCAT('BIGORD', LPAD(s.n, 4, '0')),
    u.id,
    r.id,
    a.id,
    CONCAT(a.label, ': ', a.full_name, ', ', a.phone, ', ', a.address_line, ', ', a.area, ', ', a.city),
    s.subtotal,
    CASE WHEN MOD(s.n, 4) = 0 THEN (SELECT id FROM discounts WHERE code = 'BIGWELCOME' LIMIT 1) ELSE NULL END,
    CASE WHEN MOD(s.n, 4) = 0 THEN LEAST(200, s.subtotal * 0.10) ELSE 0 END,
    r.delivery_fee,
    s.subtotal - CASE WHEN MOD(s.n, 4) = 0 THEN LEAST(200, s.subtotal * 0.10) ELSE 0 END + r.delivery_fee,
    'Cash on Delivery',
    CASE WHEN s.order_status = 'Delivered' OR MOD(s.n, 3) = 0 THEN 'Paid' ELSE 'Unpaid' END,
    s.order_status,
    ELT(1 + MOD(s.n, 6), 'Extra sauce please', 'Call before delivery', 'No onions', 'Deliver to gate', 'Keep it spicy', 'No special note'),
    DATE_SUB(DATE_ADD(NOW(), INTERVAL MOD(s.n * 41, 900) MINUTE), INTERVAL MOD(s.n * 5, 90) DAY)
FROM (
    SELECT n,
           700 + MOD(n * 73, 2800) AS subtotal,
           ELT(1 + MOD(n, 5), 'Pending', 'Preparing', 'Out for delivery', 'Delivered', 'Rejected') AS order_status
    FROM demo_seq
) s
JOIN users u ON u.email = ELT(1 + MOD(s.n, 20),
    'ammar@bigdemo.muncho.test','hania@bigdemo.muncho.test','rida@bigdemo.muncho.test','sameer@bigdemo.muncho.test','iqra@bigdemo.muncho.test',
    'taha@bigdemo.muncho.test','noor@bigdemo.muncho.test','hassan@bigdemo.muncho.test','mehak@bigdemo.muncho.test','usama@bigdemo.muncho.test',
    'laiba@bigdemo.muncho.test','bilal@bigdemo.muncho.test','mariam@bigdemo.muncho.test','saad@bigdemo.muncho.test','eman@bigdemo.muncho.test',
    'rayyan@bigdemo.muncho.test','musa@bigdemo.muncho.test','alina@bigdemo.muncho.test','zunair@bigdemo.muncho.test','fiza@bigdemo.muncho.test')
JOIN restaurants r ON r.email = ELT(1 + MOD(s.n * 3, 14),
    'noodlenest@bigdemo.muncho.test','urbanpizza@bigdemo.muncho.test','kebabistan@bigdemo.muncho.test','breakfastbarn@bigdemo.muncho.test',
    'wraprepublic@bigdemo.muncho.test','greenspoon@bigdemo.muncho.test','burgerforge@bigdemo.muncho.test','curryclub@bigdemo.muncho.test',
    'dessertorbit@bigdemo.muncho.test','seasalt@bigdemo.muncho.test','studentbites@bigdemo.muncho.test','pastapalace@bigdemo.muncho.test',
    'sushiharbor@bigdemo.muncho.test','tandoortales@bigdemo.muncho.test')
JOIN addresses a ON a.user_id = u.id AND a.is_default = 1;

INSERT INTO order_items (order_id, menu_item_id, item_name, price, quantity, item_total)
SELECT o.id, mi.id, mi.name, mi.price, 1 + MOD(o.id, 3), mi.price * (1 + MOD(o.id, 3))
FROM orders o
JOIN menu_items mi ON mi.id = (SELECT MIN(x.id) FROM menu_items x WHERE x.restaurant_id = o.restaurant_id)
WHERE o.order_number LIKE 'BIGORD%';

INSERT INTO order_items (order_id, menu_item_id, item_name, price, quantity, item_total)
SELECT o.id, mi.id, mi.name, mi.price, 1 + MOD(o.id + 1, 2), mi.price * (1 + MOD(o.id + 1, 2))
FROM orders o
JOIN menu_items mi ON mi.id = (
    SELECT MIN(x.id)
    FROM menu_items x
    WHERE x.restaurant_id = o.restaurant_id
      AND x.id > (SELECT MIN(y.id) FROM menu_items y WHERE y.restaurant_id = o.restaurant_id)
)
WHERE o.order_number LIKE 'BIGORD%' AND MOD(o.id, 2) = 0;

UPDATE orders o
JOIN (
    SELECT order_id, SUM(item_total) AS item_subtotal
    FROM order_items
    GROUP BY order_id
) x ON x.order_id = o.id
SET o.subtotal = x.item_subtotal,
    o.discount_amount = CASE WHEN o.discount_id IS NULL THEN 0 ELSE LEAST(200, x.item_subtotal * 0.10) END,
    o.total = x.item_subtotal - CASE WHEN o.discount_id IS NULL THEN 0 ELSE LEAST(200, x.item_subtotal * 0.10) END + o.delivery_fee
WHERE o.order_number LIKE 'BIGORD%';

INSERT INTO reviews (user_id, restaurant_id, order_id, rating, comment, created_at)
SELECT o.user_id, o.restaurant_id, o.id,
       3 + MOD(o.id, 3),
       ELT(1 + MOD(o.id, 8),
           'Food arrived hot and tasted fresh.',
           'Great packaging and good portions.',
           'Delivery was quick and the rider called on time.',
           'Amazing flavor, will order again.',
           'Good value for students.',
           'Restaurant followed the note perfectly.',
           'The deal was excellent for the price.',
           'Presentation looked professional.'),
       DATE_ADD(o.created_at, INTERVAL 1 DAY)
FROM orders o
WHERE o.order_number LIKE 'BIGORD%' AND o.order_status = 'Delivered';

INSERT INTO review_replies (review_id, restaurant_id, reply, is_reported)
SELECT rv.id, rv.restaurant_id, 'Thank you for ordering from us. We appreciate your feedback.', 0
FROM reviews rv
JOIN orders o ON o.id = rv.order_id
WHERE o.order_number LIKE 'BIGORD%' AND MOD(rv.id, 2) = 0;

INSERT INTO favorite_restaurants (user_id, restaurant_id)
SELECT u.id, r.id
FROM demo_seq s
JOIN users u ON u.email = ELT(1 + MOD(s.n, 20),
    'ammar@bigdemo.muncho.test','hania@bigdemo.muncho.test','rida@bigdemo.muncho.test','sameer@bigdemo.muncho.test','iqra@bigdemo.muncho.test',
    'taha@bigdemo.muncho.test','noor@bigdemo.muncho.test','hassan@bigdemo.muncho.test','mehak@bigdemo.muncho.test','usama@bigdemo.muncho.test',
    'laiba@bigdemo.muncho.test','bilal@bigdemo.muncho.test','mariam@bigdemo.muncho.test','saad@bigdemo.muncho.test','eman@bigdemo.muncho.test',
    'rayyan@bigdemo.muncho.test','musa@bigdemo.muncho.test','alina@bigdemo.muncho.test','zunair@bigdemo.muncho.test','fiza@bigdemo.muncho.test')
JOIN restaurants r ON r.email = ELT(1 + MOD(s.n * 5, 14),
    'noodlenest@bigdemo.muncho.test','urbanpizza@bigdemo.muncho.test','kebabistan@bigdemo.muncho.test','breakfastbarn@bigdemo.muncho.test',
    'wraprepublic@bigdemo.muncho.test','greenspoon@bigdemo.muncho.test','burgerforge@bigdemo.muncho.test','curryclub@bigdemo.muncho.test',
    'dessertorbit@bigdemo.muncho.test','seasalt@bigdemo.muncho.test','studentbites@bigdemo.muncho.test','pastapalace@bigdemo.muncho.test',
    'sushiharbor@bigdemo.muncho.test','tandoortales@bigdemo.muncho.test')
WHERE s.n <= 70
ON DUPLICATE KEY UPDATE created_at = favorite_restaurants.created_at;

INSERT INTO support_messages (user_id, admin_id, sender_type, message, created_at)
SELECT u.id, NULL, 'customer',
       ELT(1 + MOD(u.id, 5), 'I need help with my delivery time.', 'Can I update my phone number?', 'The restaurant forgot sauce.', 'Please explain loyalty points.', 'How do I apply promo codes?'),
       DATE_SUB(NOW(), INTERVAL MOD(u.id * 3, 20) DAY)
FROM users u
WHERE u.email LIKE '%@bigdemo.muncho.test' AND MOD(u.id, 3) = 0;

INSERT INTO seller_support_tickets (restaurant_id, sender_type, subject, message, status, created_at)
SELECT r.id, 'seller',
       ELT(1 + MOD(r.id, 4), 'Payment settlement question', 'Menu image issue', 'Customer complaint', 'Promotion approval'),
       ELT(1 + MOD(r.id, 4), 'Please confirm this week payout cycle.', 'A few food images need admin review.', 'Need help resolving a customer issue.', 'Can this promo be featured on homepage?'),
       IF(MOD(r.id, 3) = 0, 'resolved', 'open'),
       DATE_SUB(NOW(), INTERVAL MOD(r.id * 2, 18) DAY)
FROM restaurants r
WHERE r.email LIKE '%@bigdemo.muncho.test';

INSERT INTO notifications (recipient_type, recipient_id, title, message, link, is_read, created_at)
SELECT 'seller', r.id, 'Demo: New order activity', CONCAT('Your big demo restaurant ', r.name, ' has fresh order activity.'), 'seller/orders.php', MOD(r.id, 2), DATE_SUB(NOW(), INTERVAL MOD(r.id, 9) DAY)
FROM restaurants r
WHERE r.email LIKE '%@bigdemo.muncho.test'
UNION ALL
SELECT 'customer', u.id, 'Demo: Offer available', 'A big demo promo code is available for your next order.', 'index.php#offers', MOD(u.id, 2), DATE_SUB(NOW(), INTERVAL MOD(u.id, 10) DAY)
FROM users u
WHERE u.email LIKE '%@bigdemo.muncho.test'
UNION ALL
SELECT 'admin', a.id, 'Demo: Big dataset loaded', 'The big demo dataset is ready for dashboard analytics.', 'admin/dashboard.php', 0, NOW()
FROM admins a;

INSERT INTO cart (user_id, menu_item_id, quantity)
SELECT u.id, mi.id, 1 + MOD(u.id, 2)
FROM users u
JOIN restaurants r ON r.email = 'studentbites@bigdemo.muncho.test'
JOIN menu_items mi ON mi.restaurant_id = r.id AND mi.name = 'Budget Zinger'
WHERE u.email IN ('ammar@bigdemo.muncho.test', 'hania@bigdemo.muncho.test')
ON DUPLICATE KEY UPDATE quantity = VALUES(quantity);

DROP TEMPORARY TABLE demo_seq;

SELECT
    (SELECT COUNT(*) FROM users WHERE email LIKE '%@bigdemo.muncho.test') AS big_demo_customers,
    (SELECT COUNT(*) FROM restaurants WHERE email LIKE '%@bigdemo.muncho.test') AS big_demo_restaurants,
    (SELECT COUNT(*) FROM menu_items mi JOIN restaurants r ON r.id = mi.restaurant_id WHERE r.email LIKE '%@bigdemo.muncho.test') AS big_demo_menu_items,
    (SELECT COUNT(*) FROM orders WHERE order_number LIKE 'BIGORD%') AS big_demo_orders,
    (SELECT COUNT(*) FROM reviews rv JOIN orders o ON o.id = rv.order_id WHERE o.order_number LIKE 'BIGORD%') AS big_demo_reviews;
