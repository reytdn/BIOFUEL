-- BioLoop - deposits, pickups, donor portal and operator portal tables.
-- Run AFTER schema.sql and auth.sql. Safe to re-run.
--
-- HOW A DEPOSIT WORKS
--   deposit        what the bin's sensor detected: a volume at a time, in one bin. Raw data.
--                  donor_id stays NULL until an operator verifies it and links it to a donor.
--   donor_deposit  what a donor did at the bin: scanned its QR code (then poured). It waits as 'pending'
--                  until an operator matches it with a detected deposit and verifies it. The volume and the
--                  time of a verified deposit are read from the linked `deposit` row, never stored twice.
--                  `bin_id` and `scanned_at` stay here on purpose: a scan exists before the sensor reading does,
--                  and the operator needs them to find the matching detection.

SET NAMES utf8mb4;
USE bioloop;

-- ---------------------------------------------------------------
-- DEPOSIT: raw sensor detections
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS deposit (
    deposit_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    bin_id         INT UNSIGNED NOT NULL,
    donor_id       INT UNSIGNED NULL,                      -- NULL = not linked to a donor yet (affiliation comes from the donor)
    deposit_volume DECIMAL(7,2) NOT NULL,                  -- litres detected
    deposit_weight DECIMAL(8,2) GENERATED ALWAYS AS (ROUND(deposit_volume * 0.915, 2)) STORED,
    deposited_at   DATETIME     NOT NULL,                  -- when the sensor detected it
    PRIMARY KEY (deposit_id),
    KEY idx_deposit_bin_time (bin_id, deposited_at),
    KEY idx_deposit_donor (donor_id),
    CONSTRAINT fk_deposit_bin   FOREIGN KEY (bin_id)   REFERENCES bin (bin_id),
    CONSTRAINT fk_deposit_donor FOREIGN KEY (donor_id) REFERENCES donor_accounts (credential_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- DONOR_DEPOSIT: a donor's QR scan and the operator's verification of it
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS donor_deposit (
    entry_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    entry_code  VARCHAR(15)  NOT NULL,                     -- natural key, DEP-26-000001
    donor_id    INT UNSIGNED NOT NULL,
    bin_id      INT UNSIGNED NOT NULL,                     -- the bin whose QR code was scanned
    scanned_at  DATETIME     NOT NULL,                     -- when the QR code was scanned
    status      ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
    deposit_id  INT UNSIGNED NULL,                         -- the detected deposit this scan was matched with (set on verification)
    points      INT UNSIGNED NULL,                         -- BioPoints credited on verification
    reviewed_at DATETIME     NULL,
    reviewed_by INT UNSIGNED NULL,                         -- the operator
    PRIMARY KEY (entry_id),
    UNIQUE KEY uq_dd_code (entry_code),
    UNIQUE KEY uq_dd_deposit (deposit_id),                 -- a detected deposit can be claimed by one scan only
    KEY ix_dd_donor (donor_id, scanned_at),
    KEY ix_dd_status (status, scanned_at),
    CONSTRAINT fk_dd_donor    FOREIGN KEY (donor_id)    REFERENCES donor_accounts (credential_id),
    CONSTRAINT fk_dd_bin      FOREIGN KEY (bin_id)      REFERENCES bin (bin_id),
    CONSTRAINT fk_dd_deposit  FOREIGN KEY (deposit_id)  REFERENCES deposit (deposit_id) ON DELETE SET NULL,
    CONSTRAINT fk_dd_reviewer FOREIGN KEY (reviewed_by) REFERENCES operator_accounts (credential_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- PICKUP_REQUEST: every collection from a bin. Admins and operators can request one;
-- an operator logging a pickup either completes the open request for that bin or creates one already 'collected'.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pickup_request (
    pickup_id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pickup_code             VARCHAR(12)  NOT NULL,         -- natural key, PU-26-0001
    pickup_bin_id           INT UNSIGNED NOT NULL,
    pickup_requester_id     INT UNSIGNED NOT NULL,         -- the admin or operator who asked (user_credentials)
    pickup_status           ENUM('scheduled','en_route','collected','missed') NOT NULL DEFAULT 'scheduled',
    pickup_priority         ENUM('standard','high','urgent') NOT NULL DEFAULT 'standard',
    pickup_instructions     TEXT         NULL,
    pickup_load_volume      DECIMAL(7,2) NULL,             -- bin volume (L) at the moment of request
    pickup_load_weight      DECIMAL(8,2) GENERATED ALWAYS AS (ROUND(pickup_load_volume * 0.915, 2)) STORED,
    pickup_requested_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    pickup_scheduled_time   DATETIME     NOT NULL,         -- preferred collection time
    pickup_enroute_time     DATETIME     NULL,
    pickup_collected_time   DATETIME     NULL,
    pickup_collected_by     INT UNSIGNED NULL,             -- the operator who emptied the bin
    pickup_collected_volume DECIMAL(7,2) NULL,             -- litres actually taken out
    pickup_delivered_time   DATETIME     NULL,
    PRIMARY KEY (pickup_id),
    UNIQUE KEY uq_pickup_code (pickup_code),
    KEY idx_pickup_bin_status (pickup_bin_id, pickup_status),
    KEY idx_pickup_collected (pickup_collected_time),
    CONSTRAINT fk_pickup_bin       FOREIGN KEY (pickup_bin_id)       REFERENCES bin (bin_id),
    CONSTRAINT fk_pickup_requester FOREIGN KEY (pickup_requester_id) REFERENCES user_credentials (credential_id),
    CONSTRAINT fk_pickup_collector FOREIGN KEY (pickup_collected_by) REFERENCES operator_accounts (credential_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- Rewards and points
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS reward (
    reward_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reward_name VARCHAR(80)  NOT NULL,
    description VARCHAR(160) NULL,
    cost        INT UNSIGNED NOT NULL,
    stock       INT UNSIGNED NULL COMMENT 'NULL = unlimited',
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    updated_at  DATETIME     NULL,
    updated_by  INT UNSIGNED NULL,                         -- the admin
    PRIMARY KEY (reward_id),
    UNIQUE KEY uq_reward_name (reward_name)
) ENGINE=InnoDB;

INSERT IGNORE INTO reward (reward_name, description, cost) VALUES
('₱50 GCash',                   'Redeem with BioPoints', 100),
('Cooking Oil Voucher',         'Redeem with BioPoints', 150),
('Rice Voucher',                'Redeem with BioPoints', 200),
('Grocery Package',             'Redeem with BioPoints', 250),
('Electric Bill Assistance',    'Redeem with BioPoints', 500),
('Community Recognition Award', 'Redeem with BioPoints', 1000);

-- Every BioPoint change is one row. A donor's balance is the SUM of delta.
CREATE TABLE IF NOT EXISTS point_ledger (
    ledger_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    donor_id   INT UNSIGNED NOT NULL,
    delta      INT          NOT NULL,
    reason     VARCHAR(120) NOT NULL,
    reference  VARCHAR(30)  NOT NULL,                      -- the deposit code (DEP-26-000001), claim code, REF-... or ADJ-...
    created_at DATETIME     NOT NULL,
    PRIMARY KEY (ledger_id),
    UNIQUE KEY uq_ledger_reference (reference),            -- one deposit can never be credited twice
    KEY ix_ledger_donor (donor_id, created_at),
    CONSTRAINT fk_ledger_donor FOREIGN KEY (donor_id) REFERENCES donor_accounts (credential_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notification (
    notification_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    donor_id        INT UNSIGNED NOT NULL,
    kind            ENUM('points','deposits','rewards') NOT NULL,
    title           VARCHAR(120) NOT NULL,
    body            VARCHAR(255) NOT NULL,
    created_at      DATETIME     NOT NULL,
    read_at         DATETIME     NULL,
    PRIMARY KEY (notification_id),
    KEY ix_notif_donor (donor_id, created_at),
    CONSTRAINT fk_notif_donor FOREIGN KEY (donor_id) REFERENCES donor_accounts (credential_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS donor_alert_setting (
    donor_id         INT UNSIGNED NOT NULL,
    sms              TINYINT(1)   NOT NULL DEFAULT 1,
    in_app           TINYINT(1)   NOT NULL DEFAULT 1,
    reward_reminders TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (donor_id),
    CONSTRAINT fk_alert_donor FOREIGN KEY (donor_id) REFERENCES donor_accounts (credential_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- Operator portal: batches and deliveries
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS batch (
    batch_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    batch_code VARCHAR(13)  NOT NULL,                      -- natural key, UCO-26-0001
    liters     DECIMAL(8,2) NOT NULL,
    stage      TINYINT UNSIGNED NOT NULL DEFAULT 0,        -- index into BATCH_STAGES (includes/operator.php)
    ffa_pct    DECIMAL(5,2) NULL,                          -- FFA titration result
    created_by INT UNSIGNED NOT NULL,                      -- the operator
    created_at DATETIME     NOT NULL,
    updated_at DATETIME     NOT NULL,
    PRIMARY KEY (batch_id),
    UNIQUE KEY uq_batch_code (batch_code),
    CONSTRAINT fk_batch_operator FOREIGN KEY (created_by) REFERENCES operator_accounts (credential_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS delivery_order (
    delivery_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    delivery_code  VARCHAR(13)  NOT NULL,                  -- natural key, DEL-26-0001
    destination    VARCHAR(100) NOT NULL,
    liters         DECIMAL(8,2) NOT NULL,
    status         ENUM('scheduled','in_transit','delivered') NOT NULL DEFAULT 'scheduled',
    scheduled_date DATE         NOT NULL,
    delivered_at   DATETIME     NULL,
    created_by     INT UNSIGNED NOT NULL,                  -- the operator
    PRIMARY KEY (delivery_id),
    UNIQUE KEY uq_delivery_code (delivery_code),
    KEY ix_delivery_status (status, scheduled_date),
    CONSTRAINT fk_delivery_operator FOREIGN KEY (created_by) REFERENCES operator_accounts (credential_id)
) ENGINE=InnoDB;
