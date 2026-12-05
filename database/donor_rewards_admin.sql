-- BioLoop - Admin "Donor Reward System" add-ons.
-- Run AFTER portal.sql (and after seed_portal.sql if you want the sample donors). Safe to re-run.
--
-- What this adds
--   reward        + description, stock (NULL = unlimited), updated_at, updated_by
--   reward_claim  every redemption, so the admin can see it and mark it Claimed / Cancelled
--   reward_tier   Bronze / Silver / Gold thresholds the admin can edit
--   app_setting   key/value settings; holds the editable points-per-liter rule
--   v_donor_rewards  one row per donor: balance, points earned, liters, deposits, tier

SET NAMES utf8mb4;
USE bioloop;

-- ---------------------------------------------------------------
-- 1. reward: new columns (each added only if missing, so re-running is harmless)
-- ---------------------------------------------------------------
SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE reward ADD COLUMN description VARCHAR(160) NULL AFTER reward_name', 'DO 0')
    FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reward' AND COLUMN_NAME = 'description');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE reward ADD COLUMN stock INT UNSIGNED NULL COMMENT ''NULL = unlimited'' AFTER cost', 'DO 0')
    FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reward' AND COLUMN_NAME = 'stock');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE reward ADD COLUMN updated_at DATETIME NULL', 'DO 0')
    FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reward' AND COLUMN_NAME = 'updated_at');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @sql = (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE reward ADD COLUMN updated_by VARCHAR(12) NULL', 'DO 0')
    FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reward' AND COLUMN_NAME = 'updated_by');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

UPDATE reward SET description = 'Redeem with BioPoints' WHERE description IS NULL;

-- ---------------------------------------------------------------
-- 2. reward_claim: one row per redemption.
--    pending   = donor redeemed, admin has not handed it over yet
--    claimed   = admin marked it handed over
--    cancelled = admin cancelled it; the points go back to the donor (ledger row REF-<code>)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS reward_claim (
    claim_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    claim_code  VARCHAR(30)  NOT NULL,                    -- same code as the point_ledger row, e.g. BL-1A2B3C4D
    donor_id    VARCHAR(12)  NOT NULL,
    reward_id   INT UNSIGNED NOT NULL,
    reward_name VARCHAR(80)  NOT NULL,                    -- copied, so history survives a rename
    cost        INT UNSIGNED NOT NULL,                    -- copied, so history survives a price change
    status      ENUM('pending','claimed','cancelled') NOT NULL DEFAULT 'pending',
    created_at  DATETIME     NOT NULL,
    handled_at  DATETIME     NULL,
    handled_by  VARCHAR(12)  NULL,                        -- admin account_id
    PRIMARY KEY (claim_id),
    UNIQUE KEY uq_claim_code (claim_code),
    KEY ix_claim_status (status, created_at),
    KEY ix_claim_donor (donor_id, created_at),
    CONSTRAINT fk_claim_donor  FOREIGN KEY (donor_id)  REFERENCES donor_accounts (donor_id),
    CONSTRAINT fk_claim_reward FOREIGN KEY (reward_id) REFERENCES reward (reward_id)
) ENGINE=InnoDB;

-- Redemptions made before this script existed (they only live in point_ledger) become pending claims.
INSERT IGNORE INTO reward_claim (claim_code, donor_id, reward_id, reward_name, cost, status, created_at)
SELECT p.reference, p.donor_id, r.reward_id, r.reward_name, -p.delta, 'pending', p.created_at
  FROM point_ledger p
  JOIN reward r ON p.reason = CONCAT('Redeemed ', r.reward_name)
 WHERE p.delta < 0 AND p.reference LIKE 'BL-%';

-- ---------------------------------------------------------------
-- 3. reward_tier: tier = lifetime points earned (refunds are not counted as earned)
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS reward_tier (
    tier_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tier_name  VARCHAR(30)  NOT NULL,
    min_points INT UNSIGNED NOT NULL,
    PRIMARY KEY (tier_id),
    UNIQUE KEY uq_tier_name (tier_name)
) ENGINE=InnoDB;

INSERT IGNORE INTO reward_tier (tier_name, min_points) VALUES
('Bronze', 0),
('Silver', 150),
('Gold',   200);

-- ---------------------------------------------------------------
-- 4. app_setting: the points rule is now edited by the admin instead of config.php
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS app_setting (
    setting_key   VARCHAR(40)  NOT NULL,
    setting_value VARCHAR(255) NOT NULL,
    updated_at    DATETIME     NULL,
    updated_by    VARCHAR(12)  NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB;

INSERT IGNORE INTO app_setting (setting_key, setting_value) VALUES ('points_per_liter', '10');

-- ---------------------------------------------------------------
-- 5. One row per donor (used by the admin page and handy in phpMyAdmin)
-- ---------------------------------------------------------------
CREATE OR REPLACE VIEW v_donor_rewards AS
SELECT a.donor_id,
       CONCAT(a.first_name, ' ', a.last_name)  AS donor_name,
       f.affiliation_name,
       u.email,
       COALESCE(b.balance, 0)                  AS balance,   -- points they can spend now
       COALESCE(b.earned, 0)                   AS earned,    -- points ever earned (decides the tier)
       COALESCE(d.liters, 0)                   AS liters,    -- verified liters
       COALESCE(d.deposits, 0)                 AS deposits,  -- verified deposits
       (SELECT t.tier_name FROM reward_tier t
         WHERE t.min_points <= COALESCE(b.earned, 0)
         ORDER BY t.min_points DESC LIMIT 1)   AS tier
  FROM donor_accounts a
  JOIN affiliation f      ON f.affiliation_id = a.affiliation_id
  JOIN user_credentials u ON u.account_id = a.donor_id
  LEFT JOIN (SELECT donor_id,
                    SUM(delta) AS balance,
                    SUM(CASE WHEN delta > 0 AND reference NOT LIKE 'REF-%' THEN delta ELSE 0 END) AS earned
               FROM point_ledger GROUP BY donor_id) b ON b.donor_id = a.donor_id
  LEFT JOIN (SELECT donor_id, SUM(liters) AS liters, COUNT(*) AS deposits
               FROM donor_deposit WHERE status = 'verified' GROUP BY donor_id) d ON d.donor_id = a.donor_id;

-- ---------------------------------------------------------------
-- 6. Show the donors that are currently added
-- ---------------------------------------------------------------
SELECT donor_id, donor_name, affiliation_name, email, balance, earned, liters, deposits, tier
  FROM v_donor_rewards
 ORDER BY donor_id;
