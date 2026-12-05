-- BioLoop - donor and operator portal tables.
-- Run AFTER schema.sql and auth.sql. Safe to re-run.
-- Kate's tables are not changed. A donor's deposit waits in donor_deposit until an
-- operator verifies it; only then is a row written to `deposit` (which the admin
-- Bin Monitoring page reads), the bin volume goes up and BioPoints are credited.

SET NAMES utf8mb4;
USE bioloop;

CREATE TABLE IF NOT EXISTS donor_deposit (
    entry_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    donor_id     VARCHAR(12)  NOT NULL,
    bin_id       VARCHAR(10)  NOT NULL,
    liters       DECIMAL(7,2) NOT NULL,                  -- donor's estimate, replaced by the measured value on verification
    status       ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    points       INT UNSIGNED NULL,
    deposit_id   INT UNSIGNED NULL,                      -- the `deposit` row created on verification
    created_at   DATETIME     NOT NULL,
    reviewed_at  DATETIME     NULL,
    reviewed_by  VARCHAR(12)  NULL,                      -- operator_id
    PRIMARY KEY (entry_id),
    KEY ix_dd_donor (donor_id, created_at),
    KEY ix_dd_status (status, created_at),
    CONSTRAINT fk_dd_donor FOREIGN KEY (donor_id) REFERENCES donor_accounts (donor_id),
    CONSTRAINT fk_dd_bin FOREIGN KEY (bin_id) REFERENCES bin (bin_id),
    CONSTRAINT fk_dd_deposit FOREIGN KEY (deposit_id) REFERENCES deposit (deposit_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reward (
    reward_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reward_name VARCHAR(80)  NOT NULL,
    cost        INT UNSIGNED NOT NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (reward_id),
    UNIQUE KEY uq_reward_name (reward_name)
) ENGINE=InnoDB;

INSERT IGNORE INTO reward (reward_name, cost) VALUES
('₱50 GCash', 100),
('Cooking Oil Voucher', 150),
('Rice Voucher', 200),
('Grocery Package', 250),
('Electric Bill Assistance', 500),
('Community Recognition Award', 1000);

-- Every BioPoint change is one row. A donor's balance is the SUM of delta.
CREATE TABLE IF NOT EXISTS point_ledger (
    ledger_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    donor_id   VARCHAR(12)  NOT NULL,
    delta      INT          NOT NULL,
    reason     VARCHAR(120) NOT NULL,
    reference  VARCHAR(30)  NOT NULL,                    -- DEP-0001 or the claim code
    created_at DATETIME     NOT NULL,
    PRIMARY KEY (ledger_id),
    UNIQUE KEY uq_ledger_reference (reference),          -- one deposit can never be credited twice
    KEY ix_ledger_donor (donor_id, created_at),
    CONSTRAINT fk_ledger_donor FOREIGN KEY (donor_id) REFERENCES donor_accounts (donor_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notification (
    notification_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    donor_id        VARCHAR(12)  NOT NULL,
    kind            ENUM('points','deposits','rewards') NOT NULL,
    title           VARCHAR(120) NOT NULL,
    body            VARCHAR(255) NOT NULL,
    created_at      DATETIME     NOT NULL,
    read_at         DATETIME     NULL,
    PRIMARY KEY (notification_id),
    KEY ix_notif_donor (donor_id, created_at),
    CONSTRAINT fk_notif_donor FOREIGN KEY (donor_id) REFERENCES donor_accounts (donor_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS donor_alert_setting (
    donor_id         VARCHAR(12) NOT NULL,
    sms              TINYINT(1)  NOT NULL DEFAULT 1,
    in_app           TINYINT(1)  NOT NULL DEFAULT 1,
    reward_reminders TINYINT(1)  NOT NULL DEFAULT 1,
    PRIMARY KEY (donor_id),
    CONSTRAINT fk_alert_donor FOREIGN KEY (donor_id) REFERENCES donor_accounts (donor_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pickup_log (
    log_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    bin_id       VARCHAR(10)  NOT NULL,
    operator_id  VARCHAR(12)  NOT NULL,
    liters       DECIMAL(7,2) NOT NULL,                  -- what was in the bin when it was emptied
    collected_at DATETIME     NOT NULL,
    PRIMARY KEY (log_id),
    KEY ix_pickup_log_time (collected_at),
    CONSTRAINT fk_pl_bin FOREIGN KEY (bin_id) REFERENCES bin (bin_id),
    CONSTRAINT fk_pl_operator FOREIGN KEY (operator_id) REFERENCES operator_accounts (operator_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS batch (
    batch_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    liters     DECIMAL(8,2) NOT NULL,
    stage      TINYINT UNSIGNED NOT NULL DEFAULT 0,      -- index into BATCH_STAGES (includes/operator.php)
    ffa_pct    DECIMAL(5,2) NULL,                        -- FFA titration result
    created_by VARCHAR(12)  NOT NULL,
    created_at DATETIME     NOT NULL,
    updated_at DATETIME     NOT NULL,
    PRIMARY KEY (batch_id),
    CONSTRAINT fk_batch_operator FOREIGN KEY (created_by) REFERENCES operator_accounts (operator_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS delivery_order (
    delivery_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    destination    VARCHAR(100) NOT NULL,
    liters         DECIMAL(8,2) NOT NULL,
    status         ENUM('scheduled','in_transit','delivered') NOT NULL DEFAULT 'scheduled',
    scheduled_date DATE         NOT NULL,
    delivered_at   DATETIME     NULL,
    created_by     VARCHAR(12)  NOT NULL,
    PRIMARY KEY (delivery_id),
    KEY ix_delivery_status (status, scheduled_date),
    CONSTRAINT fk_delivery_operator FOREIGN KEY (created_by) REFERENCES operator_accounts (operator_id)
) ENGINE=InnoDB;
