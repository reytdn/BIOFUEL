-- BioLoop - deposits, pickups, donor portal and operator portal tables.
-- Run AFTER schema.sql and auth.sql. Safe to re-run.
-- Normalized (see NORMALIZATION.md): every fact is stored once. Lookup tables: batch_stage, ledger_entry_type, recipient.
--
-- HOW A DEPOSIT WORKS
--   deposit        what the bin's sensor detected: a volume at a time, in one bin. Raw data.
--                  Who poured it is NOT stored here: it is the donor_deposit row that points at this deposit.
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
    deposit_volume DECIMAL(7,2) NOT NULL,                  -- litres detected
    deposit_weight DECIMAL(8,2) GENERATED ALWAYS AS (ROUND(deposit_volume * 0.915, 2)) STORED,
    deposited_at   DATETIME     NOT NULL,                  -- when the sensor detected it
    PRIMARY KEY (deposit_id),
    KEY idx_deposit_bin_time (bin_id, deposited_at),
    CONSTRAINT fk_deposit_bin FOREIGN KEY (bin_id) REFERENCES bin (bin_id)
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
    pickup_collected_weight DECIMAL(8,2) GENERATED ALWAYS AS (ROUND(pickup_collected_volume * 0.915, 2)) STORED,
    pickup_note             VARCHAR(255) NULL,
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
-- What kind of ledger row it is, and whether it counts toward a donor's tier ("earned").
-- Stored once here, so no code has to guess the kind from the look of a reference code.
CREATE TABLE IF NOT EXISTS ledger_entry_type (
    type_id           TINYINT UNSIGNED NOT NULL,
    type_name         VARCHAR(20) NOT NULL,
    counts_as_earned  TINYINT(1)  NOT NULL,
    PRIMARY KEY (type_id),
    UNIQUE KEY uq_ledger_type_name (type_name)
) ENGINE=InnoDB;

INSERT IGNORE INTO ledger_entry_type (type_id, type_name, counts_as_earned) VALUES
(1, 'deposit',    1),   -- points for a verified deposit
(2, 'redemption', 0),   -- points spent on a reward
(3, 'refund',     0),   -- points returned when an admin cancels a redemption (not "earned")
(4, 'adjustment', 1);   -- manual admin change (only a positive one counts as earned)

-- Every BioPoint change is one row. A donor's balance is the SUM of delta.
CREATE TABLE IF NOT EXISTS point_ledger (
    ledger_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    donor_id   INT UNSIGNED NOT NULL,
    type_id    TINYINT UNSIGNED NOT NULL,
    delta      INT          NOT NULL,
    reason     VARCHAR(120) NOT NULL,
    reference  VARCHAR(30)  NOT NULL,                      -- the code of the deposit (DEP-26-000001) or claim (BL-...) it belongs to; REF-/ADJ- for the rest
    created_at DATETIME     NOT NULL,
    PRIMARY KEY (ledger_id),
    UNIQUE KEY uq_ledger_reference (reference),            -- one deposit can never be credited twice
    KEY ix_ledger_donor (donor_id, created_at),
    CONSTRAINT fk_ledger_donor FOREIGN KEY (donor_id) REFERENCES donor_accounts (credential_id),
    CONSTRAINT fk_ledger_type  FOREIGN KEY (type_id)  REFERENCES ledger_entry_type (type_id)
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
-- The stages a batch moves through, in order. Stored once; the pages read their names from here.
CREATE TABLE IF NOT EXISTS batch_stage (
    stage_no   TINYINT UNSIGNED NOT NULL,
    stage_name VARCHAR(30)      NOT NULL,
    PRIMARY KEY (stage_no),
    UNIQUE KEY uq_stage_name (stage_name)
) ENGINE=InnoDB;

INSERT IGNORE INTO batch_stage (stage_no, stage_name) VALUES
(0, 'Intake'), (1, 'Pretreatment'), (2, 'FFA screening'), (3, 'Reaction'), (4, 'Purification'), (5, 'QC and blending'), (6, 'Released');

-- The FFA result is not kept here: it is the latest feedstock test of the batch (view v_batch_ffa).
CREATE TABLE IF NOT EXISTS batch (
    batch_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    batch_code VARCHAR(13)  NOT NULL,                      -- natural key, UCO-26-0001
    liters     DECIMAL(8,2) NOT NULL,
    stage      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NOT NULL,                      -- the operator
    created_at DATETIME     NOT NULL,
    updated_at DATETIME     NOT NULL,
    PRIMARY KEY (batch_id),
    UNIQUE KEY uq_batch_code (batch_code),
    CONSTRAINT fk_batch_operator FOREIGN KEY (created_by) REFERENCES operator_accounts (credential_id),
    CONSTRAINT fk_batch_stage    FOREIGN KEY (stage)      REFERENCES batch_stage (stage_no)
) ENGINE=InnoDB;

-- Where a delivery goes. The hub receives inbound orders; pilot recipients receive outbound ones.
CREATE TABLE IF NOT EXISTS recipient (
    recipient_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    recipient_name VARCHAR(100) NOT NULL,
    recipient_type ENUM('hub','pilot') NOT NULL,
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (recipient_id),
    UNIQUE KEY uq_recipient_name (recipient_name)
) ENGINE=InnoDB;

INSERT IGNORE INTO recipient (recipient_name, recipient_type) VALUES
('Processing hub', 'hub'), ('Barangay generator set', 'pilot'), ('Farm cooperative', 'pilot');

-- A delivery order is the trip itself: type, recipient, date and status. WHAT it carries is in the two
-- associative tables below (delivery_bin for inbound, delivery_batch for outbound), so one order can carry
-- several bins or several released batches, and a bin or batch can appear in several orders over time.
-- The order's litres are the sum of its lines (view v_delivery_total), not a second copy of the same number.
CREATE TABLE IF NOT EXISTS delivery_order (
    delivery_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    delivery_code  VARCHAR(13)  NOT NULL,                  -- natural key, DEL-26-0001
    order_type     ENUM('inbound','outbound') NOT NULL DEFAULT 'outbound',   -- inbound = bins to hub, outbound = released batches to a pilot recipient
    recipient_id   INT UNSIGNED NOT NULL,
    status         ENUM('scheduled','in_transit','delivered') NOT NULL DEFAULT 'scheduled',
    scheduled_date DATE         NOT NULL,
    in_transit_at  DATETIME     NULL,
    delivered_at   DATETIME     NULL,                      -- inbound: arrival at the hub. outbound: the recipient confirmed
    created_by     INT UNSIGNED NOT NULL,                  -- the operator or admin who created the order
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (delivery_id),
    UNIQUE KEY uq_delivery_code (delivery_code),
    KEY ix_delivery_status (status, scheduled_date),
    CONSTRAINT fk_delivery_creator   FOREIGN KEY (created_by)   REFERENCES user_credentials (credential_id),
    CONSTRAINT fk_delivery_recipient FOREIGN KEY (recipient_id) REFERENCES recipient (recipient_id)
) ENGINE=InnoDB;

-- ASSOCIATIVE ENTITY  delivery_order <-> bin   (inbound: which bins an order collects, and how much from each)
CREATE TABLE IF NOT EXISTS delivery_bin (
    delivery_id INT UNSIGNED NOT NULL,
    bin_id      INT UNSIGNED NOT NULL,
    liters      DECIMAL(8,2) NOT NULL,                     -- the oil to move from this bin on this order
    PRIMARY KEY (delivery_id, bin_id),
    KEY ix_delivery_bin_bin (bin_id),
    CONSTRAINT fk_dbin_delivery FOREIGN KEY (delivery_id) REFERENCES delivery_order (delivery_id) ON DELETE CASCADE,
    CONSTRAINT fk_dbin_bin      FOREIGN KEY (bin_id)      REFERENCES bin (bin_id)
) ENGINE=InnoDB;

-- ASSOCIATIVE ENTITY  delivery_order <-> batch   (outbound: which released batches an order delivers)
CREATE TABLE IF NOT EXISTS delivery_batch (
    delivery_id INT UNSIGNED NOT NULL,
    batch_id    INT UNSIGNED NOT NULL,
    liters      DECIMAL(8,2) NOT NULL,                     -- the volume of this batch on this order
    PRIMARY KEY (delivery_id, batch_id),
    KEY ix_delivery_batch_batch (batch_id),
    CONSTRAINT fk_dbat_delivery FOREIGN KEY (delivery_id) REFERENCES delivery_order (delivery_id) ON DELETE CASCADE,
    CONSTRAINT fk_dbat_batch    FOREIGN KEY (batch_id)    REFERENCES batch (batch_id)
) ENGINE=InnoDB;

/* ---------- Operator portal: sources, tests, team inbox, activity ---------- */

-- ASSOCIATIVE ENTITY  batch <-> pickup_request
-- A batch is made from many collections, and the oil of one collection can be split across batches, so this is
-- many-to-many. `liters` is how much of that pickup went into that batch. It replaces both the old batch_source
-- table (bin litres, which were the same pickup litres added up) and pickup_batch_id (a one-batch pointer).
-- The source bins of a batch are found through the pickup (view v_batch_source), so they are never stored twice.
CREATE TABLE IF NOT EXISTS batch_pickup (
    batch_id  INT UNSIGNED NOT NULL,
    pickup_id INT UNSIGNED NOT NULL,
    liters    DECIMAL(8,2) NOT NULL,
    PRIMARY KEY (batch_id, pickup_id),
    KEY ix_batch_pickup_pickup (pickup_id),
    CONSTRAINT fk_bp_batch  FOREIGN KEY (batch_id)  REFERENCES batch (batch_id) ON DELETE CASCADE,
    CONSTRAINT fk_bp_pickup FOREIGN KEY (pickup_id) REFERENCES pickup_request (pickup_id)
) ENGINE=InnoDB;

-- ASSOCIATIVE ENTITY  batch <-> batch_stage
-- Every batch passes through many stages and every stage holds many batches. One row = the moment a batch entered
-- a stage and who moved it (an operator, or the admin for Released). batch.stage stays as the current stage.
CREATE TABLE IF NOT EXISTS batch_stage_log (
    batch_id   INT UNSIGNED     NOT NULL,
    stage_no   TINYINT UNSIGNED NOT NULL,
    entered_at DATETIME         NOT NULL,
    entered_by INT UNSIGNED     NULL,                      -- user_credentials: operator or admin
    PRIMARY KEY (batch_id, stage_no),
    KEY ix_stage_log_stage (stage_no),
    CONSTRAINT fk_bsl_batch FOREIGN KEY (batch_id) REFERENCES batch (batch_id) ON DELETE CASCADE,
    CONSTRAINT fk_bsl_stage FOREIGN KEY (stage_no) REFERENCES batch_stage (stage_no),
    CONSTRAINT fk_bsl_user  FOREIGN KEY (entered_by) REFERENCES user_credentials (credential_id)
) ENGINE=InnoDB;

-- One row per test. A feedstock test is created as 'pending' when a batch reaches FFA screening
-- and is filled in by the operator. The screening outcome is worked out in includes/tests.php.
-- One row per test, whatever its kind. What was measured lives in the table of that kind below, so no column is
-- empty just because it belongs to another kind of test. A feedstock test starts 'pending' (no feedstock_test row yet).
CREATE TABLE IF NOT EXISTS test_result (
    test_id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    test_code           VARCHAR(13)  NOT NULL,             -- natural key, TEST-26-0001
    batch_id            INT UNSIGNED NOT NULL,
    stage               ENUM('feedstock','b100','blend') NOT NULL,
    outcome             ENUM('pending','pass','acid_step','quarantine','fail') NOT NULL DEFAULT 'pending',   -- the screening decision made when it was saved
    notes               VARCHAR(255) NULL,
    entered_by          INT UNSIGNED NULL,                 -- NULL while pending
    entered_at          DATETIME     NULL,
    review_requested_at DATETIME     NULL,                 -- operator asked for a technical review
    created_at          DATETIME     NOT NULL,
    PRIMARY KEY (test_id),
    UNIQUE KEY uq_test_code (test_code),
    KEY ix_test_batch (batch_id, stage),
    CONSTRAINT fk_test_batch    FOREIGN KEY (batch_id)   REFERENCES batch (batch_id),
    CONSTRAINT fk_test_operator FOREIGN KEY (entered_by) REFERENCES operator_accounts (credential_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS feedstock_test (
    test_id    INT UNSIGNED NOT NULL,
    ffa_pct    DECIMAL(5,2) NOT NULL,                      -- free fatty acid, %
    water_pct  DECIMAL(5,3) NULL,
    acid_value DECIMAL(5,2) NULL,                          -- mg KOH/g (about 2 x FFA unless typed in)
    visual     ENUM('clear','cloudy','dark') NULL,
    PRIMARY KEY (test_id),
    CONSTRAINT fk_feedstock_test FOREIGN KEY (test_id) REFERENCES test_result (test_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS b100_test (
    test_id     INT UNSIGNED NOT NULL,
    viscosity   DECIMAL(5,2) NOT NULL,                     -- mm2/s at 40 C
    flash_point DECIMAL(5,1) NOT NULL,                     -- degrees C
    PRIMARY KEY (test_id),
    CONSTRAINT fk_b100_test FOREIGN KEY (test_id) REFERENCES test_result (test_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS blend_test (
    test_id      INT UNSIGNED NOT NULL,
    blend_target TINYINT UNSIGNED NOT NULL,                -- 33 means B33
    blend_ratio  DECIMAL(5,2) NOT NULL,                    -- measured biodiesel share, %
    PRIMARY KEY (test_id),
    CONSTRAINT fk_blend_test FOREIGN KEY (test_id) REFERENCES test_result (test_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- The operators' shared inbox (bins, batches, tests, deliveries). 'ref' stops the same alert being created twice.
CREATE TABLE IF NOT EXISTS team_notification (
    notification_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    kind            ENUM('bins','batches','tests','deliveries') NOT NULL,
    title           VARCHAR(120) NOT NULL,
    body            VARCHAR(255) NOT NULL,
    ref             VARCHAR(60)  NOT NULL,
    created_at      DATETIME     NOT NULL,
    PRIMARY KEY (notification_id),
    UNIQUE KEY uq_team_notif_ref (ref),
    KEY ix_team_notif_time (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS team_notification_read (
    notification_id INT UNSIGNED NOT NULL,
    operator_id     INT UNSIGNED NOT NULL,
    read_at         DATETIME     NOT NULL,
    PRIMARY KEY (notification_id, operator_id),
    CONSTRAINT fk_tnr_notif    FOREIGN KEY (notification_id) REFERENCES team_notification (notification_id) ON DELETE CASCADE,
    CONSTRAINT fk_tnr_operator FOREIGN KEY (operator_id)     REFERENCES operator_accounts (credential_id)
) ENGINE=InnoDB;

-- "My activity log": what each operator logged.
CREATE TABLE IF NOT EXISTS operator_activity (
    activity_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    operator_id INT UNSIGNED NOT NULL,
    kind        ENUM('pickups','batches','tests','orders') NOT NULL,
    title       VARCHAR(120) NOT NULL,
    detail      VARCHAR(255) NOT NULL,
    created_at  DATETIME     NOT NULL,
    PRIMARY KEY (activity_id),
    KEY ix_activity_operator (operator_id, created_at),
    CONSTRAINT fk_activity_operator FOREIGN KEY (operator_id) REFERENCES operator_accounts (credential_id)
) ENGINE=InnoDB;

/* ---------- Views: put the split data back together for the pages ---------- */

-- A test with whatever was measured, one flat row (columns that do not apply to its kind are NULL).
CREATE OR REPLACE VIEW v_test_detail AS
SELECT t.*, f.ffa_pct, f.water_pct, f.acid_value, f.visual, b.viscosity, b.flash_point, bl.blend_target, bl.blend_ratio
  FROM test_result t
  LEFT JOIN feedstock_test f ON f.test_id = t.test_id
  LEFT JOIN b100_test b      ON b.test_id = t.test_id
  LEFT JOIN blend_test bl    ON bl.test_id = t.test_id;

-- A batch's FFA is its latest entered feedstock test.
CREATE OR REPLACE VIEW v_batch_ffa AS
SELECT t.batch_id, f.ffa_pct
  FROM test_result t JOIN feedstock_test f ON f.test_id = t.test_id
 WHERE t.test_id = (SELECT MAX(t2.test_id) FROM test_result t2 JOIN feedstock_test f2 ON f2.test_id = t2.test_id WHERE t2.batch_id = t.batch_id);

-- Source bins of a batch: its pickups added up per bin.
CREATE OR REPLACE VIEW v_batch_source AS
SELECT bp.batch_id, pr.pickup_bin_id AS bin_id, SUM(bp.liters) AS liters
  FROM batch_pickup bp JOIN pickup_request pr ON pr.pickup_id = bp.pickup_id
 GROUP BY bp.batch_id, pr.pickup_bin_id;

-- Litres of a delivery order: the sum of what it carries.
CREATE OR REPLACE VIEW v_delivery_total AS
SELECT d.delivery_id,
       COALESCE((SELECT SUM(liters) FROM delivery_bin   WHERE delivery_id = d.delivery_id), 0) +
       COALESCE((SELECT SUM(liters) FROM delivery_batch WHERE delivery_id = d.delivery_id), 0) AS liters
  FROM delivery_order d;
