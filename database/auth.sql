-- BioLoop - accounts, affiliations, access requests, password requests and the account history.
-- Run AFTER schema.sql. Safe to re-run.
--
-- user_credentials   one row per login: email, password, role, lock state. Surrogate key credential_id.
-- *_accounts         one row per person per role. Their primary key IS the credential_id (a 1:1 extension of the
--                    login), so a foreign key to donor_accounts can only ever point at a real donor.
--                    The readable ID people see (ADM-MR26001) is account_code, which lives only here.
-- affiliation        the dropdown choices per role (add a restaurant = add a row)

USE bioloop;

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

CREATE TABLE IF NOT EXISTS user_credentials (
    credential_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email                VARCHAR(190) NOT NULL,
    password_hash        VARCHAR(255) NOT NULL,                 -- password_hash() output, never the password
    access_level         ENUM('admin','adviser','operator','donor') NOT NULL,
    is_active            TINYINT(1)   NOT NULL DEFAULT 1,
    must_change_password TINYINT(1)   NOT NULL DEFAULT 0,       -- set when an admin issues a temporary password
    failed_attempts      TINYINT UNSIGNED NOT NULL DEFAULT 0,   -- resets on a successful login
    locked_until         DATETIME     NULL,                     -- temporary lock after too many failures
    last_login_at        DATETIME     NULL,
    password_changed_at  DATETIME     NULL,
    session_version      INT UNSIGNED NOT NULL DEFAULT 1,       -- goes up on a password reset/change: signs the account out everywhere else
    created_at           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (credential_id),
    UNIQUE KEY uq_credentials_email (email),
    KEY ix_credentials_level (access_level)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_accounts (
    credential_id  INT UNSIGNED NOT NULL,                  -- same number as user_credentials (one login = one account)
    account_code   VARCHAR(12)  NOT NULL,                  -- natural key shown in the system, e.g. ADM-MR26001
    first_name     VARCHAR(60)  NOT NULL,
    middle_name    VARCHAR(60)  NULL,
    last_name      VARCHAR(60)  NOT NULL,
    suffix         ENUM('Jr.','Sr.','II','III','IV','V') NULL,
    affiliation_id INT UNSIGNED NOT NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (credential_id),
    UNIQUE KEY uq_admin_code (account_code),
    CONSTRAINT fk_admin_credentials FOREIGN KEY (credential_id)  REFERENCES user_credentials (credential_id),
    CONSTRAINT fk_admin_affiliation FOREIGN KEY (affiliation_id) REFERENCES affiliation (affiliation_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS operator_accounts (
    credential_id  INT UNSIGNED NOT NULL,                  -- same number as user_credentials (one login = one account)
    account_code   VARCHAR(12)  NOT NULL,                  -- natural key shown in the system, e.g. OPR-OP26001
    first_name     VARCHAR(60)  NOT NULL,
    middle_name    VARCHAR(60)  NULL,
    last_name      VARCHAR(60)  NOT NULL,
    suffix         ENUM('Jr.','Sr.','II','III','IV','V') NULL,
    affiliation_id INT UNSIGNED NOT NULL,                  -- always the single 'Operator' affiliation
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (credential_id),
    UNIQUE KEY uq_operator_code (account_code),
    CONSTRAINT fk_operator_credentials FOREIGN KEY (credential_id)  REFERENCES user_credentials (credential_id),
    CONSTRAINT fk_operator_affiliation FOREIGN KEY (affiliation_id) REFERENCES affiliation (affiliation_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS adviser_accounts (
    credential_id  INT UNSIGNED NOT NULL,                  -- same number as user_credentials (one login = one account)
    account_code   VARCHAR(12)  NOT NULL,                  -- natural key shown in the system, e.g. ADV-MC26001
    first_name     VARCHAR(60)  NOT NULL,
    middle_name    VARCHAR(60)  NULL,
    last_name      VARCHAR(60)  NOT NULL,
    suffix         ENUM('Jr.','Sr.','II','III','IV','V') NULL,
    affiliation_id INT UNSIGNED NOT NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (credential_id),
    UNIQUE KEY uq_adviser_code (account_code),
    CONSTRAINT fk_adviser_credentials FOREIGN KEY (credential_id)  REFERENCES user_credentials (credential_id),
    CONSTRAINT fk_adviser_affiliation FOREIGN KEY (affiliation_id) REFERENCES affiliation (affiliation_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS donor_accounts (
    credential_id  INT UNSIGNED NOT NULL,                  -- same number as user_credentials (one login = one account)
    account_code   VARCHAR(12)  NOT NULL,                  -- natural key shown in the system, e.g. DON-JC26001
    first_name     VARCHAR(60)  NOT NULL,
    middle_name    VARCHAR(60)  NULL,
    last_name      VARCHAR(60)  NOT NULL,
    suffix         ENUM('Jr.','Sr.','II','III','IV','V') NULL,
    affiliation_id INT UNSIGNED NOT NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (credential_id),
    UNIQUE KEY uq_donor_code (account_code),
    CONSTRAINT fk_donor_credentials FOREIGN KEY (credential_id)  REFERENCES user_credentials (credential_id),
    CONSTRAINT fk_donor_affiliation FOREIGN KEY (affiliation_id) REFERENCES affiliation (affiliation_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- Access requests. Review in User Management (or: php scripts/accounts.php requests | approve <id> | reject <id>).
-- Changing `status` by hand in phpMyAdmin does NOT create the account.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS access_requests (
    request_id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    access_level          ENUM('operator','adviser','donor') NOT NULL DEFAULT 'donor',
    email                 VARCHAR(190) NOT NULL,
    password_hash         VARCHAR(255) NOT NULL,                -- hashed at request time; copied to credentials on approval
    first_name            VARCHAR(60)  NOT NULL,
    middle_name           VARCHAR(60)  NULL,
    last_name             VARCHAR(60)  NOT NULL,
    suffix                ENUM('Jr.','Sr.','II','III','IV','V') NULL,
    affiliation_id        INT UNSIGNED NOT NULL,
    status                ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at           DATETIME     NULL,
    reviewed_by           INT UNSIGNED NULL,                    -- the admin (credential_id)
    granted_credential_id INT UNSIGNED NULL,                    -- the account created on approval
    PRIMARY KEY (request_id),
    KEY ix_requests_status (status, created_at),
    KEY ix_requests_email (email),
    CONSTRAINT fk_request_affiliation FOREIGN KEY (affiliation_id)        REFERENCES affiliation (affiliation_id),
    CONSTRAINT fk_request_reviewer    FOREIGN KEY (reviewed_by)           REFERENCES user_credentials (credential_id),
    CONSTRAINT fk_request_granted     FOREIGN KEY (granted_credential_id) REFERENCES user_credentials (credential_id)
) ENGINE=InnoDB;

-- "Forgot password?" requests, handled in User Management.
CREATE TABLE IF NOT EXISTS password_reset_requests (
    request_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    credential_id INT UNSIGNED NOT NULL,
    status        ENUM('pending','done','dismissed') NOT NULL DEFAULT 'pending',
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at  DATETIME     NULL,
    handled_by    INT UNSIGNED NULL,                            -- the admin (credential_id)
    PRIMARY KEY (request_id),
    KEY ix_reset_account (credential_id, status),
    CONSTRAINT fk_reset_credentials FOREIGN KEY (credential_id) REFERENCES user_credentials (credential_id),
    CONSTRAINT fk_reset_handler     FOREIGN KEY (handled_by)    REFERENCES user_credentials (credential_id)
) ENGINE=InnoDB;

-- Account history shown in User Management > Activity. No foreign keys on purpose: history must outlive anything else.
CREATE TABLE IF NOT EXISTS account_events (
    event_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    credential_id INT UNSIGNED NULL,                            -- who it happened to (NULL for a rejected request)
    actor_id      INT UNSIGNED NULL,                            -- the admin who did it (NULL = the person themselves)
    event_type    VARCHAR(30)  NOT NULL,
    detail        VARCHAR(255) NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (event_id),
    KEY ix_events_time (created_at),
    KEY ix_events_account (credential_id)
) ENGINE=InnoDB;
