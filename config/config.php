<?php
/**
 * BioLoop - global settings.
 * Edit the DB_* values to match your local XAMPP / WAMP / Laragon setup.
 */

const DB_HOST    = 'localhost';
const DB_NAME    = 'bioloop';
const DB_USER    = 'root';
const DB_PASS    = '';            // XAMPP default is an empty password
const DB_CHARSET = 'utf8mb4';

const APP_TIMEZONE   = 'Asia/Manila';
const APP_UTC_OFFSET = '+08:00';  // keeps the MySQL session in the same timezone as PHP
const APP_DEBUG      = true;      // true = API errors include technical detail. Set false when deployed.

/**
 * Pickup requests are NOT written to the database until the map / location
 * design is settled. api/pickup_request.php has the queries ready; flip this
 * to true (and PICKUP_SUBMIT_ENABLED in assets/js/bin-monitoring.js) to go live.
 */
const PICKUP_WRITES_ENABLED = false;

/* ---------- Login & accounts ---------- */
const SESSION_NAME         = 'bioloop_session';
const SESSION_IDLE_SECONDS = 7200;   // sign out after 2 hours without activity
const LOGIN_MAX_ATTEMPTS   = 5;      // wrong passwords before a temporary lock
const LOGIN_LOCK_MINUTES   = 10;
const PASSWORD_MIN_LENGTH  = 10;
const PASSWORD_MAX_LENGTH  = 72;     // bcrypt ignores everything after 72 bytes

// Where each role lands after logging in (path relative to the app root).
// Adviser has no pages yet.
const ROLE_HOME = [
    'admin'    => 'admin/dashboard.php',
    'operator' => 'operator/dashboard.php',
    'adviser'  => 'coming-soon.php',
    'donor'    => 'donor/dashboard.php',
];

// Name suffix dropdown (suffix is optional)
const SUFFIX_OPTIONS = ['Jr.', 'Sr.', 'II', 'III', 'IV', 'V'];

// Shown in the "Need help?" window on the login pages. Leave empty to show "Not set up yet".
const SUPPORT_EMAIL = '';
const SUPPORT_PHONE = '';

/* ---------- Bin health ---------- */
// A bin that is online and at or above this fill level is shown as "Near capacity".
const BIN_NEAR_CAPACITY_PCT = 80;

/* ---------- Donor rewards ---------- */
const POINTS_PER_LITER   = 10;

// Volumes come from the bin's sensor. These limits only apply to a simulated deposit (scripts/simulate_deposit.php).
const DEPOSIT_MIN_LITERS = 0.1;
const DEPOSIT_MAX_LITERS = 100.0;

// When an operator reviews a donor's scan, the detected deposits shown for matching run from
// this many minutes before the scan to this many minutes after it.
const DEPOSIT_MATCH_BEFORE_MIN = 30;
const DEPOSIT_MATCH_AFTER_MIN  = 180;

/* ---------- Live updates ---------- */
const LIVE_REFRESH_MS = 3000;        // how often open pages ask the server for new data (AJAX)

/* ---------- ESP32 level sensor (sensors/sensors.ino) ---------- */
// Put the sensor's IP here (Serial Monitor prints it) to feed one bin's volume from real readings.
const ESP32_SENSOR_IP = '';          // e.g. '192.168.100.30'. Empty = off.
const ESP32_BIN_ID    = 'BIN-001';
const ESP32_MIN_SECONDS = 3;         // don't poll the board more often than this
