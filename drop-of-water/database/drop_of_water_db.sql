-- =====================================================================
-- DROP OF WATER - Daily Susu Savings Management System
-- "Every Drop Counts, Every Saving Matters."
--
-- Installation file: creates the database, every table, the integrity
-- triggers and the reference data (roles, permissions, payment methods,
-- templates, settings). It contains NO user accounts: the first Super
-- Administrator is created through the browser at /setup.
--
-- Works on MariaDB 10.4+ (XAMPP) and MySQL 8.0+.
-- Import with phpMyAdmin > Import, or:  mysql -u root < drop_of_water_db.sql
-- WARNING: it creates tables only if they do not exist; it never drops data.
-- =====================================================================
CREATE DATABASE IF NOT EXISTS `drop_of_water_db`
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `drop_of_water_db`;

-- @@SCHEMA-START  (the installer and the test-suite read from this marker on)
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------ access control ------------------------------
CREATE TABLE IF NOT EXISTS `roles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(40) NOT NULL,
  `name` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(60) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `module` VARCHAR(40) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_permissions_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id` INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`, `permission_id`),
  KEY `ix_rp_permission` (`permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` INT UNSIGNED NOT NULL,
  `username` VARCHAR(60) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(20) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `status` ENUM('active','disabled') NOT NULL DEFAULT 'active',
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `session_version` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Raised on password change/disable to end every open session',
  `last_login_at` DATETIME DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `ix_users_role` (`role_id`, `status`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`),
  CONSTRAINT `fk_users_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `token_hash` CHAR(64) NOT NULL COMMENT 'SHA-256 of the e-mailed token',
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reset_token` (`token_hash`),
  KEY `ix_reset_user` (`user_id`),
  CONSTRAINT `fk_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `identifier` VARCHAR(150) NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL,
  `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
  `successful` TINYINT(1) NOT NULL DEFAULT 0,
  `attempted_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_attempts_identifier` (`identifier`, `attempted_at`),
  KEY `ix_attempts_ip` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------ members and plans ------------------------------
CREATE TABLE IF NOT EXISTS `members` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_no` VARCHAR(20) NOT NULL COMMENT 'Permanent, e.g. DOW-2026-0001',
  `user_id` INT UNSIGNED DEFAULT NULL COMMENT 'Portal login, when one exists',
  `full_name` VARCHAR(120) NOT NULL,
  `photo` VARCHAR(100) DEFAULT NULL,
  `gender` ENUM('Male','Female') NOT NULL,
  `date_of_birth` DATE NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `address` VARCHAR(255) NOT NULL,
  `occupation` VARCHAR(100) NOT NULL DEFAULT '',
  `next_of_kin` VARCHAR(120) NOT NULL,
  `next_of_kin_contact` VARCHAR(20) NOT NULL,
  `registration_date` DATE NOT NULL,
  `collector_id` INT UNSIGNED DEFAULT NULL,
  `status` ENUM('Active','Suspended','Closed','Archived') NOT NULL DEFAULT 'Active',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_members_no` (`member_no`),
  UNIQUE KEY `uq_members_user` (`user_id`),
  UNIQUE KEY `uq_members_phone` (`phone`),
  KEY `ix_members_name` (`full_name`),
  KEY `ix_members_status` (`status`),
  KEY `ix_members_collector` (`collector_id`, `status`),
  KEY `ix_members_registration` (`registration_date`),
  CONSTRAINT `fk_members_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_members_collector` FOREIGN KEY (`collector_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_members_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- When a member was active: days outside active periods never become overdue.
CREATE TABLE IF NOT EXISTS `member_status_history` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_id` INT UNSIGNED NOT NULL,
  `status` ENUM('Active','Suspended','Closed','Archived') NOT NULL,
  `effective_from` DATE NOT NULL,
  `reason` VARCHAR(255) NOT NULL DEFAULT '',
  `changed_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_msh_member` (`member_id`, `effective_from`),
  CONSTRAINT `fk_msh_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_msh_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Running totals. Written only inside the same DB transaction as the ledger row.
CREATE TABLE IF NOT EXISTS `member_accounts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_id` INT UNSIGNED NOT NULL,
  `total_deposits` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `total_withdrawals` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `total_charges` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `balance` DECIMAL(14,2) NOT NULL DEFAULT 0.00 COMMENT 'deposits - withdrawals - charges',
  `unapplied_credit` DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Part-day money waiting for the next payment',
  `start_mode` ENUM('fixed','first_payment') NOT NULL DEFAULT 'fixed',
  `contribution_start_date` DATE DEFAULT NULL,
  `covered_until` DATE DEFAULT NULL COMMENT 'Contribution expiry date',
  `next_payment_date` DATE DEFAULT NULL COMMENT 'Oldest unpaid contribution day',
  `last_payment_at` DATETIME DEFAULT NULL,
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_accounts_member` (`member_id`),
  KEY `ix_accounts_covered` (`covered_until`),
  KEY `ix_accounts_next` (`next_payment_date`),
  CONSTRAINT `ck_accounts_balance` CHECK (`balance` >= 0),
  CONSTRAINT `ck_accounts_credit` CHECK (`unapplied_credit` >= 0),
  CONSTRAINT `fk_accounts_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `contribution_plans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('active','archived') NOT NULL DEFAULT 'active',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_plans_name` (`name`),
  CONSTRAINT `fk_plans_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every daily amount a plan has ever had. Rows are superseded, never edited.
CREATE TABLE IF NOT EXISTS `contribution_rates` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `plan_id` INT UNSIGNED NOT NULL,
  `daily_amount` DECIMAL(10,2) NOT NULL,
  `effective_from` DATE NOT NULL,
  `superseded_at` DATETIME DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_rates_plan` (`plan_id`, `effective_from`),
  CONSTRAINT `ck_rates_amount` CHECK (`daily_amount` > 0),
  CONSTRAINT `fk_rates_plan` FOREIGN KEY (`plan_id`) REFERENCES `contribution_plans` (`id`),
  CONSTRAINT `fk_rates_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The daily rate each member owed on any date (plan-driven or individual).
CREATE TABLE IF NOT EXISTS `member_plan_history` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_id` INT UNSIGNED NOT NULL,
  `plan_id` INT UNSIGNED DEFAULT NULL COMMENT 'NULL = individual amount',
  `daily_amount` DECIMAL(10,2) NOT NULL,
  `effective_from` DATE NOT NULL,
  `superseded_at` DATETIME DEFAULT NULL,
  `reason` VARCHAR(255) NOT NULL DEFAULT '',
  `changed_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_mph_member` (`member_id`, `effective_from`),
  KEY `ix_mph_plan` (`plan_id`),
  CONSTRAINT `ck_mph_amount` CHECK (`daily_amount` > 0),
  CONSTRAINT `fk_mph_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_mph_plan` FOREIGN KEY (`plan_id`) REFERENCES `contribution_plans` (`id`),
  CONSTRAINT `fk_mph_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Which weekdays count, from which date. Versioned so a change never rewrites the past.
CREATE TABLE IF NOT EXISTS `contribution_policies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `effective_from` DATE NOT NULL,
  `working_days` VARCHAR(20) NOT NULL DEFAULT '1,2,3,4,5,6,7' COMMENT 'ISO weekdays, 1 = Monday',
  `count_holidays` TINYINT(1) NOT NULL DEFAULT 1,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_policies_from` (`effective_from`),
  CONSTRAINT `fk_policies_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `public_holidays` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `holiday_date` DATE NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_holiday_date` (`holiday_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------ money ------------------------------
CREATE TABLE IF NOT EXISTS `payment_methods` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(30) NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `is_cash` TINYINT(1) NOT NULL DEFAULT 0,
  `needs_reference` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('active','disabled') NOT NULL DEFAULT 'active',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_methods_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The ledger. One row per movement; rows are never deleted (see trigger below).
CREATE TABLE IF NOT EXISTS `transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference` VARCHAR(30) NOT NULL,
  `type` ENUM('contribution','withdrawal','charge','reversal') NOT NULL,
  `member_id` INT UNSIGNED NOT NULL,
  `member_no` VARCHAR(20) NOT NULL COMMENT 'Snapshot at posting time',
  `member_name` VARCHAR(120) NOT NULL COMMENT 'Snapshot at posting time',
  `amount` DECIMAL(12,2) NOT NULL,
  `daily_rate` DECIMAL(10,2) DEFAULT NULL,
  `days_covered` INT UNSIGNED DEFAULT NULL,
  `previous_expiry` DATE DEFAULT NULL,
  `new_expiry` DATE DEFAULT NULL,
  `next_payment_date` DATE DEFAULT NULL,
  `remaining_credit` DECIMAL(12,2) DEFAULT NULL,
  `payment_method_id` INT UNSIGNED DEFAULT NULL,
  `external_reference` VARCHAR(80) DEFAULT NULL COMMENT 'MoMo / bank reference',
  `transaction_date` DATETIME NOT NULL,
  `status` ENUM('pending','approved','rejected','reversed') NOT NULL DEFAULT 'approved',
  `recorded_by` INT UNSIGNED NOT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `reversal_of` BIGINT UNSIGNED DEFAULT NULL COMMENT 'Set on reversal rows',
  `review_note` VARCHAR(255) DEFAULT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `idempotency_key` VARCHAR(64) NOT NULL COMMENT 'One per submitted form: stops double posting',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tx_reference` (`reference`),
  UNIQUE KEY `uq_tx_idempotency` (`idempotency_key`),
  UNIQUE KEY `uq_tx_reversal` (`reversal_of`),
  KEY `ix_tx_member` (`member_id`, `transaction_date`),
  KEY `ix_tx_type` (`type`, `status`, `transaction_date`),
  KEY `ix_tx_recorder` (`recorded_by`, `transaction_date`),
  KEY `ix_tx_external` (`payment_method_id`, `external_reference`),
  CONSTRAINT `ck_tx_amount` CHECK (`amount` > 0),
  CONSTRAINT `fk_tx_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_tx_method` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`),
  CONSTRAINT `fk_tx_recorder` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_tx_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_tx_reversal` FOREIGN KEY (`reversal_of`) REFERENCES `transactions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `contributions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transaction_id` BIGINT UNSIGNED NOT NULL,
  `member_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `period_type` ENUM('days','weeks','months','until','amount','arrears') NOT NULL DEFAULT 'amount',
  `period_quantity` INT UNSIGNED DEFAULT NULL,
  `credit_before` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `credit_after` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `days_covered` INT UNSIGNED NOT NULL DEFAULT 0,
  `coverage_start` DATE DEFAULT NULL,
  `coverage_end` DATE DEFAULT NULL,
  `status` ENUM('pending','confirmed','rejected','reversed') NOT NULL DEFAULT 'pending',
  `applied_order` INT UNSIGNED DEFAULT NULL COMMENT 'Order in which the member''s payments were applied',
  `applied_at` DATETIME DEFAULT NULL,
  `reallocated_at` DATETIME DEFAULT NULL COMMENT 'Set when an earlier reversal moved these days',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_contrib_tx` (`transaction_id`),
  UNIQUE KEY `uq_contrib_order` (`member_id`, `applied_order`),
  KEY `ix_contrib_member` (`member_id`, `status`),
  CONSTRAINT `fk_contrib_tx` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`),
  CONSTRAINT `fk_contrib_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per member per day. The unique key makes paying a day twice impossible.
CREATE TABLE IF NOT EXISTS `daily_contribution_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_id` INT UNSIGNED NOT NULL,
  `contribution_date` DATE NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL COMMENT 'Rate that applied to this day',
  `status` ENUM('paid','unpaid') NOT NULL DEFAULT 'paid',
  `contribution_id` BIGINT UNSIGNED DEFAULT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_daily_member_date` (`member_id`, `contribution_date`),
  KEY `ix_daily_date` (`contribution_date`, `status`),
  KEY `ix_daily_contribution` (`contribution_id`),
  CONSTRAINT `fk_daily_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_daily_contribution` FOREIGN KEY (`contribution_id`) REFERENCES `contributions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Which payment paid for which day, including allocations later undone.
CREATE TABLE IF NOT EXISTS `contribution_allocations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `contribution_id` BIGINT UNSIGNED NOT NULL,
  `member_id` INT UNSIGNED NOT NULL,
  `contribution_date` DATE NOT NULL,
  `amount` DECIMAL(10,2) NOT NULL,
  `status` ENUM('active','reversed','reallocated') NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `closed_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_alloc_contribution` (`contribution_id`, `status`),
  KEY `ix_alloc_member_date` (`member_id`, `contribution_date`),
  CONSTRAINT `fk_alloc_contribution` FOREIGN KEY (`contribution_id`) REFERENCES `contributions` (`id`),
  CONSTRAINT `fk_alloc_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `contribution_credits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_id` INT UNSIGNED NOT NULL,
  `contribution_id` BIGINT UNSIGNED DEFAULT NULL,
  `entry` ENUM('carried_forward','applied','adjusted') NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL COMMENT 'Signed change',
  `balance_after` DECIMAL(12,2) NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_credits_member` (`member_id`, `id`),
  CONSTRAINT `fk_credits_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_credits_contribution` FOREIGN KEY (`contribution_id`) REFERENCES `contributions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `withdrawal_requests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_no` VARCHAR(30) NOT NULL,
  `member_id` INT UNSIGNED NOT NULL,
  `request_type` ENUM('partial','full') NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL COMMENT 'Gross amount leaving the savings balance',
  `reason` VARCHAR(255) NOT NULL DEFAULT '',
  `payment_method_id` INT UNSIGNED NOT NULL,
  `payout_details` VARCHAR(150) NOT NULL DEFAULT '',
  `status` ENUM('pending','approved','rejected','cancelled','completed') NOT NULL DEFAULT 'pending',
  `requested_by` INT UNSIGNED NOT NULL,
  `requested_at` DATETIME NOT NULL,
  `reviewed_by` INT UNSIGNED DEFAULT NULL,
  `reviewed_at` DATETIME DEFAULT NULL,
  `review_note` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_request_no` (`request_no`),
  KEY `ix_requests_member` (`member_id`, `status`),
  KEY `ix_requests_status` (`status`, `requested_at`),
  CONSTRAINT `ck_requests_amount` CHECK (`amount` > 0),
  CONSTRAINT `fk_requests_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_requests_method` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`),
  CONSTRAINT `fk_requests_requester` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_requests_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `withdrawals` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_id` INT UNSIGNED NOT NULL,
  `transaction_id` BIGINT UNSIGNED NOT NULL,
  `charge_transaction_id` BIGINT UNSIGNED DEFAULT NULL,
  `member_id` INT UNSIGNED NOT NULL,
  `gross_amount` DECIMAL(12,2) NOT NULL,
  `charge_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `net_amount` DECIMAL(12,2) NOT NULL COMMENT 'Paid into the member''s hand',
  `status` ENUM('completed','reversed') NOT NULL DEFAULT 'completed',
  `processed_by` INT UNSIGNED NOT NULL,
  `completed_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_withdrawals_request` (`request_id`),
  UNIQUE KEY `uq_withdrawals_tx` (`transaction_id`),
  KEY `ix_withdrawals_member` (`member_id`, `completed_at`),
  CONSTRAINT `fk_withdrawals_request` FOREIGN KEY (`request_id`) REFERENCES `withdrawal_requests` (`id`),
  CONSTRAINT `fk_withdrawals_tx` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`),
  CONSTRAINT `fk_withdrawals_charge` FOREIGN KEY (`charge_transaction_id`) REFERENCES `transactions` (`id`),
  CONSTRAINT `fk_withdrawals_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_withdrawals_user` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `receipts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `receipt_no` VARCHAR(30) NOT NULL,
  `transaction_id` BIGINT UNSIGNED NOT NULL,
  `member_id` INT UNSIGNED NOT NULL,
  `verify_token` CHAR(32) NOT NULL COMMENT 'Unguessable; encoded in the QR code',
  `snapshot` TEXT NOT NULL COMMENT 'JSON of what was printed, frozen at issue',
  `issued_by` INT UNSIGNED NOT NULL,
  `issued_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_receipts_no` (`receipt_no`),
  UNIQUE KEY `uq_receipts_tx` (`transaction_id`),
  UNIQUE KEY `uq_receipts_token` (`verify_token`),
  KEY `ix_receipts_member` (`member_id`),
  CONSTRAINT `fk_receipts_tx` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`),
  CONSTRAINT `fk_receipts_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_receipts_user` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cash counted at the end of a collector's day against what the ledger expects.
CREATE TABLE IF NOT EXISTS `cash_reconciliations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL COMMENT 'Who held the cash',
  `recon_date` DATE NOT NULL,
  `expected_amount` DECIMAL(14,2) NOT NULL,
  `counted_amount` DECIMAL(14,2) NOT NULL,
  `notes` VARCHAR(255) NOT NULL DEFAULT '',
  `recorded_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_recon_day` (`user_id`, `recon_date`),
  CONSTRAINT `fk_recon_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_recon_recorder` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Gap-free numbering (member IDs, receipts, references), locked per series.
CREATE TABLE IF NOT EXISTS `sequences` (
  `name` VARCHAR(40) NOT NULL,
  `value` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------ messaging ------------------------------
CREATE TABLE IF NOT EXISTS `notification_templates` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_key` VARCHAR(50) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `subject` VARCHAR(150) NOT NULL,
  `body` TEXT NOT NULL,
  `channels` VARCHAR(60) NOT NULL DEFAULT 'in_app,sms,whatsapp,email',
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_templates_event` (`event_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `member_id` INT UNSIGNED DEFAULT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL COMMENT 'Set for staff alerts',
  `event_key` VARCHAR(50) NOT NULL,
  `channel` ENUM('in_app','sms','whatsapp','email') NOT NULL,
  `recipient` VARCHAR(150) NOT NULL DEFAULT '',
  `subject` VARCHAR(150) NOT NULL,
  `body` TEXT NOT NULL,
  `link` VARCHAR(150) DEFAULT NULL,
  `status` ENUM('pending','sending','sent','failed') NOT NULL DEFAULT 'pending',
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `last_error` VARCHAR(255) DEFAULT NULL,
  `dedupe_key` VARCHAR(120) NOT NULL COMMENT 'Unique: the same reminder cannot be queued twice',
  `created_at` DATETIME NOT NULL,
  `sent_at` DATETIME DEFAULT NULL,
  `read_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notifications_dedupe` (`dedupe_key`),
  KEY `ix_notifications_member` (`member_id`, `channel`, `read_at`),
  KEY `ix_notifications_user` (`user_id`, `channel`, `read_at`),
  KEY `ix_notifications_queue` (`status`, `channel`),
  CONSTRAINT `fk_notifications_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------ system ------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(60) NOT NULL,
  `entity_type` VARCHAR(40) NOT NULL DEFAULT '',
  `entity_id` BIGINT UNSIGNED DEFAULT NULL,
  `description` VARCHAR(500) NOT NULL,
  `old_values` TEXT DEFAULT NULL,
  `new_values` TEXT DEFAULT NULL,
  `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
  `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_audit_user` (`user_id`, `created_at`),
  KEY `ix_audit_action` (`action`, `created_at`),
  KEY `ix_audit_entity` (`entity_type`, `entity_id`),
  KEY `ix_audit_created` (`created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key` VARCHAR(60) NOT NULL,
  `setting_value` TEXT NOT NULL,
  `is_secret` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Encrypted with storage/app.key',
  `updated_by` INT UNSIGNED DEFAULT NULL,
  `updated_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`setting_key`),
  CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `system_backups` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `filename` VARCHAR(120) NOT NULL,
  `size_bytes` BIGINT UNSIGNED NOT NULL,
  `kind` ENUM('manual','automatic','safety') NOT NULL DEFAULT 'manual',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_backups_file` (`filename`),
  CONSTRAINT `fk_backups_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------ reference data ------------------------------
INSERT IGNORE INTO `roles` (`id`, `slug`, `name`, `description`) VALUES
  (1, 'super_admin', 'Super Administrator', 'Full access to every module'),
  (2, 'administrator', 'Administrator', 'Day-to-day management; access set on the Roles page'),
  (3, 'collector', 'Contribution Collector', 'Registers members and records contributions'),
  (4, 'member', 'Member', 'Personal savings portal');

INSERT IGNORE INTO `permissions` (`id`, `slug`, `name`, `module`) VALUES
  (1,  'dashboard.view',        'View the staff dashboard', 'Dashboard'),
  (2,  'members.view',          'View assigned members', 'Members'),
  (3,  'members.view_all',      'View every member, not only assigned ones', 'Members'),
  (4,  'members.create',        'Register members', 'Members'),
  (5,  'members.edit',          'Edit member details', 'Members'),
  (6,  'members.status',        'Suspend, close, reactivate and archive', 'Members'),
  (7,  'members.plan',          'Change a member''s plan or daily amount', 'Members'),
  (8,  'members.portal',        'Create and reset member logins', 'Members'),
  (9,  'contributions.create',  'Record contributions', 'Contributions'),
  (10, 'contributions.backdate','Record a payment under an earlier date', 'Contributions'),
  (11, 'transactions.view',     'View transactions and receipts', 'Transactions'),
  (12, 'transactions.approve',  'Approve or reject pending transactions', 'Transactions'),
  (13, 'transactions.reverse',  'Reverse approved transactions', 'Transactions'),
  (14, 'charges.create',        'Apply an authorized charge', 'Transactions'),
  (15, 'withdrawals.view',      'View withdrawal requests', 'Withdrawals'),
  (16, 'withdrawals.create',    'Submit a request for a member', 'Withdrawals'),
  (17, 'withdrawals.approve',   'Approve, reject and pay out withdrawals', 'Withdrawals'),
  (18, 'plans.manage',          'Manage plans and daily amounts', 'Administration'),
  (19, 'reports.view',          'View and export reports', 'Reports'),
  (20, 'reconciliation.manage', 'Record cash reconciliations', 'Reports'),
  (21, 'notifications.manage',  'Reminders, templates and message log', 'Administration'),
  (22, 'users.manage',          'Manage staff accounts and roles', 'Administration'),
  (23, 'settings.manage',       'Change system settings', 'Administration'),
  (24, 'backups.manage',        'Back up and restore the database', 'Administration'),
  (25, 'audit.view',            'View the audit trail', 'Administration');

-- Super admin holds everything (also enforced in code).
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
  SELECT 1, `id` FROM `permissions`;
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`) VALUES
  (2,1),(2,2),(2,3),(2,4),(2,5),(2,6),(2,7),(2,8),(2,9),(2,10),(2,11),(2,12),(2,15),(2,16),(2,17),(2,19),(2,20),(2,21),
  (3,1),(3,2),(3,4),(3,9),(3,11);

INSERT IGNORE INTO `payment_methods` (`id`, `slug`, `name`, `is_cash`, `needs_reference`) VALUES
  (1, 'cash', 'Cash', 1, 0),
  (2, 'momo', 'Mobile Money', 0, 1),
  (3, 'bank_transfer', 'Bank transfer', 0, 1),
  (4, 'bank_deposit', 'Bank deposit', 0, 1);

INSERT IGNORE INTO `contribution_plans` (`id`, `name`, `description`, `is_default`, `created_at`) VALUES
  (1, 'Standard', 'Default daily susu contribution', 1, '2026-01-01 00:00:00');
INSERT IGNORE INTO `contribution_rates` (`id`, `plan_id`, `daily_amount`, `effective_from`, `created_at`) VALUES
  (1, 1, 10.00, '2000-01-01', '2026-01-01 00:00:00');
INSERT IGNORE INTO `contribution_policies` (`id`, `effective_from`, `working_days`, `count_holidays`, `created_at`) VALUES
  (1, '2000-01-01', '1,2,3,4,5,6,7', 1, '2026-01-01 00:00:00');

INSERT IGNORE INTO `notification_templates` (`event_key`, `name`, `subject`, `body`) VALUES
  ('expiring_tomorrow', 'One day before expiry', 'Your contribution expires tomorrow', 'Dear {first_name}, your {organization} savings contribution expires tomorrow, {expiry_date}. Your next contribution is expected on {next_payment_date}. Thank you for saving with us.'),
  ('expiring_today', 'On the expiry date', 'Your contribution expires today', 'Dear {first_name}, your {organization} savings contribution expires today, {expiry_date}. Your next contribution is expected on {next_payment_date}. Thank you for saving with us.'),
  ('payment_due', 'On the next payment date', 'Your contribution is due today', 'Dear {first_name}, your daily contribution of {daily_amount} is due today, {next_payment_date}. Please pay your collector or use Mobile Money. Thank you for saving with us.'),
  ('overdue', 'Contribution overdue', 'Your contribution is overdue', 'Dear {first_name}, your {organization} contributions have been unpaid since {next_payment_date}: {outstanding_days} day(s), {outstanding_amount} in total. No penalty applies. Please pay when you can to bring your savings up to date.'),
  ('contribution_recorded', 'Contribution recorded', 'Contribution received', 'Dear {first_name}, we received {amount} on {payment_date}. Days covered: {days_covered}. Paid up to {expiry_date}; next payment {next_payment_date}. Ref {reference}. {organization}.'),
  ('contribution_reversed', 'Contribution reversed', 'A contribution was reversed', 'Dear {first_name}, your contribution of {amount} (Ref {reference}) was reversed. Reason: {reason}. Please contact {organization} if you have questions.'),
  ('withdrawal_approved', 'Withdrawal approved', 'Withdrawal approved', 'Dear {first_name}, your withdrawal request {request_no} for {amount} has been approved. {organization} will contact you about payment.'),
  ('withdrawal_rejected', 'Withdrawal rejected', 'Withdrawal not approved', 'Dear {first_name}, your withdrawal request {request_no} for {amount} was not approved. Reason: {reason}.'),
  ('withdrawal_completed', 'Withdrawal paid', 'Withdrawal paid', 'Dear {first_name}, your withdrawal of {amount} has been paid. Amount received: {net_amount}. Savings balance: {balance}. Ref {reference}. {organization}.'),
  ('account_suspended', 'Account suspended', 'Your account is suspended', 'Dear {first_name}, your {organization} savings account {member_no} has been suspended. Your savings are safe. Please contact us for help.');

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES
  ('org_name', 'DROP OF WATER'),
  ('org_motto', 'Every Drop Counts, Every Saving Matters.'),
  ('org_phone', ''), ('org_email', ''), ('org_address', ''), ('org_logo', ''),
  ('app_url', ''),
  ('currency_code', 'GHS'), ('currency_symbol', 'GH₵'), ('timezone', 'Africa/Accra'),
  ('approval_mode', 'none'),
  ('member_portal_auto', '1'),
  ('session_timeout', '20'),
  ('reminder_time', '07:00'),
  ('remind_day_before', '1'), ('remind_expiry_day', '1'), ('remind_due_day', '1'), ('remind_overdue', '1'),
  ('overdue_repeat_days', '3'), ('overdue_max_reminders', '5'),
  ('wd_min_amount', '20.00'), ('wd_min_balance', '0.00'), ('wd_fee_flat', '0.00'), ('wd_fee_percent', '0.00'),
  ('wd_min_membership_days', '0'), ('wd_min_days_between', '0'), ('wd_allow_full', '1'), ('wd_allow_self_approval', '0'),
  ('receipt_prefix', 'RCT'), ('receipt_size', 'a5'), ('receipt_footer', 'Thank you for saving with us.'), ('receipt_show_balance', '0'),
  ('sms_enabled', '0'), ('sms_provider', 'log'), ('sms_sender', 'DROPOFWATER'), ('sms_url', ''), ('sms_account', ''),
  ('sms_body', '{"to":"{to}","from":"{sender}","message":"{message}"}'), ('sms_auth_header', 'Authorization'),
  ('whatsapp_enabled', '0'), ('whatsapp_provider', 'log'), ('whatsapp_sender', ''), ('whatsapp_account', ''), ('whatsapp_template', ''),
  ('email_enabled', '0'), ('email_provider', 'log'), ('email_host', ''), ('email_port', '587'), ('email_encryption', 'tls'), ('email_username', ''), ('email_from', ''), ('email_from_name', 'DROP OF WATER'),
  ('backup_auto', '1'), ('backup_time', '23:30'), ('backup_keep', '14'),
  ('last_cron_at', '');
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `is_secret`) VALUES
  ('sms_secret', '', 1), ('whatsapp_secret', '', 1), ('email_password', '', 1);

SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------ integrity triggers ------------------------------
-- Money records and the audit trail cannot be removed, even by hand in phpMyAdmin.
DROP TRIGGER IF EXISTS `trg_transactions_no_delete`;
CREATE TRIGGER `trg_transactions_no_delete` BEFORE DELETE ON `transactions` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transactions cannot be deleted. Use a reversal.';
DROP TRIGGER IF EXISTS `trg_audit_no_update`;
CREATE TRIGGER `trg_audit_no_update` BEFORE UPDATE ON `audit_logs` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The audit trail cannot be changed.';
DROP TRIGGER IF EXISTS `trg_audit_no_delete`;
CREATE TRIGGER `trg_audit_no_delete` BEFORE DELETE ON `audit_logs` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The audit trail cannot be deleted.';
