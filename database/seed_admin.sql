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

SET @yy = DATE_FORMAT(CURDATE(), '%y');   -- ADM-MR + year + 001

-- Make sure the next admin created gets ...002, not 001 again.
INSERT INTO code_counters (counter_key, year_code, last_number) VALUES ('ADM', @yy, 1)
ON DUPLICATE KEY UPDATE last_number = GREATEST(last_number, 1);

INSERT IGNORE INTO user_credentials (email, password_hash, access_level)
VALUES ('maria.reyes@bioloop.test', '$2y$12$eG5EDRNaY9P3vCDFFCDgDOFymSdshxPL.nr4uGZkE76YlsnSAcaJu', 'admin');

INSERT IGNORE INTO admin_accounts (credential_id, account_code, first_name, last_name, affiliation_id)
SELECT c.credential_id, CONCAT('ADM-MR', @yy, '001'), 'Maria', 'Reyes', f.affiliation_id
  FROM user_credentials c
  JOIN affiliation f ON f.access_level = 'admin' AND f.affiliation_name = 'Data Team'
 WHERE c.email = 'maria.reyes@bioloop.test';
