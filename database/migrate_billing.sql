-- Import AFTER migrate_analytics.sql (needs MariaDB, e.g. XAMPP)
USE bioloop;
ALTER TABLE billing_statement ADD COLUMN IF NOT EXISTS due_date DATE NULL;
ALTER TABLE expense ADD COLUMN IF NOT EXISTS description VARCHAR(150) NULL;
CREATE TABLE IF NOT EXISTS payment (
  payment_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  statement_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL CHECK (amount > 0),
  paid_on DATE NOT NULL,
  method ENUM('cash','bank','gcash','check') NOT NULL,
  FOREIGN KEY (statement_id) REFERENCES billing_statement(statement_id));
INSERT IGNORE INTO product (product_name, price_per_liter) VALUES ('B5',99.50),('B10',99.00),('B20',98.00),('B100',75.00);
INSERT IGNORE INTO expense_category (category_name) VALUES ('Equipment'),('Labor'),('Transportation'),('Utilities'),('Materials');
