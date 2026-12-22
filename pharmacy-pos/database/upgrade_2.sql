-- For shops that installed before product images and transaction IDs were added.
-- Back up first (phpMyAdmin > Export), then import this file ONCE.
-- New installs don't need it: pharmacy_pos.sql already has these columns.
USE `pharmacy_pos`;

ALTER TABLE medicines ADD COLUMN image VARCHAR(80) NOT NULL DEFAULT '' AFTER unit;
ALTER TABLE sales ADD COLUMN txn_no VARCHAR(40) NULL UNIQUE AFTER id;
ALTER TABLE sale_returns ADD COLUMN refund_no VARCHAR(40) NULL UNIQUE AFTER id;

-- Gives past sales and refunds the same IDs txn_no() in includes/helpers.php would.
UPDATE sales SET txn_no = CONCAT('TXN-', DATE_FORMAT(created_at,'%Y%m%d'), '-', LPAD(id, GREATEST(6, CHAR_LENGTH(id)), '0'), '-',
  LPAD(98 - MOD(CAST(CONCAT(DATE_FORMAT(created_at,'%Y%m%d'), LPAD(id, GREATEST(6, CHAR_LENGTH(id)), '0'), '00') AS UNSIGNED), 97), 2, '0'));
UPDATE sale_returns SET refund_no = CONCAT('RFD-', DATE_FORMAT(created_at,'%Y%m%d'), '-', LPAD(id, GREATEST(6, CHAR_LENGTH(id)), '0'), '-',
  LPAD(98 - MOD(CAST(CONCAT(DATE_FORMAT(created_at,'%Y%m%d'), LPAD(id, GREATEST(6, CHAR_LENGTH(id)), '0'), '00') AS UNSIGNED), 97), 2, '0'));

INSERT INTO settings (name, value) VALUES ('tax_id', ''), ('logo', ''), ('return_policy', '');
