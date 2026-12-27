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
    pickup_status           ENUM('scheduled','en_route','collected','cancelled') NOT NULL DEFAULT 'scheduled',   -- 'late' is not a status: an open pickup past its planned time is late (worked out, never stored)
    pickup_priority         ENUM('standard','high','urgent') NOT NULL DEFAULT 'standard',
    pickup_instructions     TEXT         NULL,
    pickup_load_volume      DECIMAL(7,2) NULL,             -- bin volume (L) at the moment of request
    pickup_load_weight      DECIMAL(8,2) GENERATED ALWAYS AS (ROUND(pickup_load_volume * 0.915, 2)) STORED,
    -- A pickup has one timeline, in this order: requested -> scheduled for -> en route -> collected.
    -- (A pickup ends when the oil is collected. Moving oil afterwards is a batch, then a delivery.)
    pickup_requested_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,   -- when the request was made
    pickup_scheduled_time   DATETIME     NOT NULL,         -- when the collection is planned for (not when it happened)
    pickup_enroute_time     DATETIME     NULL,             -- when the collector set off
    pickup_collected_time   DATETIME     NULL,             -- when the bin was actually emptied
    pickup_collected_by     INT UNSIGNED NULL,             -- the operator who emptied the bin
    pickup_collected_volume DECIMAL(7,2) NULL,             -- litres actually taken out
    pickup_collected_weight DECIMAL(8,2) GENERATED ALWAYS AS (ROUND(pickup_collected_volume * 0.915, 2)) STORED,
    pickup_note             VARCHAR(255) NULL,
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
(0, 'Intake'), (1, 'Processing'), (2, 'Release');

-- A batch's lab results are test_record rows (below), never columns of the batch.
CREATE TABLE IF NOT EXISTS batch (
    batch_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    batch_code VARCHAR(13)  NOT NULL,                      -- natural key, UCO-26-0001
    liters     DECIMAL(8,2) NOT NULL,
    stage      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    -- Filled in as the batch moves through processing (NULL until then). Everything else about a batch's "profile" is
    -- worked out from other tables, see the batch profile note below batch_source.
    feedstock_appearance VARCHAR(40)  NULL,                -- what the oil looks like at intake, e.g. 'Dark amber'
    biodiesel_liters     DECIMAL(8,2) NULL,                -- yield: biodiesel obtained (FAME conversion = this / liters, never stored)
    glycerol_liters      DECIMAL(8,2) NULL,                -- yield: glycerol by-product
    created_by INT UNSIGNED NOT NULL,                      -- the operator or admin who created it (user_credentials)
    created_at DATETIME     NOT NULL,                      -- the date converted (create_batch() stores the conversion date here)
    updated_at DATETIME     NOT NULL,
    PRIMARY KEY (batch_id),
    UNIQUE KEY uq_batch_code (batch_code),
    CONSTRAINT ck_batch_yield CHECK ((biodiesel_liters IS NULL OR biodiesel_liters >= 0) AND (glycerol_liters IS NULL OR glycerol_liters >= 0)),
    CONSTRAINT fk_batch_creator  FOREIGN KEY (created_by) REFERENCES user_credentials (credential_id),
    CONSTRAINT fk_batch_stage    FOREIGN KEY (stage)      REFERENCES batch_stage (stage_no)
) ENGINE=InnoDB;

-- Where a delivery goes: the approved pilot recipients of released UCO batches.
CREATE TABLE IF NOT EXISTS recipient (
    recipient_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    recipient_name VARCHAR(100) NOT NULL,
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (recipient_id),
    UNIQUE KEY uq_recipient_name (recipient_name)
) ENGINE=InnoDB;

INSERT IGNORE INTO recipient (recipient_name) VALUES ('Barangay generator set'), ('Farm cooperative');

-- A delivery order takes RELEASED UCO batches to a pilot recipient. (Collecting oil from a bin is a pickup, see
-- pickup_request, not a delivery.) WHAT an order carries is in delivery_batch, so one order can carry several batches
-- and a batch can appear in several orders over time. The order's litres are the sum of its lines (v_delivery_total).
CREATE TABLE IF NOT EXISTS delivery_order (
    delivery_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
    delivery_code  VARCHAR(13)  NOT NULL,                  -- natural key, DEL-26-0001
    recipient_id   INT UNSIGNED NOT NULL,
    status         ENUM('scheduled','in_transit','delivered') NOT NULL DEFAULT 'scheduled',
    scheduled_date DATE         NOT NULL,
    in_transit_at  DATETIME     NULL,                      -- the batches left the hub
    delivered_at   DATETIME     NULL,                      -- the recipient confirmed
    created_by     INT UNSIGNED NOT NULL,                  -- the operator or admin who created the order
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (delivery_id),
    UNIQUE KEY uq_delivery_code (delivery_code),
    KEY ix_delivery_status (status, scheduled_date),
    CONSTRAINT fk_delivery_creator   FOREIGN KEY (created_by)   REFERENCES user_credentials (credential_id),
    CONSTRAINT fk_delivery_recipient FOREIGN KEY (recipient_id) REFERENCES recipient (recipient_id)
) ENGINE=InnoDB;

-- ASSOCIATIVE ENTITY  delivery_order <-> batch   (which released batches an order delivers)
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

-- BATCH PROFILE (adviser Batch History / Reports) is not a table. It is read from what already exists:
--   General      date collected = pickup_request.pickup_collected_time of the batch's pickups; date converted = batch.created_at
--   Feedstock    source = the bins of the batch's pickups (batch_source); starting UCO = batch.liters;
--                initial FFA = the latest Feedstock 'Free fatty acid (FFA)' test_record; appearance = batch.feedstock_appearance
--   Esterification / Transesterification   = batch_process_step (below), what was actually done to the batch
--   Output       biodiesel and glycerol yield = batch columns; post-lab FFA = the latest Biodiesel 'Free fatty acid (FFA)'
--                test_record; FAME conversion = biodiesel_liters / liters (derived, never stored)
-- includes/batch_profile.php assembles it. Lab results with a limit stay in test_record, so nothing is typed twice.

-- BATCH_PROCESS_STEP: the settings an operator used for one reaction step on one batch. A batch has at most one row per
-- step, and none for esterification when the oil did not need the pre-treatment (low FFA, single-step processing).
-- The transesterification-only settings and ffa_after are NULL on the other step (enforced below and in save_batch_process()).
-- When the admin's Testing Records Configuration module exists, these fixed columns can become configurable fields.
CREATE TABLE IF NOT EXISTS batch_process_step (
    step_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
    batch_id     INT UNSIGNED NOT NULL,
    step         ENUM('esterification','transesterification') NOT NULL,
    catalyst     VARCHAR(40)  NOT NULL,                    -- e.g. 'H2SO4', 'KOH'
    catalyst_g   DECIMAL(8,2) NOT NULL,                    -- grams
    alcohol      VARCHAR(40)  NOT NULL,                    -- e.g. 'Methanol'
    alcohol_l    DECIMAL(8,2) NOT NULL,                    -- litres
    ffa_after    DECIMAL(6,3) NULL,                        -- esterification only: FFA % after pre-treatment
    molar_ratio  DECIMAL(5,2) NULL,                        -- transesterification only: alcohol to oil, 6.00 = 6:1
    temperature_c DECIMAL(5,1) NULL,                       -- transesterification only
    duration_min SMALLINT UNSIGNED NULL,                   -- transesterification only: reaction time
    agitation_rpm SMALLINT UNSIGNED NULL,                  -- transesterification only
    settling_h   DECIMAL(4,1) NULL,                        -- transesterification only
    recorded_by  INT UNSIGNED NOT NULL,                    -- the operator or admin (user_credentials)
    recorded_at  DATETIME     NOT NULL,
    PRIMARY KEY (step_id),
    UNIQUE KEY uq_batch_step (batch_id, step),
    CONSTRAINT ck_step_amounts CHECK (catalyst_g >= 0 AND alcohol_l >= 0),
    CONSTRAINT ck_step_ester   CHECK (step = 'esterification' OR ffa_after IS NULL),
    CONSTRAINT ck_step_trans   CHECK (step = 'transesterification' OR (molar_ratio IS NULL AND temperature_c IS NULL AND duration_min IS NULL AND agitation_rpm IS NULL AND settling_h IS NULL)),
    CONSTRAINT fk_step_batch FOREIGN KEY (batch_id)    REFERENCES batch (batch_id) ON DELETE CASCADE,
    CONSTRAINT fk_step_user  FOREIGN KEY (recorded_by) REFERENCES user_credentials (credential_id)
) ENGINE=InnoDB;

-- ASSOCIATIVE ENTITY  batch <-> pickup_request
-- A batch only exists because of pickups: it is made from one or more of them, and one pickup can feed several batches
-- (many-to-many). `liters` is how much of that pickup's oil went into that batch. batch.liters is the sum of its rows.
-- How much of a pickup is still unused is never stored: it is pickup_collected_volume minus the sum of its rows here
-- (view v_pickup_remaining), so it falls by itself as batches are made. create_batch() refuses to take more than is left.
-- The source bins of a batch are the bins of its pickups (view v_batch_source).
CREATE TABLE IF NOT EXISTS batch_source (
    id        INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    batch_id  INT UNSIGNED  NOT NULL,
    pickup_id INT UNSIGNED  NOT NULL,
    liters    DECIMAL(8,2)  NOT NULL,                      -- litres of this pickup used by this batch
    PRIMARY KEY (id),
    UNIQUE KEY uq_batch_pickup (batch_id, pickup_id),      -- a pickup is listed once per batch
    KEY ix_source_pickup (pickup_id),
    CONSTRAINT ck_source_liters CHECK (liters > 0),
    CONSTRAINT fk_source_batch  FOREIGN KEY (batch_id)  REFERENCES batch (batch_id) ON DELETE CASCADE,
    CONSTRAINT fk_source_pickup FOREIGN KEY (pickup_id) REFERENCES pickup_request (pickup_id)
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

-- TEST_RECORD: one lab result on one batch (one parameter, one value). Pass or fail is NOT stored: it is worked out from
-- test_result, test_limit and limit_type (test_status_sql() in includes/testing.php), so a corrected limit or result can
-- never leave a stale status behind. Operators and admins record them; advisers read them and add remarks.
CREATE TABLE IF NOT EXISTS test_record (
    test_id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    test_code       VARCHAR(11)  NOT NULL,                 -- natural key, TR-26-00001
    tested_batch_id INT UNSIGNED NOT NULL,
    test_category   ENUM('Feedstock','Biodiesel','Engine','Emissions') NOT NULL,
    biodiesel_blend ENUM('B5','B10','B20','B100') NULL,    -- NULL for feedstock (and anything not run on a blend)
    test_parameter  VARCHAR(80)  NOT NULL,                 -- picked from the admin's Testing Records Configuration (module not built yet)
    test_result     DECIMAL(12,4) NOT NULL,
    test_unit       VARCHAR(20)  NOT NULL,
    test_limit      DECIMAL(12,4) NOT NULL,                -- from the test standard, or a custom value typed by the user
    limit_unit      VARCHAR(20)  NOT NULL,
    limit_type      ENUM('max','min') NOT NULL,            -- 'max': the result must not exceed the limit; 'min': must be at least the limit
    test_method     VARCHAR(80)  NOT NULL,                 -- e.g. 'ASTM D93', 'AOCS Ca 5a-40'
    test_standard   VARCHAR(40)  NOT NULL,                 -- e.g. 'ASTM D6751', 'EN 14214', or 'Custom'
    attached_file   VARCHAR(255) NULL,                     -- path of an uploaded lab report (upload module not built yet)
    created_by      INT UNSIGNED NOT NULL,                 -- the operator or admin who recorded it (user_credentials)
    created_at      DATETIME     NOT NULL,
    updated_at      DATETIME     NOT NULL,
    PRIMARY KEY (test_id),
    UNIQUE KEY uq_test_code (test_code),
    KEY ix_test_batch (tested_batch_id),
    KEY ix_test_filter (test_category, created_at),
    CONSTRAINT fk_trec_batch   FOREIGN KEY (tested_batch_id) REFERENCES batch (batch_id),
    CONSTRAINT fk_trec_creator FOREIGN KEY (created_by)      REFERENCES user_credentials (credential_id)
) ENGINE=InnoDB;

-- TEST_REMARK: the comments on a test record. Many per record, each with the account that wrote it (advisers, operators
-- and admins can all comment). A comment is never edited, so it has no updated_at.
CREATE TABLE IF NOT EXISTS test_remark (
    remark_id  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    test_id    INT UNSIGNED  NOT NULL,
    author_id  INT UNSIGNED  NOT NULL,                     -- an adviser, operator or admin (user_credentials)
    body       VARCHAR(1000) NOT NULL,
    created_at DATETIME      NOT NULL,
    PRIMARY KEY (remark_id),
    KEY ix_remark_test (test_id, created_at),
    CONSTRAINT fk_remark_test   FOREIGN KEY (test_id)   REFERENCES test_record (test_id),
    CONSTRAINT fk_remark_author FOREIGN KEY (author_id) REFERENCES user_credentials (credential_id)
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

-- Source bins of a batch: the bins of the pickups it was made from.
CREATE OR REPLACE VIEW v_batch_source AS
SELECT DISTINCT bs.batch_id, pr.pickup_bin_id AS bin_id
  FROM batch_source bs JOIN pickup_request pr ON pr.pickup_id = bs.pickup_id;

-- Litres of a delivery order: the sum of what it carries.
CREATE OR REPLACE VIEW v_delivery_total AS
SELECT d.delivery_id,
       COALESCE((SELECT SUM(liters) FROM delivery_batch WHERE delivery_id = d.delivery_id), 0) AS liters
  FROM delivery_order d;

-- Oil of each collected pickup that is not in any batch yet.
CREATE OR REPLACE VIEW v_pickup_remaining AS
SELECT p.pickup_id, p.pickup_collected_volume AS collected,
       COALESCE(SUM(bs.liters), 0) AS used,
       p.pickup_collected_volume - COALESCE(SUM(bs.liters), 0) AS remaining
  FROM pickup_request p LEFT JOIN batch_source bs ON bs.pickup_id = p.pickup_id
 WHERE p.pickup_status = 'collected' AND p.pickup_collected_volume IS NOT NULL
 GROUP BY p.pickup_id, p.pickup_collected_volume;
