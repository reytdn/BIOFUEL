-- Analytics: Sales & Revenue tables (3NF). Import once into `bioloop`.
USE bioloop;
CREATE TABLE IF NOT EXISTS product (
  product_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_name VARCHAR(40) NOT NULL UNIQUE,
  price_per_liter DECIMAL(10,2) NOT NULL);
-- Associative entity: a delivery has many products; a product is in many deliveries.
CREATE TABLE IF NOT EXISTS delivery_item (
  delivery_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  liters DECIMAL(10,2) NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL, -- price agreed at sale time
  PRIMARY KEY (delivery_id, product_id),
  FOREIGN KEY (delivery_id) REFERENCES delivery_order(delivery_id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES product(product_id));
CREATE TABLE IF NOT EXISTS billing_statement (
  statement_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  delivery_id INT UNSIGNED NOT NULL UNIQUE,
  issued_at DATE NOT NULL, paid_at DATE NULL,
  FOREIGN KEY (delivery_id) REFERENCES delivery_order(delivery_id) ON DELETE CASCADE);
CREATE TABLE IF NOT EXISTS expense_category (
  category_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_name VARCHAR(40) NOT NULL UNIQUE);
CREATE TABLE IF NOT EXISTS expense (
  expense_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL, spent_on DATE NOT NULL,
  INDEX (spent_on),
  FOREIGN KEY (category_id) REFERENCES expense_category(category_id));

-- SAMPLE DATA (made-up prices): delete this part for real records only.
INSERT IGNORE INTO product VALUES (1,'Blend B100',65.00);
INSERT IGNORE INTO delivery_item
  SELECT delivery_id, 1, SUM(liters), 65.00 FROM delivery_batch GROUP BY delivery_id;
INSERT IGNORE INTO billing_statement (delivery_id, issued_at)
  SELECT delivery_id, DATE(created_at) FROM delivery_order;
INSERT IGNORE INTO expense_category VALUES (1,'Reagents');
INSERT INTO expense (category_id, amount, spent_on)
  SELECT 1, 1500, CURDATE() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM expense);
