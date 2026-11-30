#include <Arduino.h>
#line 1 "C:\\biofuel\\esp32\\esp32_camera_upload\\esp32_camera_upload.ino"
#include <WiFi.h>
#include <HTTPClient.h>
#include "esp_camera.h"
#include "camera_pins.h"

const char* ssid = "lucia";
const char* password = "LG_marcelino0419";

// PC Wi-Fi IPv4 from receiver.py. Update if the router changes the PC address.
const char* uploadUrl = "http://192.168.1.10:8000/upload";
const char* uploadToken = "6adf8173ca4f4d4eac90ab9a402fd31c";
// Set to 0 for manual capture only. Send c in Serial Monitor to capture.
const unsigned long captureIntervalMs = 10000;
bool cameraReady = false;
unsigned long lastCapture = 0;
unsigned long lastRetry = 0;

#line 18 "C:\\biofuel\\esp32\\esp32_camera_upload\\esp32_camera_upload.ino"
bool initCamera();
#line 66 "C:\\biofuel\\esp32\\esp32_camera_upload\\esp32_camera_upload.ino"
void captureAndUpload();
#line 121 "C:\\biofuel\\esp32\\esp32_camera_upload\\esp32_camera_upload.ino"
void setup();
#line 150 "C:\\biofuel\\esp32\\esp32_camera_upload\\esp32_camera_upload.ino"
void loop();
#line 18 "C:\\biofuel\\esp32\\esp32_camera_upload\\esp32_camera_upload.ino"
bool initCamera() {
  // N16R8 has octal PSRAM. Do not silently fall back to an undersized
  // internal-RAM configuration when the Arduino PSRAM setting is wrong.
  if (!psramFound()) {
    Serial.println("Camera unavailable: select Tools > PSRAM > OPI PSRAM, then upload again.");
    return false;
  }
  camera_config_t config = {};
  config.ledc_channel = LEDC_CHANNEL_0;
  config.ledc_timer = LEDC_TIMER_0;
  config.pin_d0 = CAM_D0;
  config.pin_d1 = CAM_D1;
  config.pin_d2 = CAM_D2;
  config.pin_d3 = CAM_D3;
  config.pin_d4 = CAM_D4;
  config.pin_d5 = CAM_D5;
  config.pin_d6 = CAM_D6;
  config.pin_d7 = CAM_D7;
  config.pin_xclk = CAM_XCLK;
  config.pin_pclk = CAM_PCLK;
  config.pin_vsync = CAM_VSYNC;
  config.pin_href = CAM_HREF;
  config.pin_sccb_sda = CAM_SDA;
  config.pin_sccb_scl = CAM_SCL;
  config.pin_pwdn = CAM_PWDN;
  config.pin_reset = CAM_RESET;
  config.xclk_freq_hz = 20000000;
  config.pixel_format = PIXFORMAT_JPEG;
  config.frame_size = FRAMESIZE_SVGA;  // 800 x 600; keep resolution steady.
  config.jpeg_quality = 16;  // Higher number = smaller JPEG, less detail.
  // Single-buffer capture avoids continuous DMA while HTTP uploads run.
  config.fb_count = 1;
  config.fb_location = CAMERA_FB_IN_PSRAM;
  config.grab_mode = CAMERA_GRAB_WHEN_EMPTY;
  esp_err_t err = esp_camera_init(&config);
  if (err != ESP_OK) {
    Serial.printf("Camera initialization failed: 0x%x. Verify board pin mapping.\n", err);
    return false;
  }
  // Allow automatic exposure to settle.
  for (int i = 0; i < 5; i++) {
    camera_fb_t* frame = esp_camera_fb_get();
    if (frame) esp_camera_fb_return(frame);
    delay(100);
  }
  return true;
}

void captureAndUpload() {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("Capture skipped: Wi-Fi unavailable.");
    return;
  }
  if (!cameraReady) {
    cameraReady = initCamera();
    if (!cameraReady) return;
  }
  // WHEN_EMPTY may retain an older queued frame during the capture interval.
  // Discard it so the uploaded photo comes from the next acquisition.
  camera_fb_t* stale = esp_camera_fb_get();
  if (stale) esp_camera_fb_return(stale);
  camera_fb_t* frame = esp_camera_fb_get();
  if (!frame) {
    Serial.println("Capture failed; resetting the camera driver.");
    esp_err_t err = esp_camera_deinit();
    if (err == ESP_OK) {
      cameraReady = false;  // Reinitialize on the next scheduled/manual capture.
    } else {
      Serial.printf("Camera deinit failed: 0x%x. Press RESET if failures continue.\n", err);
    }
    return;
  }
  if (frame->format != PIXFORMAT_JPEG || frame->len < 4 ||
      frame->buf[0] != 0xff || frame->buf[1] != 0xd8) {
    Serial.println("Invalid JPEG frame discarded.");
    esp_camera_fb_return(frame);
    return;
  }
  Serial.printf("Captured %u x %u, %u bytes\n", (unsigned)frame->width,
                (unsigned)frame->height, (unsigned)frame->len);
  WiFiClient client;
  HTTPClient http;
  http.setConnectTimeout(5000);
  http.setTimeout(15000);
  if (http.begin(client, uploadUrl)) {
    http.addHeader("Content-Type", "image/jpeg");
    http.addHeader("X-Upload-Token", uploadToken);
    int status = http.POST(frame->buf, frame->len);
    if (status == 201) {
      Serial.print("Photo saved: ");
      Serial.println(http.getString());
    } else {
      Serial.printf("Upload failed (HTTP %d). Check receiver, PC IP and firewall.\n", status);
      if (status > 0) Serial.println(http.getString());
      else Serial.println(HTTPClient::errorToString(status));
    }
    http.end();
  } else {
    Serial.println("Invalid upload URL.");
  }
  esp_camera_fb_return(frame);
}

void setup() {
  Serial.begin(115200);
  delay(2000);
  Serial.println("Camera pins: provisional ESP32-S3-EYE mapping. Verify your board model.");
  Serial.printf("PSRAM detected: %s\n", psramFound() ? "yes" : "no; select Tools > PSRAM > OPI PSRAM for N16R8");
  cameraReady = initCamera();
  if (cameraReady) Serial.println("Camera initialized successfully.");
  Serial.print("Upload destination: ");
  Serial.println(uploadUrl);
  WiFi.mode(WIFI_STA);
  WiFi.setAutoReconnect(true);
  WiFi.begin(ssid, password);
  Serial.print("Connecting to Wi-Fi");
  unsigned long start = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - start < 20000) {
    delay(500);
    Serial.print(".");
  }
  if (WiFi.status() == WL_CONNECTED) {
    Serial.print("\nESP32 IP: ");
    Serial.println(WiFi.localIP());
    if (captureIntervalMs > 0) captureAndUpload();
  } else {
    Serial.println("\nWi-Fi unavailable; will retry.");
  }
  lastCapture = millis();
  Serial.println("Send c to capture a photo.");
}

void loop() {
  if (WiFi.status() != WL_CONNECTED && millis() - lastRetry >= 10000) {
    lastRetry = millis();
    WiFi.reconnect();
  }
  bool manual = false;
  while (Serial.available()) {
    char command = Serial.read();
    if (command == 'c' || command == 'C') manual = true;
  }
  if (manual || (captureIntervalMs > 0 && millis() - lastCapture >= captureIntervalMs)) {
    captureAndUpload();
    lastCapture = millis();
  }
  delay(20);
}

