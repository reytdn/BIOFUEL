-- BioLoop - Individual sign-ups, contact numbers and the first-login email code.
-- Run LAST (after migrate_admin_testing.sql on a fresh install, or once on your existing database). Safe to re-run.
-- Accounts that already exist are NOT asked for a code: only accounts approved or added from now on.

USE bioloop;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'affiliation' AND COLUMN_NAME = 'category');
SET @sql = IF(@c = 0, 'ALTER TABLE affiliation ADD COLUMN category ENUM(''individual'',''school'',''restaurant'',''stall'') NULL', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

INSERT IGNORE INTO affiliation (access_level, affiliation_name, sort_order) VALUES ('donor', 'Individual', 0);
UPDATE affiliation SET category = 'individual' WHERE access_level = 'donor' AND affiliation_name = 'Individual';
UPDATE affiliation SET category = 'school'     WHERE access_level = 'donor' AND affiliation_name = 'NU Canteen' AND category IS NULL;
UPDATE affiliation SET category = 'restaurant' WHERE access_level = 'donor' AND affiliation_name LIKE 'Restaurant %' AND category IS NULL;
UPDATE affiliation SET category = 'stall'      WHERE access_level = 'donor' AND affiliation_name LIKE 'Stall %' AND category IS NULL;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'donor_accounts' AND COLUMN_NAME = 'contact_number');
SET @sql = IF(@c = 0, 'ALTER TABLE donor_accounts ADD COLUMN contact_number VARCHAR(20) NULL', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'access_requests' AND COLUMN_NAME = 'contact_number');
SET @sql = IF(@c = 0, 'ALTER TABLE access_requests ADD COLUMN contact_number VARCHAR(20) NULL', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_credentials' AND COLUMN_NAME = 'needs_code');
SET @sql = IF(@c = 0, 'ALTER TABLE user_credentials ADD COLUMN needs_code TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- One live code per account. Only its hash is stored.
CREATE TABLE IF NOT EXISTS login_codes (
    credential_id INT UNSIGNED NOT NULL,
    code_hash     VARCHAR(255) NOT NULL,
    sent_at       DATETIME     NOT NULL,
    expires_at    DATETIME     NOT NULL,
    attempts      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (credential_id),
    CONSTRAINT fk_code_credentials FOREIGN KEY (credential_id) REFERENCES user_credentials (credential_id) ON DELETE CASCADE
) ENGINE=InnoDB;
