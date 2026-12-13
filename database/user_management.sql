-- BioLoop - User Management module + operator pickup requests.
-- Run AFTER auth.sql and portal.sql. Safe to re-run.
--
--   user_credentials            + must_change_password, password_changed_at, session_version
--   password_reset_requests     + 'dismissed' status, handled_by
--   account_events              audit log shown in User Management > Activity
--   pickup_request              requester may now be any account (admin or operator), not only an admin

USE bioloop;

-- ---------------------------------------------------------------
-- 1. user_credentials: forced password change + "sign out everywhere"
--    session_version goes up whenever a password is reset or changed; sessions
--    that carry an older number are signed out on their next request.
-- ---------------------------------------------------------------
SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_credentials' AND COLUMN_NAME = 'must_change_password');
SET @sql = IF(@c = 0, 'ALTER TABLE user_credentials ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_credentials' AND COLUMN_NAME = 'password_changed_at');
SET @sql = IF(@c = 0, 'ALTER TABLE user_credentials ADD COLUMN password_changed_at DATETIME NULL', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_credentials' AND COLUMN_NAME = 'session_version');
SET @sql = IF(@c = 0, 'ALTER TABLE user_credentials ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------
-- 2. Password requests: an admin can dismiss one, and we record who handled it
-- ---------------------------------------------------------------
ALTER TABLE password_reset_requests
    MODIFY status ENUM('pending','done','dismissed') NOT NULL DEFAULT 'pending';

SET @c = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'password_reset_requests' AND COLUMN_NAME = 'handled_by');
SET @sql = IF(@c = 0, 'ALTER TABLE password_reset_requests ADD COLUMN handled_by VARCHAR(12) NULL', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ---------------------------------------------------------------
-- 3. Audit log. No foreign keys on purpose: history must survive whatever happens to the accounts.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS account_events (
    event_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    account_id VARCHAR(12)  NULL,                 -- who it happened to (NULL for a rejected request)
    actor_id   VARCHAR(12)  NULL,                 -- the admin who did it (NULL = the person themselves)
    event_type VARCHAR(30)  NOT NULL,             -- account_created, request_approved, request_rejected, password_reset,
                                                  -- password_changed, reset_dismissed, deactivated, reactivated, unlocked, profile_updated
    detail     VARCHAR(255) NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (event_id),
    KEY ix_events_time (created_at),
    KEY ix_events_account (account_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- 4. Pickup requests can be made by operators too: the requester now points at
--    user_credentials (any role) instead of admin_accounts. The application only
--    lets admins and operators create requests.
-- ---------------------------------------------------------------
SET @fk = (
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'pickup_request'
       AND CONSTRAINT_NAME = 'fk_pickup_requester' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql = IF(@fk > 0, 'ALTER TABLE pickup_request DROP FOREIGN KEY fk_pickup_requester', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

ALTER TABLE pickup_request
    ADD CONSTRAINT fk_pickup_requester FOREIGN KEY (pickup_requester_id) REFERENCES user_credentials (account_id);
