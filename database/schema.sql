-- BioLoop - Bin Monitoring schema
-- Import in phpMyAdmin (Import tab) or:  mysql -u root < schema.sql
-- Safe to re-run: uses CREATE ... IF NOT EXISTS.

CREATE DATABASE IF NOT EXISTS bioloop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bioloop;

-- ---------------------------------------------------------------
-- LOCATION: where a bin physically sits (name + coordinates for Leaflet).
-- Kept separate from BIN so the mapping work can grow here later
-- (address, collection hours, geofence...) without touching BIN.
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
    bin_id               VARCHAR(10)   NOT NULL,                       -- e.g. 'BIN-001'
    location_id          INT UNSIGNED  NOT NULL,
    bin_sensor           VARCHAR(30)   NOT NULL DEFAULT 'ESP32',
    bin_status           ENUM('online','offline') NOT NULL DEFAULT 'online',
    bin_capacity         DECIMAL(7,2)  NOT NULL DEFAULT 200.00,        -- litres
    bin_current_volume   DECIMAL(7,2)  NOT NULL DEFAULT 0.00,          -- litres (simulated sensor reading)
    bin_current_weight   DECIMAL(8,2)  GENERATED ALWAYS AS (ROUND(bin_current_volume * 0.915, 2)) STORED,
    bin_current_moisture DECIMAL(5,2)  NOT NULL DEFAULT 0.00,          -- % of the load that is water (simulated)
    bin_temperature      DECIMAL(4,1)  NOT NULL DEFAULT 0.0,           -- degrees C (simulated)
    PRIMARY KEY (bin_id),
    CONSTRAINT fk_bin_location FOREIGN KEY (location_id) REFERENCES location (location_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- DEPOSIT
-- One datetime column instead of separate date + time: range filters
-- (today / this week / custom) become a single indexed comparison.
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS deposit (
    deposit_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    deposited_bin_id VARCHAR(10)  NOT NULL,
    deposit_source   VARCHAR(100) NOT NULL,                            -- e.g. 'Restaurant A' (donor table can replace this later)
    deposit_volume   DECIMAL(7,2) NOT NULL,                            -- litres
    deposit_weight   DECIMAL(8,2) GENERATED ALWAYS AS (ROUND(deposit_volume * 0.915, 2)) STORED,
    deposited_at     DATETIME     NOT NULL,
    PRIMARY KEY (deposit_id),
    KEY idx_deposit_bin_time (deposited_bin_id, deposited_at),
    CONSTRAINT fk_deposit_bin FOREIGN KEY (deposited_bin_id) REFERENCES bin (bin_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- PICKUP_REQUEST
-- No driver column (by design). A future BATCH table will simply hold a
-- pickup_id foreign key pointing here (one pickup -> many batches).
-- pickup_requester_id is linked to the admin_accounts table by database/auth.sql (run it after this file).
-- ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pickup_request (
    pickup_id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pickup_bin_id         VARCHAR(10)  NOT NULL,
    pickup_requester_id   VARCHAR(12)  NULL,                           -- admin account id, e.g. ADM-MR26001 (FK added by auth.sql)
    pickup_status         ENUM('scheduled','en_route','collected','missed') NOT NULL DEFAULT 'scheduled',
    pickup_priority       ENUM('standard','high','urgent') NOT NULL DEFAULT 'standard',
    pickup_instructions   TEXT         NULL,
    pickup_load_volume    DECIMAL(7,2) NULL,                           -- bin volume (L) at the moment of request
    pickup_load_weight    DECIMAL(8,2) GENERATED ALWAYS AS (ROUND(pickup_load_volume * 0.915, 2)) STORED,
    pickup_requested_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    pickup_scheduled_time DATETIME     NOT NULL,                       -- preferred collection time
    pickup_enroute_time   DATETIME     NULL,
    pickup_collected_time DATETIME     NULL,
    pickup_delivered_time DATETIME     NULL,
    PRIMARY KEY (pickup_id),
    KEY idx_pickup_bin_status (pickup_bin_id, pickup_status),
    CONSTRAINT fk_pickup_bin FOREIGN KEY (pickup_bin_id) REFERENCES bin (bin_id)
) ENGINE=InnoDB;
