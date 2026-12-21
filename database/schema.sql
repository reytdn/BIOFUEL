-- BioLoop - core tables: locations, bins and the code counters.
-- Import order (fresh database): schema, auth, portal, donor_rewards_admin, seed_admin, seed, seed_portal.
-- Safe to re-run: uses CREATE ... IF NOT EXISTS.
--
-- KEY CONVENTION (every table in every file follows it)
--   * Surrogate key: a plain number the database uses for foreign keys. Nobody ever sees it.
--       user_credentials.credential_id, bin.bin_id, ...
--   * Natural key: the readable code people see in the system, stored in its own UNIQUE column.
--       bin.bin_code 'BIN-001', pickup_request.pickup_code 'PU-26-0001', batch.batch_code 'UCO-26-0001', ...
--   Foreign keys always point at the surrogate key. The application shows the natural key.

CREATE DATABASE IF NOT EXISTS bioloop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bioloop;

-- ---------------------------------------------------------------
-- LOCATION: where a bin physically sits (name + coordinates for Leaflet).
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS location (
    location_id   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    location_name VARCHAR(100)  NOT NULL,
    address       VARCHAR(255)  NULL,
    latitude      DECIMAL(9,6)  NOT NULL,
    longitude     DECIMAL(9,6)  NOT NULL,
    PRIMARY KEY (location_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- BIN
-- Weight is DERIVED from volume (generated column), never typed in.
-- 0.915 kg/L is the UCO density implied by the mockups (134 L = 122.61 kg).
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS bin (
    bin_id               INT UNSIGNED  NOT NULL AUTO_INCREMENT,        -- surrogate key (used by foreign keys)
    bin_code             VARCHAR(10)   NOT NULL,                       -- natural key shown in the system, e.g. 'BIN-001'
    location_id          INT UNSIGNED  NOT NULL,
    bin_sensor           VARCHAR(30)   NOT NULL DEFAULT 'ESP32',
    bin_status           ENUM('online','offline','maintenance') NOT NULL DEFAULT 'online',
    bin_marked_full      TINYINT(1)    NOT NULL DEFAULT 0,                   -- an operator flagged the bin as full (Bin Monitoring > Update bin status)
    bin_capacity         DECIMAL(7,2)  NOT NULL DEFAULT 200.00,        -- litres
    bin_current_volume   DECIMAL(7,2)  NOT NULL DEFAULT 0.00,          -- litres (sensor reading)
    bin_current_weight   DECIMAL(8,2)  GENERATED ALWAYS AS (ROUND(bin_current_volume * 0.915, 2)) STORED,
    bin_current_moisture DECIMAL(5,2)  NOT NULL DEFAULT 0.00,          -- % of the load that is water
    bin_temperature      DECIMAL(4,1)  NOT NULL DEFAULT 0.0,           -- degrees C
    PRIMARY KEY (bin_id),
    UNIQUE KEY uq_bin_code (bin_code),
    CONSTRAINT fk_bin_location FOREIGN KEY (location_id) REFERENCES location (location_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- CODE_COUNTERS: the running number inside generated codes, one counter per prefix per year.
--   ADM / OPR / ADV / DON  account codes   ADM-MR26001
--   UCO                    batches         UCO-26-0001
--   DEL                    deliveries      DEL-26-0001
--   PU                     pickups         PU-26-0001
--   DEP                    donor deposits  DEP-26-000001
-- The row is locked while a code is being created, so two people can never get the same number.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS code_counters (
    counter_key VARCHAR(8)   NOT NULL,
    year_code   CHAR(2)      NOT NULL,
    last_number INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (counter_key, year_code)
) ENGINE=InnoDB;
