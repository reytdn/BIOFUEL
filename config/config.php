<?php
/**
 * BioLoop - global settings.
 * Edit the DB_* values to match your local XAMPP / WAMP / Laragon setup.
 */

// Personal settings in config/db.local.php (see db.example.php) win over these XAMPP defaults.
if (is_file(__DIR__ . '/db.local.php')) {
    require_once __DIR__ . '/db.local.php';
}
defined('DB_HOST') || define('DB_HOST', 'localhost');
defined('DB_PORT') || define('DB_PORT', 3306);
defined('DB_NAME') || define('DB_NAME', 'bioloop');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');          // XAMPP default is an empty password
const DB_CHARSET = 'utf8mb4';

const APP_TIMEZONE   = 'Asia/Manila';
const APP_UTC_OFFSET = '+08:00';  // keeps the MySQL session in the same timezone as PHP
const APP_DEBUG      = true;      // true = API errors include technical detail. Set false when deployed.

/* ---------- Login & accounts ---------- */
const SESSION_NAME         = 'bioloop_session';
const SESSION_IDLE_SECONDS = 7200;   // sign out after 2 hours without activity
const LOGIN_MAX_ATTEMPTS   = 5;      // wrong passwords before a temporary lock
const LOGIN_LOCK_MINUTES   = 10;
const PASSWORD_MIN_LENGTH  = 10;
const PASSWORD_MAX_LENGTH  = 72;     // bcrypt ignores everything after 72 bytes

// Where each role lands after logging in (path relative to the app root).
const ROLE_HOME = [
    'admin'    => 'admin/dashboard.php',
    'operator' => 'operator/dashboard.php',
    'adviser'  => 'adviser/dashboard.php',
    'donor'    => 'donor/dashboard.php',
];

// Name suffix dropdown (suffix is optional)
const SUFFIX_OPTIONS = ['Jr.', 'Sr.', 'II', 'III', 'IV', 'V'];

// Shown in the "Need help?" window on the login pages. Leave empty to show "Not set up yet".
const SUPPORT_EMAIL = '';
const SUPPORT_PHONE = '';

/* ---------- First-login email code ---------- */
const LOGIN_CODE_TTL_SECONDS    = 180;  // a code stops working after 3 minutes
const LOGIN_CODE_RESEND_SECONDS = 60;   // wait before another code can be sent
const LOGIN_CODE_MAX_ATTEMPTS   = 5;    // wrong codes before a new one is needed

// Email (SMTP) settings live in config/mail.local.php: copy config/mail.example.php.
if (is_file(__DIR__ . '/mail.local.php')) {
    require_once __DIR__ . '/mail.local.php';
}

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

/* ---------- Operator portal ---------- */
// Operators can move a batch from "QC and blending" to "Released" only when this is true. Keep it false once the
// Admin release step exists (the Batch Records page says the Admin gives final approval).
// Litres of used cooking oil to kilograms (matches the generated weight columns in the database).
const LITERS_TO_KG = 0.915;

const OPERATOR_CAN_RELEASE = false;

// Delivery orders (released UCO batches) may only go to the approved pilot recipients, which are rows of
// the `recipient` table (add or switch off a recipient there, no code change needed).

// Bin weight limit shown as "of 50 kg" is the bin capacity in litres x 0.915 (see bin_capacity in the database).

// Processing lab on the maps. SAMPLE position: put the real coordinates here.
const LAB_LAT = 10.680000;
const LAB_LNG = 122.955000;
