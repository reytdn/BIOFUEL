-- BioLoop - Admin "Donor Reward System" tables.
-- Run AFTER portal.sql. Safe to re-run.
--
--   reward_claim  every redemption, so the admin can mark it Claimed / Cancelled
--   reward_tier   Bronze / Silver / Gold thresholds the admin can edit
--   app_setting   key/value settings; holds the editable points-per-liter rule
--   v_donor_rewards  one row per donor: balance, points earned, liters, deposits, tier

SET NAMES utf8mb4;
USE bioloop;

-- pending   = donor redeemed, admin has not handed it over yet
-- claimed   = admin marked it handed over
-- cancelled = admin cancelled it; the points go back to the donor (ledger row REF-<code>)
CREATE TABLE IF NOT EXISTS reward_claim (
    claim_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    claim_code  VARCHAR(30)  NOT NULL,                    -- natural key; same code as the point_ledger row, e.g. BL-1A2B3C4D
    donor_id    INT UNSIGNED NOT NULL,
    reward_id   INT UNSIGNED NOT NULL,
    reward_name VARCHAR(80)  NOT NULL,                    -- copied, so history survives a rename
    cost        INT UNSIGNED NOT NULL,                    -- copied, so history survives a price change
    status      ENUM('pending','claimed','cancelled') NOT NULL DEFAULT 'pending',
    created_at  DATETIME     NOT NULL,
    handled_at  DATETIME     NULL,
    handled_by  INT UNSIGNED NULL,                        -- the admin
    PRIMARY KEY (claim_id),
    UNIQUE KEY uq_claim_code (claim_code),
    KEY ix_claim_status (status, created_at),
    KEY ix_claim_donor (donor_id, created_at),
    CONSTRAINT fk_claim_donor   FOREIGN KEY (donor_id)   REFERENCES donor_accounts (credential_id),
    CONSTRAINT fk_claim_reward  FOREIGN KEY (reward_id)  REFERENCES reward (reward_id),
    CONSTRAINT fk_claim_handler FOREIGN KEY (handled_by) REFERENCES admin_accounts (credential_id)
) ENGINE=InnoDB;

-- tier = lifetime points earned (refunds are not counted as earned)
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

CREATE TABLE IF NOT EXISTS app_setting (
    setting_key   VARCHAR(40)  NOT NULL,
    setting_value VARCHAR(255) NOT NULL,
    updated_at    DATETIME     NULL,
    updated_by    INT UNSIGNED NULL,                      -- the admin
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB;

INSERT IGNORE INTO app_setting (setting_key, setting_value) VALUES ('points_per_liter', '10');

-- One row per donor (used by the admin page and handy in phpMyAdmin).
-- Verified liters come from the detected deposit each verified scan is linked to.
CREATE OR REPLACE VIEW v_donor_rewards AS
SELECT a.credential_id                         AS donor_id,
       a.account_code                          AS donor_code,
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
  JOIN user_credentials u ON u.credential_id = a.credential_id
  LEFT JOIN (SELECT p.donor_id,
                    SUM(p.delta) AS balance,
                    SUM(CASE WHEN p.delta > 0 AND t.counts_as_earned = 1 THEN p.delta ELSE 0 END) AS earned
               FROM point_ledger p JOIN ledger_entry_type t ON t.type_id = p.type_id GROUP BY p.donor_id) b ON b.donor_id = a.credential_id
  LEFT JOIN (SELECT dd.donor_id, SUM(x.deposit_volume) AS liters, COUNT(*) AS deposits
               FROM donor_deposit dd JOIN deposit x ON x.deposit_id = dd.deposit_id
              WHERE dd.status = 'verified' GROUP BY dd.donor_id) d ON d.donor_id = a.credential_id;
