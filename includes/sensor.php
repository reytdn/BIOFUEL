<?php
declare(strict_types=1);

/**
 * Optional live level reading from the ESP32 running sensors/sensors.ino.
 * Called whenever a live page asks for bin data. The IP comes only from config.php,
 * never from the browser. Errors are ignored: the last saved volume stays on screen.
 */
require_once __DIR__ . '/db.php';

function sync_sensor(): void
{
    if (ESP32_SENSOR_IP === '') {
        return;
    }
    $stamp = sys_get_temp_dir() . '/bioloop_esp32.stamp';
    if (is_file($stamp) && time() - (int) filemtime($stamp) < ESP32_MIN_SECONDS) {
        return;
    }
    @touch($stamp);

    $ctx  = stream_context_create(['http' => ['timeout' => 1.5]]);
    $json = @file_get_contents('http://' . ESP32_SENSOR_IP . '/data', false, $ctx);
    $data = $json === false ? null : json_decode($json, true);

    if (!is_array($data) || !is_numeric($data['level_percent'] ?? null)) {
        db()->prepare("UPDATE bin SET bin_status = 'offline' WHERE bin_code = ?")->execute([ESP32_BIN_ID]);   // ESP32_BIN_ID is the bin code, e.g. BIN-001
        return;
    }
    $level = max(0.0, min(100.0, (float) $data['level_percent']));
    db()->prepare("UPDATE bin SET bin_status = 'online', bin_current_volume = ROUND(bin_capacity * ? / 100, 2) WHERE bin_code = ?")
        ->execute([$level, ESP32_BIN_ID]);
}
