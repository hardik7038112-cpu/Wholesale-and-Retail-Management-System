-- WRMS database: tables + some sample data
-- there is exactly ONE wholesaler (hardikshrestha10@gmail.com); everyone else registers as a retailer
-- and can only log in after the wholesaler approves the account.
-- every demo account uses the password  demo123

SET NAMES utf8mb4;
USE wrms;

CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(150) NOT NULL,
  email         VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('wholesaler','retailer') NOT NULL,
  phone         VARCHAR(30) NULL,
  location      VARCHAR(190) NULL,
  business_cat  VARCHAR(100) NULL,
  status        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE categories (
  id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug  VARCHAR(50) NOT NULL UNIQUE,
  label VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE products (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  wholesaler_id INT UNSIGNED NOT NULL,
  category_id   INT UNSIGNED NOT NULL,
  name          VARCHAR(190) NOT NULL,
  price         DECIMAL(12,2) NOT NULL,                  -- original (list) price
  discount      DECIMAL(5,2) NOT NULL DEFAULT 0,         -- discount in percent (0 - 100)
  stock         INT NOT NULL DEFAULT 0,
  icon          VARCHAR(16) NOT NULL DEFAULT '📦',
  image         VARCHAR(255) NULL,   -- path of the uploaded photo, NULL = show the icon instead
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (wholesaler_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB;

CREATE TABLE orders (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  retailer_id   INT UNSIGNED NOT NULL,
  wholesaler_id INT UNSIGNED NOT NULL,
  total         DECIMAL(12,2) NOT NULL,
  status        ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (retailer_id) REFERENCES users(id),
  FOREIGN KEY (wholesaler_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- name and price are copied here so old orders and invoices don't change when a product
-- is edited or deleted later. product_id becomes NULL if the product is deleted, the order
-- line (name, price, qty) and its invoice stay exactly as they were.
CREATE TABLE order_items (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id      INT UNSIGNED NOT NULL,
  product_id    INT UNSIGNED NULL,
  name          VARCHAR(190) NOT NULL,
  price         DECIMAL(12,2) NOT NULL,                  -- price per unit actually charged (after discount)
  original_price DECIMAL(12,2) NULL,                     -- list price per unit before discount
  discount      DECIMAL(5,2) NOT NULL DEFAULT 0,         -- discount percent that applied
  qty           INT UNSIGNED NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_order_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE invoices (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id   INT UNSIGNED NOT NULL UNIQUE,
  invoice_no VARCHAR(30) NOT NULL UNIQUE,
  total      DECIMAL(12,2) NOT NULL,
  issued_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE wishlist (
  user_id    INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id, product_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE recently_viewed (
  user_id    INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  viewed_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, product_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- sample data ----------
INSERT INTO users (id, name, email, password_hash, role, location, business_cat, status) VALUES
 (1, 'Himalayan Grocers Pvt Ltd', 'hardikshrestha10@gmail.com', '$2y$10$fwmPPO/7ABCloMkD3qwN8.owCnvFD5G0G9j.jwb6xO5Vrrj9DhfQ.', 'wholesaler', 'Kathmandu', 'Grocery & Food', 'approved'),
 (2, 'Sunrise Mini Mart', 'retailer@demo.com', '$2y$10$fwmPPO/7ABCloMkD3qwN8.owCnvFD5G0G9j.jwb6xO5Vrrj9DhfQ.', 'retailer', 'Baneshwor, Kathmandu', NULL, 'approved'),
 (5, 'City Corner Store', 'city@demo.com', '$2y$10$fwmPPO/7ABCloMkD3qwN8.owCnvFD5G0G9j.jwb6xO5Vrrj9DhfQ.', 'retailer', 'Lalitpur', NULL, 'approved'),
 (6, 'New Age Retail', 'newage@demo.com', '$2y$10$fwmPPO/7ABCloMkD3qwN8.owCnvFD5G0G9j.jwb6xO5Vrrj9DhfQ.', 'retailer', 'Bhaktapur', NULL, 'pending');

INSERT INTO categories (id, slug, label) VALUES
 (1, 'grocery', 'Grocery'),
 (2, 'electronics', 'Electronics'),
 (3, 'clothing', 'Clothing'),
 (4, 'hardware', 'Hardware'),
 (5, 'stationery', 'Stationery');

INSERT INTO products (id, wholesaler_id, category_id, name, price, stock, icon) VALUES
 (1, 1, 1, 'Basmati Rice (25kg)', 3200, 48, '🌾'),
 (2, 1, 1, 'Sunflower Cooking Oil (5L)', 1450, 6, '🛢️'),
 (3, 1, 1, 'Instant Noodles (Carton)', 980, 120, '🍜'),
 (4, 1, 2, 'LED Bulb 9W (Pack of 10)', 1650, 32, '💡'),
 (5, 1, 2, 'Bluetooth Speaker', 2800, 4, '🔊'),
 (6, 1, 2, 'Extension Board 6-Socket', 650, 60, '🔌'),
 (7, 1, 3, 'Cotton T-Shirt (Pack of 12)', 4200, 25, '👕'),
 (8, 1, 3, 'Denim Jeans (Pack of 6)', 6900, 3, '👖'),
 (9, 1, 3, 'Woolen Shawl', 1200, 40, '🧣'),
 (10, 1, 4, 'Steel Hammer Set', 1350, 18, '🔨'),
 (11, 1, 4, 'PVC Pipe (10ft, Pack of 5)', 2100, 0, '🔧'),
 (12, 1, 4, 'Padlock Set (Pack of 4)', 890, 55, '🔒'),
 (13, 1, 5, 'A4 Paper Ream (Box of 5)', 2450, 70, '📄'),
 (14, 1, 5, 'Ballpoint Pens (Box of 50)', 750, 8, '🖊️'),
 (15, 1, 5, 'Notebook Set (Pack of 20)', 1600, 33, '📓'),
 (16, 1, 1, 'Basmati Rice (10kg)', 1400, 65, '🌾');

-- sample discounts (percent)
UPDATE products SET discount = 10 WHERE id IN (1, 4);
UPDATE products SET discount = 15 WHERE id = 7;
UPDATE products SET discount = 5  WHERE id IN (3, 13);
