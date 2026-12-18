-- BioLoop - a sample adviser account (Crisostomo Ibarra, Lab Adviser), ready to log in.
-- Run AFTER auth.sql (any time after, it does not depend on the other seed files). Safe to re-run: it never
-- overwrites an existing account.
--
--   Login page : login.php?role=adviser
--   Email      : adviser@bioloop.test
--   Affiliation: Lab Adviser
--   Password   : Adviser-Loop-2026
--
-- Development only. Change or delete this account before real use:
--   php scripts/accounts.php reset --email=adviser@bioloop.test
-- The database only stores a hash of the password (below), never the password itself.

USE bioloop;

SET @yy = DATE_FORMAT(CURDATE(), '%y');   -- ADV-CI + year + 001

-- Make sure the next adviser created gets ...002, not 001 again.
INSERT INTO code_counters (counter_key, year_code, last_number) VALUES ('ADV', @yy, 1)
ON DUPLICATE KEY UPDATE last_number = GREATEST(last_number, 1);

INSERT IGNORE INTO user_credentials (email, password_hash, access_level)
VALUES ('adviser@bioloop.test', '$2y$12$H.8RdejgVwOFJ.EaIhypvO/bBTn9asFPWlnyt0OZ/fJyET9IGOb6y', 'adviser');

INSERT IGNORE INTO adviser_accounts (credential_id, account_code, first_name, last_name, affiliation_id)
SELECT c.credential_id, CONCAT('ADV-CI', @yy, '001'), 'Crisostomo', 'Ibarra', f.affiliation_id
  FROM user_credentials c
  JOIN affiliation f ON f.access_level = 'adviser' AND f.affiliation_name = 'Lab Adviser'
 WHERE c.email = 'adviser@bioloop.test';
