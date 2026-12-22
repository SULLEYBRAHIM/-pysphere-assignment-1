-- Pharmacy POS: database structure plus the minimum rows needed to log in.
-- phpMyAdmin: Import tab > choose this file > Go.
-- On shared hosting where you cannot create databases, delete the next two
-- statements, select your own database first, then import.
CREATE DATABASE IF NOT EXISTS `pharmacy_pos` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `pharmacy_pos`;

SET NAMES utf8mb4;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  full_name VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','pharmacist','cashier') NOT NULL DEFAULT 'cashier',
  active TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_attempt (username, ip, attempted_at)
) ENGINE=InnoDB;

CREATE TABLE settings (
  name VARCHAR(50) PRIMARY KEY,
  value TEXT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE suppliers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  contact_person VARCHAR(100) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  email VARCHAR(150) NOT NULL DEFAULT '',
  address VARCHAR(255) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(40) NOT NULL DEFAULT '',
  email VARCHAR(150) NOT NULL DEFAULT '',
  date_of_birth DATE NULL,
  allergies VARCHAR(255) NOT NULL DEFAULT '',
  notes TEXT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_customer_phone (phone)
) ENGINE=InnoDB;

CREATE TABLE medicines (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  barcode VARCHAR(64) NULL UNIQUE,
  name VARCHAR(150) NOT NULL,
  generic_name VARCHAR(150) NOT NULL DEFAULT '',
  strength VARCHAR(50) NOT NULL DEFAULT '',
  form VARCHAR(50) NOT NULL DEFAULT '',
  unit VARCHAR(30) NOT NULL DEFAULT 'pack',
  image VARCHAR(80) NOT NULL DEFAULT '', -- file in uploads/, or blank for the drawn pack
  category_id INT UNSIGNED NULL,
  sell_price DECIMAL(12,2) NOT NULL,
  tax_rate DECIMAL(5,2) NOT NULL DEFAULT 0,
  reorder_level INT UNSIGNED NOT NULL DEFAULT 10,
  shelf VARCHAR(50) NOT NULL DEFAULT '',
  rx_required TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_med_name (name),
  KEY idx_med_generic (generic_name),
  FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB;

CREATE TABLE purchases (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  supplier_id INT UNSIGNED NOT NULL,
  invoice_no VARCHAR(60) NOT NULL DEFAULT '',
  purchase_date DATE NOT NULL,
  total DECIMAL(12,2) NOT NULL,
  amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0,
  notes VARCHAR(255) NOT NULL DEFAULT '',
  user_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_purchase_date (purchase_date),
  FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- Stock lives here, never on the medicine row. Each delivery line is a batch.
CREATE TABLE batches (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  medicine_id INT UNSIGNED NOT NULL,
  purchase_id INT UNSIGNED NULL,
  batch_no VARCHAR(60) NOT NULL,
  expiry_date DATE NOT NULL,
  unit_cost DECIMAL(12,2) NOT NULL,
  qty_received INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_batch_fefo (medicine_id, expiry_date, id),
  KEY idx_batch_expiry (expiry_date),
  FOREIGN KEY (medicine_id) REFERENCES medicines(id),
  FOREIGN KEY (purchase_id) REFERENCES purchases(id)
) ENGINE=InnoDB;

CREATE TABLE stock_movements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  medicine_id INT UNSIGNED NOT NULL,
  batch_id INT UNSIGNED NOT NULL,
  type ENUM('purchase','sale','return','adjustment','writeoff') NOT NULL,
  qty_change INT NOT NULL,
  reference VARCHAR(60) NOT NULL DEFAULT '',
  note VARCHAR(255) NOT NULL DEFAULT '',
  user_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_move_med (medicine_id, created_at),
  FOREIGN KEY (medicine_id) REFERENCES medicines(id),
  FOREIGN KEY (batch_id) REFERENCES batches(id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE shifts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  closed_at DATETIME NULL,
  opening_cash DECIMAL(12,2) NOT NULL DEFAULT 0,
  expected_cash DECIMAL(12,2) NULL,
  counted_cash DECIMAL(12,2) NULL,
  notes VARCHAR(255) NOT NULL DEFAULT '',
  KEY idx_shift_open (user_id, closed_at),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE sales (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  txn_no VARCHAR(40) NULL UNIQUE, -- TXN-date-number-check, set in the same transaction
  client_token CHAR(32) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  shift_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NULL,
  subtotal DECIMAL(12,2) NOT NULL,
  discount DECIMAL(12,2) NOT NULL DEFAULT 0,
  tax DECIMAL(12,2) NOT NULL DEFAULT 0,
  total DECIMAL(12,2) NOT NULL,
  tendered DECIMAL(12,2) NOT NULL,
  change_due DECIMAL(12,2) NOT NULL DEFAULT 0,
  rx_patient VARCHAR(150) NOT NULL DEFAULT '',
  rx_prescriber VARCHAR(150) NOT NULL DEFAULT '',
  rx_reference VARCHAR(100) NOT NULL DEFAULT '',
  rx_approved_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_sale_date (created_at),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (shift_id) REFERENCES shifts(id),
  FOREIGN KEY (customer_id) REFERENCES customers(id),
  FOREIGN KEY (rx_approved_by) REFERENCES users(id)
) ENGINE=InnoDB;

-- One row per batch used, so a cart line spanning two batches makes two rows.
CREATE TABLE sale_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sale_id INT UNSIGNED NOT NULL,
  medicine_id INT UNSIGNED NOT NULL,
  batch_id INT UNSIGNED NOT NULL,
  description VARCHAR(255) NOT NULL,
  qty INT UNSIGNED NOT NULL,
  returned_qty INT UNSIGNED NOT NULL DEFAULT 0,
  unit_price DECIMAL(12,2) NOT NULL,
  unit_cost DECIMAL(12,2) NOT NULL,
  tax_rate DECIMAL(5,2) NOT NULL,
  discount DECIMAL(12,2) NOT NULL,
  tax DECIMAL(12,2) NOT NULL,
  line_total DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (sale_id) REFERENCES sales(id),
  FOREIGN KEY (medicine_id) REFERENCES medicines(id),
  FOREIGN KEY (batch_id) REFERENCES batches(id)
) ENGINE=InnoDB;

-- Cash is stored net of change, so SUM(amount) always equals the sale total.
CREATE TABLE sale_payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sale_id INT UNSIGNED NOT NULL,
  method ENUM('cash','card','mobile') NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (sale_id) REFERENCES sales(id)
) ENGINE=InnoDB;

CREATE TABLE sale_returns (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  refund_no VARCHAR(40) NULL UNIQUE,
  sale_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  shift_id INT UNSIGNED NOT NULL,
  method ENUM('cash','card','mobile') NOT NULL,
  reason VARCHAR(255) NOT NULL,
  tax DECIMAL(12,2) NOT NULL,
  total DECIMAL(12,2) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_return_date (created_at),
  FOREIGN KEY (sale_id) REFERENCES sales(id),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (shift_id) REFERENCES shifts(id)
) ENGINE=InnoDB;

CREATE TABLE sale_return_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  return_id INT UNSIGNED NOT NULL,
  sale_item_id INT UNSIGNED NOT NULL,
  qty INT UNSIGNED NOT NULL,
  tax DECIMAL(12,2) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  restocked TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (return_id) REFERENCES sale_returns(id),
  FOREIGN KEY (sale_item_id) REFERENCES sale_items(id)
) ENGINE=InnoDB;

CREATE TABLE held_sales (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  label VARCHAR(100) NOT NULL,
  cart TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  details VARCHAR(500) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_date (created_at),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

INSERT INTO settings (name, value) VALUES
('store_name', 'My Pharmacy'),
('store_address', ''),
('store_phone', ''),
('license_no', ''),
('tax_id', ''),
('logo', ''),
('return_policy', ''),
('currency', '$'),
('receipt_footer', 'Keep all medicines out of reach of children.'),
('expiry_warning_days', '90'),
('max_cashier_discount', '10'),
('rx_requires_pharmacist', '1');

-- Login admin / admin123. The app forces a new password on first login.
INSERT INTO users (username, full_name, password_hash, role, must_change_password) VALUES
('admin', 'Administrator', '$2y$10$ITHH/m5DI1RcHiciahzbjejG4R2AfV0reQnMbVMhfbT65gLoSly7y', 'admin', 1);

INSERT INTO categories (name) VALUES
('Analgesics'),('Antibiotics'),('Antihistamines'),('Cardiovascular'),('Cough and cold'),
('Diabetes'),('Gastrointestinal'),('Vitamins and supplements'),('Skin care'),('First aid'),('Personal care');
