-- Adiebo Yass Union management system, schema version 2.
-- Applied by bin/console.php migrate or the setup wizard. Do not edit after it
-- has been applied anywhere; add a new numbered file instead.

CREATE TABLE settings (
    name        VARCHAR(80)  NOT NULL PRIMARY KEY,
    value       TEXT         NOT NULL,
    updated_by  BIGINT UNSIGNED NULL,
    updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE sequences (
    name        VARCHAR(60)  NOT NULL PRIMARY KEY,
    next_value  BIGINT UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE members (
    id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    membership_no         VARCHAR(40)  NOT NULL,
    full_name             VARCHAR(150) NOT NULL,
    gender                ENUM('female','male') NULL,
    date_of_birth         DATE NULL,
    phone                 VARCHAR(30)  NULL,
    email                 VARCHAR(150) NULL,
    address               VARCHAR(255) NULL,
    occupation            VARCHAR(120) NULL,
    family_branch         VARCHAR(120) NULL,
    joined_on             DATE NOT NULL,
    status                ENUM('active','inactive','deceased') NOT NULL DEFAULT 'active',
    contribution_eligible TINYINT(1) NOT NULL DEFAULT 1,
    notes                 TEXT NULL,
    created_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_members_no (membership_no),
    KEY idx_members_status (status, contribution_eligible),
    KEY idx_members_name (full_name)
) ENGINE=InnoDB;

CREATE TABLE users (
    id                   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username             VARCHAR(60)  NOT NULL,
    full_name            VARCHAR(150) NOT NULL,
    email                VARCHAR(150) NULL,
    role                 ENUM('admin','president','secretary','treasurer','pro','auditor','member') NOT NULL,
    member_id            BIGINT UNSIGNED NULL,
    password_hash        VARCHAR(255) NOT NULL,
    must_change_password TINYINT(1) NOT NULL DEFAULT 1,
    active               TINYINT(1) NOT NULL DEFAULT 1,
    failed_attempts      INT UNSIGNED NOT NULL DEFAULT 0,
    locked_until         DATETIME NULL,
    last_login_at        DATETIME NULL,
    password_changed_at  DATETIME NULL,
    created_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_member (member_id),
    CONSTRAINT fk_users_member FOREIGN KEY (member_id) REFERENCES members(id)
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username    VARCHAR(60) NOT NULL,
    ip_address  VARCHAR(45) NOT NULL,
    success     TINYINT(1) NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_login_ip (ip_address, created_at)
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     BIGINT UNSIGNED NULL,
    action      VARCHAR(100) NOT NULL,
    entity_type VARCHAR(60)  NULL,
    entity_id   BIGINT UNSIGNED NULL,
    details     TEXT NULL,
    ip_address  VARCHAR(45)  NULL,
    user_agent  VARCHAR(255) NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_user (user_id),
    KEY idx_audit_entity (entity_type, entity_id),
    KEY idx_audit_created (created_at),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE households (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name           VARCHAR(160) NOT NULL,
    branch         VARCHAR(160) NULL,
    head_member_id BIGINT UNSIGNED NULL,
    phone          VARCHAR(30)  NULL,
    notes          TEXT NULL,
    active         TINYINT(1) NOT NULL DEFAULT 1,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_households_name (name),
    CONSTRAINT fk_households_head FOREIGN KEY (head_member_id) REFERENCES members(id)
) ENGINE=InnoDB;

-- A member belongs to at most one household.
CREATE TABLE household_members (
    household_id BIGINT UNSIGNED NOT NULL,
    member_id    BIGINT UNSIGNED NOT NULL,
    relationship VARCHAR(60) NOT NULL,
    added_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (household_id, member_id),
    UNIQUE KEY uq_household_member (member_id),
    CONSTRAINT fk_hm_household FOREIGN KEY (household_id) REFERENCES households(id),
    CONSTRAINT fk_hm_member FOREIGN KEY (member_id) REFERENCES members(id)
) ENGINE=InnoDB;

-- Chart of accounts for the double-entry ledger.
CREATE TABLE accounts (
    code      VARCHAR(20)  NOT NULL PRIMARY KEY,
    name      VARCHAR(120) NOT NULL,
    type      ENUM('asset','liability','equity','income','expense') NOT NULL,
    is_system TINYINT(1) NOT NULL DEFAULT 1,
    active    TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE funds (
    id                   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code                 VARCHAR(20)  NOT NULL,
    name                 VARCHAR(120) NOT NULL,
    purpose              TEXT NULL,
    credit_account_code  VARCHAR(20)  NOT NULL,
    expense_account_code VARCHAR(20)  NOT NULL,
    active               TINYINT(1) NOT NULL DEFAULT 1,
    UNIQUE KEY uq_funds_code (code),
    UNIQUE KEY uq_funds_name (name),
    CONSTRAINT fk_funds_credit FOREIGN KEY (credit_account_code) REFERENCES accounts(code),
    CONSTRAINT fk_funds_expense FOREIGN KEY (expense_account_code) REFERENCES accounts(code)
) ENGINE=InnoDB;

CREATE TABLE savings_rates (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    amount         DECIMAL(14,2) NOT NULL,
    effective_from DATE NOT NULL,
    notes          VARCHAR(255) NULL,
    created_by     BIGINT UNSIGNED NOT NULL,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rate_start (effective_from),
    CONSTRAINT fk_rates_user FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT ck_rates_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE welfare_events (
    id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_type            ENUM('wedding','naming','funeral','illness','other') NOT NULL,
    title                 VARCHAR(180) NOT NULL,
    event_date            DATE NOT NULL,
    beneficiary_member_id BIGINT UNSIGNED NULL,
    notes                 TEXT NULL,
    created_by            BIGINT UNSIGNED NOT NULL,
    created_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_welfare_member FOREIGN KEY (beneficiary_member_id) REFERENCES members(id),
    CONSTRAINT fk_welfare_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE campaigns (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fund_id          BIGINT UNSIGNED NOT NULL,
    title            VARCHAR(180) NOT NULL,
    category         ENUM('monthly','project','wedding','naming','funeral','other') NOT NULL,
    basis            ENUM('member','household') NOT NULL,
    amount           DECIMAL(14,2) NOT NULL,
    period_month     CHAR(7) NULL,
    welfare_event_id BIGINT UNSIGNED NULL,
    due_date         DATE NULL,
    status           ENUM('active','closed') NOT NULL DEFAULT 'active',
    notes            TEXT NULL,
    created_by       BIGINT UNSIGNED NOT NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    closed_by        BIGINT UNSIGNED NULL,
    closed_at        DATETIME NULL,
    -- Only monthly campaigns set period_month, so this enforces one per month.
    UNIQUE KEY uq_campaign_month (period_month),
    KEY idx_campaign_status (status, category),
    CONSTRAINT fk_campaign_fund FOREIGN KEY (fund_id) REFERENCES funds(id),
    CONSTRAINT fk_campaign_welfare FOREIGN KEY (welfare_event_id) REFERENCES welfare_events(id),
    CONSTRAINT fk_campaign_creator FOREIGN KEY (created_by) REFERENCES users(id),
    CONSTRAINT fk_campaign_closer FOREIGN KEY (closed_by) REFERENCES users(id),
    CONSTRAINT ck_campaign_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE obligations (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    campaign_id   BIGINT UNSIGNED NOT NULL,
    member_id     BIGINT UNSIGNED NULL,
    household_id  BIGINT UNSIGNED NULL,
    amount_due    DECIMAL(14,2) NOT NULL,
    status        ENUM('open','waived') NOT NULL DEFAULT 'open',
    waived_reason VARCHAR(255) NULL,
    waived_by     BIGINT UNSIGNED NULL,
    waived_at     DATETIME NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_obligation_member (campaign_id, member_id),
    UNIQUE KEY uq_obligation_household (campaign_id, household_id),
    KEY idx_obligation_member (member_id),
    KEY idx_obligation_household (household_id),
    CONSTRAINT fk_obligation_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id),
    CONSTRAINT fk_obligation_member FOREIGN KEY (member_id) REFERENCES members(id),
    CONSTRAINT fk_obligation_household FOREIGN KEY (household_id) REFERENCES households(id),
    CONSTRAINT fk_obligation_waiver FOREIGN KEY (waived_by) REFERENCES users(id),
    CONSTRAINT ck_obligation_payer CHECK ((member_id IS NULL) <> (household_id IS NULL)),
    CONSTRAINT ck_obligation_amount CHECK (amount_due > 0)
) ENGINE=InnoDB;

CREATE TABLE journal_entries (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entry_date  DATE NOT NULL,
    memo        VARCHAR(255) NOT NULL,
    source_type VARCHAR(40)  NOT NULL,
    source_id   BIGINT UNSIGNED NULL,
    created_by  BIGINT UNSIGNED NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_journal_source (source_type, source_id),
    KEY idx_journal_date (entry_date),
    CONSTRAINT fk_journal_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE journal_lines (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entry_id     BIGINT UNSIGNED NOT NULL,
    account_code VARCHAR(20) NOT NULL,
    fund_id      BIGINT UNSIGNED NULL,
    debit        DECIMAL(14,2) NOT NULL DEFAULT 0,
    credit       DECIMAL(14,2) NOT NULL DEFAULT 0,
    KEY idx_lines_account (account_code),
    CONSTRAINT fk_lines_entry FOREIGN KEY (entry_id) REFERENCES journal_entries(id),
    CONSTRAINT fk_lines_account FOREIGN KEY (account_code) REFERENCES accounts(code),
    CONSTRAINT fk_lines_fund FOREIGN KEY (fund_id) REFERENCES funds(id),
    CONSTRAINT ck_lines_sides CHECK (debit >= 0 AND credit >= 0 AND (debit = 0 OR credit = 0) AND debit + credit > 0)
) ENGINE=InnoDB;

CREATE TABLE payments (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    obligation_id    BIGINT UNSIGNED NOT NULL,
    amount           DECIMAL(14,2) NOT NULL,
    method           ENUM('cash','momo','bank') NOT NULL,
    reference_no     VARCHAR(100) NOT NULL,
    paid_on          DATE NOT NULL,
    notes            VARCHAR(255) NULL,
    status           ENUM('pending','confirmed','rejected','reversed') NOT NULL DEFAULT 'pending',
    receipt_no       VARCHAR(40) NULL,
    recorded_by      BIGINT UNSIGNED NOT NULL,
    recorded_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by      BIGINT UNSIGNED NULL,
    reviewed_at      DATETIME NULL,
    review_note      VARCHAR(255) NULL,
    journal_entry_id BIGINT UNSIGNED NULL,
    UNIQUE KEY uq_payment_reference (reference_no),
    UNIQUE KEY uq_payment_receipt (receipt_no),
    KEY idx_payment_status (status),
    KEY idx_payment_obligation (obligation_id, status),
    CONSTRAINT fk_payment_obligation FOREIGN KEY (obligation_id) REFERENCES obligations(id),
    CONSTRAINT fk_payment_recorder FOREIGN KEY (recorded_by) REFERENCES users(id),
    CONSTRAINT fk_payment_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id),
    CONSTRAINT fk_payment_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id),
    CONSTRAINT ck_payment_amount CHECK (amount > 0),
    CONSTRAINT ck_payment_review CHECK (reviewed_by IS NULL OR reviewed_by <> recorded_by)
) ENGINE=InnoDB;

CREATE TABLE payment_reversals (
    id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    payment_id       BIGINT UNSIGNED NOT NULL,
    reason           TEXT NOT NULL,
    status           ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    requested_by     BIGINT UNSIGNED NOT NULL,
    requested_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by      BIGINT UNSIGNED NULL,
    reviewed_at      DATETIME NULL,
    review_note      VARCHAR(255) NULL,
    journal_entry_id BIGINT UNSIGNED NULL,
    KEY idx_reversal_payment (payment_id),
    CONSTRAINT fk_reversal_payment FOREIGN KEY (payment_id) REFERENCES payments(id),
    CONSTRAINT fk_reversal_requester FOREIGN KEY (requested_by) REFERENCES users(id),
    CONSTRAINT fk_reversal_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id),
    CONSTRAINT fk_reversal_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id),
    CONSTRAINT ck_reversal_review CHECK (reviewed_by IS NULL OR reviewed_by <> requested_by)
) ENGINE=InnoDB;

CREATE TABLE expenses (
    id                   BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fund_id              BIGINT UNSIGNED NOT NULL,
    welfare_event_id     BIGINT UNSIGNED NULL,
    payee                VARCHAR(150) NOT NULL,
    description          TEXT NOT NULL,
    amount               DECIMAL(14,2) NOT NULL,
    status               ENUM('pending','approved','rejected','paid','cancelled') NOT NULL DEFAULT 'pending',
    requested_by         BIGINT UNSIGNED NOT NULL,
    requested_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_by              BIGINT UNSIGNED NULL,
    paid_at              DATETIME NULL,
    paid_on              DATE NULL,
    paid_method          ENUM('cash','momo','bank') NULL,
    paid_reference       VARCHAR(100) NULL,
    journal_entry_id     BIGINT UNSIGNED NULL,
    KEY idx_expense_status (status),
    UNIQUE KEY uq_expense_paid_reference (paid_reference),
    CONSTRAINT fk_expense_fund FOREIGN KEY (fund_id) REFERENCES funds(id),
    CONSTRAINT fk_expense_welfare FOREIGN KEY (welfare_event_id) REFERENCES welfare_events(id),
    CONSTRAINT fk_expense_requester FOREIGN KEY (requested_by) REFERENCES users(id),
    CONSTRAINT fk_expense_payer FOREIGN KEY (paid_by) REFERENCES users(id),
    CONSTRAINT fk_expense_journal FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id),
    CONSTRAINT ck_expense_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE expense_approvals (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    expense_id  BIGINT UNSIGNED NOT NULL,
    approver_id BIGINT UNSIGNED NOT NULL,
    decision    ENUM('approved','rejected') NOT NULL,
    note        VARCHAR(255) NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_expense_approver (expense_id, approver_id),
    CONSTRAINT fk_approval_expense FOREIGN KEY (expense_id) REFERENCES expenses(id),
    CONSTRAINT fk_approval_user FOREIGN KEY (approver_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE bank_accounts (
    id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    label               VARCHAR(120) NOT NULL,
    institution         VARCHAR(120) NOT NULL,
    account_last4       CHAR(4) NULL,
    ledger_account_code VARCHAR(20) NOT NULL,
    opening_balance     DECIMAL(14,2) NOT NULL DEFAULT 0,
    active              TINYINT(1) NOT NULL DEFAULT 1,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_bank_label (label),
    CONSTRAINT fk_bank_ledger FOREIGN KEY (ledger_account_code) REFERENCES accounts(code)
) ENGINE=InnoDB;

CREATE TABLE bank_transactions (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bank_account_id BIGINT UNSIGNED NOT NULL,
    txn_date        DATE NOT NULL,
    direction       ENUM('credit','debit') NOT NULL,
    amount          DECIMAL(14,2) NOT NULL,
    reference_no    VARCHAR(100) NOT NULL,
    description     VARCHAR(255) NULL,
    entered_by      BIGINT UNSIGNED NOT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_bank_txn_ref (bank_account_id, reference_no),
    KEY idx_bank_txn_date (bank_account_id, txn_date),
    CONSTRAINT fk_txn_account FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id),
    CONSTRAINT fk_txn_user FOREIGN KEY (entered_by) REFERENCES users(id),
    CONSTRAINT ck_txn_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE bank_matches (
    id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    bank_transaction_id BIGINT UNSIGNED NOT NULL,
    payment_id          BIGINT UNSIGNED NULL,
    expense_id          BIGINT UNSIGNED NULL,
    matched_by          BIGINT UNSIGNED NOT NULL,
    matched_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_match_txn (bank_transaction_id),
    UNIQUE KEY uq_match_payment (payment_id),
    UNIQUE KEY uq_match_expense (expense_id),
    CONSTRAINT fk_match_txn FOREIGN KEY (bank_transaction_id) REFERENCES bank_transactions(id),
    CONSTRAINT fk_match_payment FOREIGN KEY (payment_id) REFERENCES payments(id),
    CONSTRAINT fk_match_expense FOREIGN KEY (expense_id) REFERENCES expenses(id),
    CONSTRAINT fk_match_user FOREIGN KEY (matched_by) REFERENCES users(id),
    CONSTRAINT ck_match_target CHECK ((payment_id IS NULL) <> (expense_id IS NULL))
) ENGINE=InnoDB;

CREATE TABLE meetings (
    id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title        VARCHAR(180) NOT NULL,
    meeting_type ENUM('general','executive','emergency') NOT NULL DEFAULT 'general',
    meeting_at   DATETIME NOT NULL,
    venue        VARCHAR(180) NULL,
    agenda       TEXT NULL,
    minutes      MEDIUMTEXT NULL,
    status       ENUM('scheduled','held','cancelled') NOT NULL DEFAULT 'scheduled',
    created_by   BIGINT UNSIGNED NOT NULL,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_meeting_at (meeting_at),
    CONSTRAINT fk_meeting_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE attendance (
    meeting_id  BIGINT UNSIGNED NOT NULL,
    member_id   BIGINT UNSIGNED NOT NULL,
    status      ENUM('present','absent','excused') NOT NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (meeting_id, member_id),
    CONSTRAINT fk_att_meeting FOREIGN KEY (meeting_id) REFERENCES meetings(id),
    CONSTRAINT fk_att_member FOREIGN KEY (member_id) REFERENCES members(id),
    CONSTRAINT fk_att_user FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE announcements (
    id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title      VARCHAR(180) NOT NULL,
    body       TEXT NOT NULL,
    audience   ENUM('everyone','executives') NOT NULL DEFAULT 'everyone',
    pinned     TINYINT(1) NOT NULL DEFAULT 0,
    expires_on DATE NULL,
    created_by BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_announcement_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE assets (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    asset_tag   VARCHAR(40) NULL,
    name        VARCHAR(180) NOT NULL,
    description TEXT NULL,
    location    VARCHAR(180) NULL,
    custodian   VARCHAR(150) NULL,
    cost        DECIMAL(14,2) NOT NULL DEFAULT 0,
    acquired_on DATE NULL,
    `condition` ENUM('good','fair','poor','disposed') NOT NULL DEFAULT 'good',
    created_by  BIGINT UNSIGNED NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_asset_tag (asset_tag),
    CONSTRAINT fk_asset_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE documents (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title         VARCHAR(180) NOT NULL,
    category      ENUM('minutes','constitution','letter','financial','other') NOT NULL,
    stored_name   VARCHAR(100) NOT NULL,
    original_name VARCHAR(200) NOT NULL,
    mime_type     VARCHAR(80)  NOT NULL,
    size_bytes    INT UNSIGNED NOT NULL,
    sha256        CHAR(64) NOT NULL,
    uploaded_by   BIGINT UNSIGNED NOT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_document_stored (stored_name),
    CONSTRAINT fk_document_user FOREIGN KEY (uploaded_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE elections (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title         VARCHAR(180) NOT NULL,
    election_date DATE NOT NULL,
    notes         TEXT NULL,
    created_by    BIGINT UNSIGNED NOT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_election_user FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE office_terms (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    election_id BIGINT UNSIGNED NULL,
    office      VARCHAR(80) NOT NULL,
    member_id   BIGINT UNSIGNED NOT NULL,
    starts_on   DATE NOT NULL,
    ends_on     DATE NULL,
    recorded_by BIGINT UNSIGNED NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_term_election FOREIGN KEY (election_id) REFERENCES elections(id),
    CONSTRAINT fk_term_member FOREIGN KEY (member_id) REFERENCES members(id),
    CONSTRAINT fk_term_user FOREIGN KEY (recorded_by) REFERENCES users(id),
    CONSTRAINT ck_term_dates CHECK (ends_on IS NULL OR ends_on >= starts_on)
) ENGINE=InnoDB;

-- Reference data ----------------------------------------------------------

INSERT INTO accounts (code, name, type) VALUES
    ('1000', 'Cash on hand', 'asset'),
    ('1100', 'Mobile money wallet', 'asset'),
    ('1200', 'Bank account', 'asset'),
    ('2100', 'Member savings held', 'liability'),
    ('3000', 'Accumulated fund', 'equity'),
    ('4100', 'Project levies', 'income'),
    ('4200', 'Welfare contributions', 'income'),
    ('4900', 'Other contributions', 'income'),
    ('5100', 'Project expenditure', 'expense'),
    ('5200', 'Welfare support paid', 'expense'),
    ('5300', 'Savings withdrawals and refunds', 'expense'),
    ('5900', 'General administration', 'expense');

INSERT INTO funds (code, name, purpose, credit_account_code, expense_account_code) VALUES
    ('SAVINGS', 'Monthly Savings', 'Recurring member savings. Held on behalf of members, so credited to a liability account.', '2100', '5300'),
    ('PROJECT', 'Special Projects', 'Household project levies and approved project spending.', '4100', '5100'),
    ('WELFARE', 'Welfare', 'Wedding, naming and funeral contributions and support.', '4200', '5200'),
    ('GENERAL', 'General Fund', 'Other contributions and administration.', '4900', '5900');

INSERT INTO settings (name, value) VALUES
    ('org_name', 'Adiebo Yass Union'),
    ('org_motto', 'Union with Integrity'),
    ('receipt_prefix', 'AYU'),
    ('project_household_amount', '1000.00'),
    ('welfare_member_amount', '100.00'),
    ('expense_approvals_required', '1'),
    ('membership_prefix', 'AYU-M');
