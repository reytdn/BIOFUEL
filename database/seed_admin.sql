-- BioLoop - the first admin account (Maria Reyes, Data Team), ready to log in.
-- Run AFTER auth.sql. Safe to re-run (it never overwrites an existing account).
--
--   Login page : login.php?role=admin
--   Email      : maria.reyes@bioloop.test
--   Affiliation: Data Team
--   Password   : mPnC-wy8X-HMN4-Gci8
--
-- This is a starting password for local development. Change it before real use:
--   php scripts/accounts.php reset --email=maria.reyes@bioloop.test
-- The database only stores a hash of the password (below), never the password itself.

USE bioloop;

-- Make sure the next admin created gets ...26002, not 26001 again.
INSERT INTO account_counters (access_level, year_code, last_number) VALUES ('admin', '26', 1)
ON DUPLICATE KEY UPDATE last_number = GREATEST(last_number, 1);

INSERT IGNORE INTO user_credentials (account_id, email, password_hash, access_level)
VALUES ('ADM-MR26001', 'maria.reyes@bioloop.test', '$2y$12$eG5EDRNaY9P3vCDFFCDgDOFymSdshxPL.nr4uGZkE76YlsnSAcaJu', 'admin');

INSERT IGNORE INTO admin_accounts (admin_id, first_name, middle_name, last_name, suffix, affiliation_id)
VALUES ('ADM-MR26001', 'Maria', NULL, 'Reyes', NULL,
        (SELECT affiliation_id FROM affiliation WHERE access_level = 'admin' AND affiliation_name = 'Data Team'));
