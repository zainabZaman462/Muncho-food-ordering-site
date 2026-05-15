# Muncho - Online Food Ordering System

Muncho is a simplified Foodpanda-style final year project built with HTML5, CSS3, JavaScript, PHP, MySQL, and XAMPP. It includes customer, restaurant/seller, and admin modules in one beginner-friendly codebase.

## Login Credentials

Use these demo accounts after importing `database/muncho.sql`. If you also imported `database/muncho_demo_update.sql`, the extra restaurant seller accounts below will be available too.

All seeded demo accounts use:

```text
Password: password
```

| Module | Login URL | Email | Password |
| --- | --- | --- | --- |
| Customer | `http://localhost/muncho/login.php` | `customer@muncho.test` | `password` |
| Customer | `http://localhost/muncho/login.php` | `hamza@muncho.test` | `password` |
| Restaurant/Seller | `http://localhost/muncho/seller/login.php` | `spicehub@muncho.test` | `password` |
| Restaurant/Seller | `http://localhost/muncho/seller/login.php` | `burgerlab@muncho.test` | `password` |
| Restaurant/Seller | `http://localhost/muncho/seller/login.php` | `pastapoint@muncho.test` | `password` |
| Restaurant/Seller | `http://localhost/muncho/seller/login.php` | `tacofiesta@muncho.test` | `password` |
| Restaurant/Seller | `http://localhost/muncho/seller/login.php` | `sweetcrust@muncho.test` | `password` |
| Restaurant/Seller | `http://localhost/muncho/seller/login.php` | `sushistreet@muncho.test` | `password` |
| Restaurant/Seller | `http://localhost/muncho/seller/login.php` | `chaijunction@muncho.test` | `password` |
| Admin | `http://localhost/muncho/admin/login.php` | `admin@muncho.test` | `password` |

Delivery rider accounts are created by `database/final_remaining_modules.sql` or automatically when the app initializes the final modules. All seeded rider accounts use:

```text
Password: Password123
```

| Module | Login URL | Email | Password |
| --- | --- | --- | --- |
| Delivery/Rider | `http://localhost/muncho/delivery/login.php` | `rider1@muncho.test` | `Password123` |
| Delivery/Rider | `http://localhost/muncho/delivery/login.php` | `rider2@muncho.test` | `Password123` |
| Delivery/Rider | `http://localhost/muncho/delivery/login.php` | `rider3@muncho.test` | `Password123` |
| Delivery/Rider | `http://localhost/muncho/delivery/login.php` | `rider4@muncho.test` | `Password123` |
| Delivery/Rider | `http://localhost/muncho/delivery/login.php` | `rider5@muncho.test` | `Password123` |

## Project Folder Structure

```text
muncho/
  admin/
    activity.php
    dashboard.php
    discounts.php
    export.php
    finance.php
    login.php
    menu.php
    notifications.php
    orders.php
    order_view.php
    payments.php
    reports.php
    restaurants.php
    restaurant_view.php
    reviews.php
    sidebar.php
    settings.php
    support.php
    users.php
    user_view.php
  assets/
    css/
      style.css
    js/
      app.js
  config/
    config.php
  database/
    admin_portal_upgrade.sql
    customer_portal_upgrade.sql
    muncho_big_demo_seed.sql
    muncho.sql
    muncho_demo_update.sql
    seller_portal_upgrade.sql
  frontend/
    dashboard.html
    index.html
    login.html
    menu.html
    restaurants.html
    README.md
  includes/
    auth.php
    db.php
    footer.php
    functions.php
    header.php
    init.php
  seller/
    dashboard.php
    login.php
    menu.php
    orders.php
    register.php
    restaurant.php
    reviews.php
    sidebar.php
  storage/
    sessions/
  cart.php
  checkout.php
  contact.php
  dashboard.php
  index.php
  invoice.php
  login.php
  logout.php
  menu.php
  orders.php
  profile.php
  register.php
  restaurants.php
  review.php
  support_chat.php
  tracking.php
  README.md
```

## Database Schema

The full MySQL schema and seed data are in:

```text
database/muncho.sql
```

`muncho.sql` is the main correct file for a fresh database import. It includes the latest admin portal tables, seller portal tables, customer wishlist tables, item notes, delivery slots, login logs, platform settings, notifications, support chat, password reset, loyalty points, and seeded demo accounts.

If you already imported `muncho.sql` before the admin portal upgrade, import this small upgrade file once:

```text
database/admin_portal_upgrade.sql
```

If you already imported `muncho.sql` before the seller portal upgrade, import this small upgrade file once:

```text
database/seller_portal_upgrade.sql
```

If you already imported `muncho.sql` before the customer portal upgrade, import this small upgrade file once:

```text
database/customer_portal_upgrade.sql
```

If you want richer presentation data, import this file after `muncho.sql`:

```text
database/muncho_demo_update.sql
```

If you want a much larger dataset for checking the full level of the website, import this file after `muncho.sql` and the upgrade files:

```text
database/muncho_big_demo_seed.sql
```

It adds 20 extra customers, 16 extra restaurants, 96 menu items, 120 orders, reviews, promotions, favorites, notifications, seller support tickets, and seller operations data. All big demo customer/seller accounts use `password`.

It safely adds more restaurants, menu items, discounts, demo customers, orders, and reviews without dropping your database.

Main tables:

- users
- restaurants
- menu_items
- cart
- orders
- order_items
- reviews
- admins
- discounts
- addresses
- favorite_restaurants
- favorite_menu_items
- notifications
- support_messages
- password_resets
- platform_settings
- admin_login_logs
- restaurant_operations
- review_replies
- seller_support_tickets

## Where Are the HTML Files?

The project now includes standalone HTML frontend files in:

```text
frontend/
```

The fully functional app uses `.php` pages because PHP is the backend language and XAMPP serves PHP files directly. Those `.php` pages contain HTML5 markup, load CSS from `assets/css/style.css`, load JavaScript from `assets/js/app.js`, and connect to MySQL through `includes/db.php`.

For example:

- `index.php` is the functional homepage rendered as HTML by PHP.
- `restaurants.php` is the functional restaurant listing rendered as HTML by PHP.
- `menu.php` is the functional menu page rendered as HTML by PHP.
- `cart.php` and `checkout.php` are functional customer pages rendered as HTML by PHP.
- `frontend/index.html`, `frontend/restaurants.html`, and other files are static HTML frontend deliverables.

## XAMPP Setup

1. Install XAMPP and Visual Studio Code.
2. Copy the `muncho` folder into `C:\xampp\htdocs\muncho`.
3. Start Apache and MySQL from the XAMPP Control Panel.
4. Open `http://localhost/phpmyadmin`.
5. Click Import and select `database/muncho.sql`.
6. Optional for richer demo data: import `database/muncho_demo_update.sql` after `muncho.sql`.
7. If your database was created before the admin portal redesign, import `database/admin_portal_upgrade.sql` once instead of re-importing the full database.
8. If your database was created before the seller portal redesign, import `database/seller_portal_upgrade.sql` once.
9. If your database was created before the customer portal redesign, import `database/customer_portal_upgrade.sql` once.
10. Optional maximum demo data: import `database/muncho_big_demo_seed.sql`.
11. Open `config/config.php` and confirm:

```php
define('BASE_URL', '/muncho');
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'muncho_db');
define('DB_USER', 'root');
define('DB_PASS', '');
```

12. Visit `http://localhost/muncho`.

## Step-by-Step Deployment Guide

1. Place the project folder inside the Apache web root:

```text
C:\xampp\htdocs\muncho
```

2. Start XAMPP services:

- Apache
- MySQL

3. Import the SQL file:

- Go to `http://localhost/phpmyadmin`
- Open the Import tab
- Choose `database/muncho.sql`
- Click Go
- Import `database/muncho_demo_update.sql` if you want the expanded demo dataset.
- Import `database/admin_portal_upgrade.sql` only when updating an older existing database.
- Import `database/seller_portal_upgrade.sql` only when updating an older existing database.
- Import `database/customer_portal_upgrade.sql` only when updating an older existing database.
- Import `database/muncho_big_demo_seed.sql` if you want maximum demo data for dashboards and testing.

4. Configure database credentials in `config/config.php`.

5. Test all modules:

- Customer: `http://localhost/muncho/login.php`
- Seller: `http://localhost/muncho/seller/login.php`
- Admin: `http://localhost/muncho/admin/login.php`

6. For a new restaurant flow:

- Register at `seller/register.php`
- Login as admin
- Approve the restaurant in Admin > Restaurants
- Login with the restaurant account
- Add menu items

## FYP System Flow

Customer flow:

1. Customer registers or logs in.
2. Customer searches restaurants by name, location, cuisine, or category.
3. Customer opens a restaurant menu.
4. Customer saves favorite restaurants or favorite food items.
5. Customer adds food items to cart with quantity and customization notes.
6. Customer updates quantity, removes items, and applies an optional discount code.
7. Customer selects or saves a delivery address.
8. Customer chooses a delivery time slot and places an order using Cash on Delivery.
9. Customer tracks order status with ETA simulation and notifications.
10. Customer downloads or prints invoices from order history.
11. Customer reorders previous meals and reviews delivered orders.
12. Customer uses the dashboard for order history, favorite restaurants, favorite foods, profile, and saved addresses.

Restaurant/seller flow:

1. Restaurant registers from the seller module.
2. Admin approves or rejects the registration.
3. Approved restaurant logs in.
4. Seller views dashboard analytics for orders, revenue, ratings, menu count, weekly sales, monthly earnings, top foods, and customer growth.
5. Seller updates restaurant profile, logo, banner, delivery areas, address, hours, and contact details.
6. Seller adds, edits, deletes, prices, uploads, and marks menu items available/unavailable.
7. Seller pauses restaurant availability, sets holiday notes, and manages daily item stock.
8. Seller views incoming orders, accepts/rejects orders, and updates order status.
9. Seller views earnings, commissions, completed payments, pending payments, and exports reports.
10. Seller creates restaurant promotions and promo codes.
11. Seller views/replies to reviews, reports fake reviews, receives notifications, and contacts admin support.

Admin flow:

1. Admin logs into the admin dashboard.
2. Admin views SaaS-style analytics cards and charts for users, restaurants, orders, revenue, top restaurants, and most ordered foods.
3. Admin uses Daily Ops to run each business day: update order status, assign/reassign riders, collect COD payments, review payment mix, watch refunds, and check rider activity.
4. Admin uses Daily Closing Report to save day-wise sales, COD, payouts, refunds, expenses, cash movement, and platform profit snapshots.
5. Admin uses Business Settings to control commission, tax, default delivery charge, rider fee, refund window, COD policy, and support details.
6. Admin manages customers, views order history, edits profiles, blocks/reactivates accounts, and reviews saved addresses or complaints.
7. Admin approves, rejects, suspends, edits, and monitors restaurants.
8. Admin monitors all orders, opens order details, tracks timelines, updates status, and runs refund simulations.
9. Admin moderates menu listings, pricing, categories, and availability.
10. Admin creates discounts, tracks coupon usage, and manages active/inactive offers.
11. Admin tracks COD/payment status and uses Finance Analytics to filter revenue from date to date, view commission, tax, delivery fees, discounts, and restaurant payouts.
12. Admin exports reports as CSV, Excel, or print-to-PDF.
13. Admin sends platform notifications and manages settings, security logs, reviews, and support complaints.

## Security Features

- Passwords are stored using PHP `password_hash()`.
- Logins use `password_verify()`.
- Database queries use PDO prepared statements.
- Forms include CSRF token checks.
- Session IDs regenerate after login.
- Session cookies use HttpOnly and SameSite settings.
- Session files are stored in `storage/sessions` so CSRF-protected forms work reliably on XAMPP and the PHP built-in server.
- Input is escaped before display with `htmlspecialchars()`.

## Notes

- Restaurant and food images use online image URLs in the seed data. Replace them with local image paths if your demo computer has no internet.
- Payment is Cash on Delivery, as requested.
- The project intentionally avoids external packages so it can run directly on XAMPP.
# Muncho-food-ordering-site
