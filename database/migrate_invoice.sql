-- Run ONCE, after migrate_billing.sql. Back up first.
USE bioloop;
CREATE TABLE invoice (invoice_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, issued_at DATE NOT NULL, due_date DATE NULL);
CREATE TABLE invoice_line (delivery_id INT UNSIGNED PRIMARY KEY, invoice_id INT UNSIGNED NOT NULL,
  FOREIGN KEY (invoice_id) REFERENCES invoice(invoice_id),
  FOREIGN KEY (delivery_id) REFERENCES delivery_order(delivery_id));
INSERT INTO invoice SELECT statement_id, issued_at, due_date FROM billing_statement;
INSERT INTO invoice_line SELECT delivery_id, statement_id FROM billing_statement;
ALTER TABLE payment DROP FOREIGN KEY payment_ibfk_1;
ALTER TABLE payment CHANGE statement_id invoice_id INT UNSIGNED NOT NULL,
  ADD FOREIGN KEY (invoice_id) REFERENCES invoice(invoice_id);
DROP TABLE billing_statement;
-- View keeps the analytics queries working; paid_at is derived, not stored
CREATE VIEW billing_statement AS
SELECT v.invoice_id statement_id, l.delivery_id, v.issued_at, v.due_date,
 IF((SELECT COALESCE(SUM(amount),0) FROM payment WHERE invoice_id=v.invoice_id) >=
    (SELECT ROUND(SUM(i.liters*i.unit_price),2) FROM invoice_line x JOIN delivery_item i USING(delivery_id) WHERE x.invoice_id=v.invoice_id),
    (SELECT MAX(paid_on) FROM payment WHERE invoice_id=v.invoice_id), NULL) paid_at
FROM invoice v JOIN invoice_line l USING(invoice_id);
