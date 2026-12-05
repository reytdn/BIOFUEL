-- BioLoop - accounts, affiliations, access requests.
-- Run AFTER schema.sql. Safe to re-run.
--
-- Structure:
--   user_credentials   login details (email, password hash, access level) - no names
--   admin_accounts / operator_accounts / adviser_accounts / donor_accounts
--                      id + first/middle/last name + suffix + affiliation
--   affiliation        the dropdown choices for each role (add a new restaurant = add a row)
--   access_requests    donors asking for access (password is stored hashed)
--   password_reset_requests, account_counters (the 001, 002... in IDs)
--
-- If you ran the earlier auth.sql, the old `admins` table is simply no longer used.
-- It is left alone; drop it yourself when you like:  DROP TABLE admins;

USE bioloop;

-- ---------------------------------------------------------------
-- 0. Upgrade from the earlier version: pickup_requester_id now holds an account ID
--    like 'ADM-MR26001' instead of a number.
-- ---------------------------------------------------------------
SET @fk = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'pickup_request'
       AND CONSTRAINT_NAME = 'fk_pickup_requester' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql = IF(@fk > 0, 'ALTER TABLE pickup_request DROP FOREIGN KEY fk_pickup_requester', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

ALTER TABLE pickup_request MODIFY pickup_requester_id VARCHAR(12) NULL;

-- ---------------------------------------------------------------
-- 1. Affiliations (the login dropdowns)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS affiliation (
    affiliation_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    access_level     ENUM('admin','adviser','operator','donor') NOT NULL,
    affiliation_name VARCHAR(60)  NOT NULL,
    sort_order       TINYINT UNSIGNED NOT NULL DEFAULT 0,
    is_active        TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (affiliation_id),
    UNIQUE KEY uq_affiliation (access_level, affiliation_name)
) ENGINE=InnoDB;

INSERT IGNORE INTO affiliation (access_level, affiliation_name, sort_order) VALUES
('admin',    'Data Team',      1),
('admin',    'Developer',      2),
('adviser',  'School Adviser', 1),
('adviser',  'Lab Adviser',    2),
('operator', 'Operator',       1),
('donor',    'Restaurant A',   1),
('donor',    'Restaurant B',   2),
('donor',    'Restaurant C',   3),
('donor',    'Stall A',        4),
('donor',    'Stall B',        5),
('donor',    'Stall C',        6),
('donor',    'NU Canteen',     7);

-- ---------------------------------------------------------------
-- 2. Credentials. account_id is the formatted ID (ADM-MR26001) and is
--    the same value as the id in the role's account table.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS user_credentials (
    account_id      VARCHAR(12)  NOT NULL,
    email           VARCHAR(190) NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,                 -- password_hash() output, never the password
    access_level    ENUM('admin','adviser','operator','donor') NOT NULL,
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,
    failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,   -- resets on a successful login
    locked_until    DATETIME     NULL,                     -- temporary lock after too many failures
    last_login_at   DATETIME     NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (account_id),
    UNIQUE KEY uq_credentials_email (email),
    KEY ix_credentials_level (access_level)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- 3. Account tables (one per role)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admin_accounts (
    admin_id       VARCHAR(12)  NOT NULL,
    first_name     VARCHAR(60)  NOT NULL,
    middle_name    VARCHAR(60)  NULL,
    last_name      VARCHAR(60)  NOT NULL,
    suffix         ENUM('Jr.','Sr.','II','III','IV','V') NULL,
    affiliation_id INT UNSIGNED NOT NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (admin_id),
    CONSTRAINT fk_admin_credentials FOREIGN KEY (admin_id)       REFERENCES user_credentials (account_id),
    CONSTRAINT fk_admin_affiliation FOREIGN KEY (affiliation_id) REFERENCES affiliation (affiliation_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS operator_accounts (
    operator_id    VARCHAR(12)  NOT NULL,
    first_name     VARCHAR(60)  NOT NULL,
    middle_name    VARCHAR(60)  NULL,
    last_name      VARCHAR(60)  NOT NULL,
    suffix         ENUM('Jr.','Sr.','II','III','IV','V') NULL,
    affiliation_id INT UNSIGNED NOT NULL,                  -- always the single 'Operator' affiliation
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (operator_id),
    CONSTRAINT fk_operator_credentials FOREIGN KEY (operator_id)    REFERENCES user_credentials (account_id),
    CONSTRAINT fk_operator_affiliation FOREIGN KEY (affiliation_id) REFERENCES affiliation (affiliation_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS adviser_accounts (
    adviser_id     VARCHAR(12)  NOT NULL,
    first_name     VARCHAR(60)  NOT NULL,
    middle_name    VARCHAR(60)  NULL,
    last_name      VARCHAR(60)  NOT NULL,
    suffix         ENUM('Jr.','Sr.','II','III','IV','V') NULL,
    affiliation_id INT UNSIGNED NOT NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (adviser_id),
    CONSTRAINT fk_adviser_credentials FOREIGN KEY (adviser_id)     REFERENCES user_credentials (account_id),
    CONSTRAINT fk_adviser_affiliation FOREIGN KEY (affiliation_id) REFERENCES affiliation (affiliation_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS donor_accounts (
    donor_id       VARCHAR(12)  NOT NULL,
    first_name     VARCHAR(60)  NOT NULL,
    middle_name    VARCHAR(60)  NULL,
    last_name      VARCHAR(60)  NOT NULL,
    suffix         ENUM('Jr.','Sr.','II','III','IV','V') NULL,
    affiliation_id INT UNSIGNED NOT NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (donor_id),
    CONSTRAINT fk_donor_credentials FOREIGN KEY (donor_id)       REFERENCES user_credentials (account_id),
    CONSTRAINT fk_donor_affiliation FOREIGN KEY (affiliation_id) REFERENCES affiliation (affiliation_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- 4. ID counter: the 001 in ADM-MR26001, one counter per role per year
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS account_counters (
    access_level ENUM('admin','adviser','operator','donor') NOT NULL,
    year_code    CHAR(2)      NOT NULL,
    last_number  INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (access_level, year_code)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- 5. Access requests (donors for now). Review with:
--      php scripts/accounts.php requests | approve <id> | reject <id>
--    Changing `status` by hand in phpMyAdmin does NOT create the account;
--    approving goes through the script (or the future admin screen).
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS access_requests (
    request_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    access_level       ENUM('operator','adviser','donor') NOT NULL DEFAULT 'donor',
    email              VARCHAR(190) NOT NULL,
    password_hash      VARCHAR(255) NOT NULL,              -- hashed at request time; copied to credentials on approval
    first_name         VARCHAR(60)  NOT NULL,
    middle_name        VARCHAR(60)  NULL,
    last_name          VARCHAR(60)  NOT NULL,
    suffix             ENUM('Jr.','Sr.','II','III','IV','V') NULL,
    affiliation_id     INT UNSIGNED NOT NULL,
    status             ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at        DATETIME     NULL,
    reviewed_by        VARCHAR(12)  NULL,                  -- admin account_id
    granted_account_id VARCHAR(12)  NULL,                  -- set when approved
    PRIMARY KEY (request_id),
    KEY ix_requests_status (status, created_at),
    KEY ix_requests_email (email),
    CONSTRAINT fk_request_affiliation FOREIGN KEY (affiliation_id) REFERENCES affiliation (affiliation_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- 6. "Forgot password?" requests. Handle with:  php scripts/accounts.php reset --email=...
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS password_reset_requests (
    request_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    account_id   VARCHAR(12)  NOT NULL,
    status       ENUM('pending','done') NOT NULL DEFAULT 'pending',
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME     NULL,
    PRIMARY KEY (request_id),
    KEY ix_reset_account (account_id, status),
    CONSTRAINT fk_reset_credentials FOREIGN KEY (account_id) REFERENCES user_credentials (account_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- 7. Pickup requests point at the admin who made them (added once, skipped on re-runs).
-- ---------------------------------------------------------------
SET @fk = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'pickup_request'
       AND CONSTRAINT_NAME = 'fk_pickup_requester' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql = IF(@fk = 0,
    'ALTER TABLE pickup_request ADD CONSTRAINT fk_pickup_requester FOREIGN KEY (pickup_requester_id) REFERENCES admin_accounts (admin_id)',
    'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
