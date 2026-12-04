-- =============================================================================
-- BioLoop - LOGIN DATABASE ONLY (MySQL 8.0+ / MariaDB 10.4+, works in XAMPP)
-- One table per account type: admins, operators, advisers, donors
-- plus `sessions` (who is logged in), `access_requests` ("Request access" button)
-- and `password_reset_requests` ("Forgot password?" button).
-- Run the whole file once (phpMyAdmin -> Import, or: mysql -u root -p < this_file.sql)
-- =============================================================================
SET time_zone = '+00:00';

CREATE DATABASE IF NOT EXISTS bioloop
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bioloop;

DROP TABLE IF EXISTS password_reset_requests, access_requests, sessions, admins, operators, advisers, donors;

-- ---------------------------------------------------------------------------
-- ADMIN  (team lead / system owner). Only admins can use 2-step login (TOTP).
-- ---------------------------------------------------------------------------
CREATE TABLE admins (
  admin_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email         VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,         -- scrypt hash, never the plain password
  full_name     VARCHAR(120) NOT NULL,
  phone         VARCHAR(30)  NULL,
  totp_secret   VARCHAR(64)  NULL,             -- base32 key for authenticator app
  totp_enabled  TINYINT(1)   NOT NULL DEFAULT 0,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at TIMESTAMP NULL DEFAULT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (admin_id),
  UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- OPERATOR  (handles collection, processing and deliveries)
-- ---------------------------------------------------------------------------
CREATE TABLE operators (
  operator_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email         VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  full_name     VARCHAR(120) NOT NULL,
  phone         VARCHAR(30)  NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at TIMESTAMP NULL DEFAULT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (operator_id),
  UNIQUE KEY uq_operators_email (email)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- ADVISER  (faculty adviser / lab supervisor)
-- ---------------------------------------------------------------------------
CREATE TABLE advisers (
  adviser_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email         VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  full_name     VARCHAR(120) NOT NULL,
  phone         VARCHAR(30)  NULL,
  department    VARCHAR(100) NULL,
  is_active     TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at TIMESTAMP NULL DEFAULT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (adviser_id),
  UNIQUE KEY uq_advisers_email (email)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- DONOR  (UCO contributor: household, restaurant, school canteen, ...)
-- ---------------------------------------------------------------------------
CREATE TABLE donors (
  donor_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  email             VARCHAR(190) NOT NULL,
  password_hash     VARCHAR(255) NOT NULL,
  full_name         VARCHAR(120) NOT NULL,
  phone             VARCHAR(30)  NULL,
  organization_name VARCHAR(150) NULL,          -- e.g. "Restaurant A"
  address           VARCHAR(255) NULL,
  is_active         TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at     TIMESTAMP NULL DEFAULT NULL,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (donor_id),
  UNIQUE KEY uq_donors_email (email)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- SESSIONS: who is logged in. The cookie holds a random token; only its
-- SHA-256 is stored. (role + account_id) points to a row in one of the 4 tables
-- above, so there is no foreign key - the app checks it.
-- ---------------------------------------------------------------------------
CREATE TABLE sessions (
  session_id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  token_hash          CHAR(64) NOT NULL,
  role                ENUM('admin','operator','adviser','donor') NOT NULL,
  account_id          INT UNSIGNED NOT NULL,
  mfa_verified        TINYINT(1) NOT NULL DEFAULT 1,
  remember            TINYINT(1) NOT NULL DEFAULT 0,
  failed_mfa_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at          TIMESTAMP NOT NULL,
  PRIMARY KEY (session_id),
  UNIQUE KEY uq_sessions_token (token_hash),
  KEY ix_sessions_account (role, account_id),
  KEY ix_sessions_expires (expires_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- ACCESS REQUESTS: filled by the "Request access" button on the login page.
-- The admin reads these and creates the account (npm run user:add).
-- ---------------------------------------------------------------------------
CREATE TABLE access_requests (
  request_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role         ENUM('operator','adviser','donor') NOT NULL,
  full_name    VARCHAR(120) NOT NULL,
  email        VARCHAR(190) NOT NULL,
  organization VARCHAR(150) NULL,
  status       ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_at  TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (request_id),
  KEY ix_access_status (status, created_at),
  KEY ix_access_email (email)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- PASSWORD RESET REQUESTS: filled by "Forgot password?" (only for emails that
-- really have an account). The admin sets a new password (npm run user:reset),
-- which marks the request done.
-- ---------------------------------------------------------------------------
CREATE TABLE password_reset_requests (
  request_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  role         ENUM('admin','operator','adviser','donor') NOT NULL,
  account_id   INT UNSIGNED NOT NULL,           -- id in the table for that role
  status       ENUM('pending','done') NOT NULL DEFAULT 'pending',
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (request_id),
  KEY ix_reset_account (role, account_id, status)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------------
-- DEMO ACCOUNTS - CHANGE THESE PASSWORDS BEFORE REAL USE
--   admin@bioloop.test    / Admin@12345
--   operator@bioloop.test / Operator@12345
--   adviser@bioloop.test  / Adviser@12345
--   donor@bioloop.test    / Donor@12345
-- ---------------------------------------------------------------------------
INSERT INTO admins    (email, password_hash, full_name)
VALUES ('admin@bioloop.test',    'scrypt$16384$7625cdec9ad0aa5359925985ffc40773$20839a8bcbf897aaeb0e460c8ab5db0c6492db30c54deba8e40159bf4bf3958a181c7152da5806ba4db84deb8409c5d2f256b3c2240de830ae37810615c6c763',    'Maria Reyes');
INSERT INTO operators (email, password_hash, full_name)
VALUES ('operator@bioloop.test', 'scrypt$16384$648a567fa131a28bc73155e8d0aa4215$3a9d0e9aac173ba5c7294e83eb453049cb21436159664f7993045d8181a7c72947d1a739cedb046b239264c88520e8858963a139adeee849c8504b2543e417c3', 'Demo Operator');
INSERT INTO advisers  (email, password_hash, full_name)
VALUES ('adviser@bioloop.test',  'scrypt$16384$84f30c85de544172b1b86808c8271e75$af62c2b15e799356c635b5ef5d00f6eb148954baaaf2270b5d711916d3b9611f47e589445130b032eb4a2d24c8fd468f0f802329d47c46268509500faf14d26b',  'Demo Adviser');
INSERT INTO donors    (email, password_hash, full_name, organization_name)
VALUES ('donor@bioloop.test',    'scrypt$16384$7026c9c473395188b0f70f0e613f487d$86e98b840111f353796297b36062e1cfc30ce3b48447e829a9a77e7c51bf6e1393fd7642927fd282bd77713703cefbf5cca3203afade513e5c23cc6b6d694e07',    'Demo Donor', 'Demo Restaurant');
