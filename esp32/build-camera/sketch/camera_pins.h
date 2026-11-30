#line 1 "C:\\biofuel\\esp32\\esp32_camera_upload\\camera_pins.h"
#pragma once

// PROVISIONAL ESP32-S3-EYE mapping from Espressif's CameraWebServer.
// A ribbon connector does not identify the wiring. Verify these against
// your development board's schematic or vendor example before use.
// Source: https://github.com/espressif/arduino-esp32/blob/master/libraries/ESP32/examples/Camera/CameraWebServer/camera_pins.h
#define CAM_PWDN  -1
#define CAM_RESET -1
#define CAM_XCLK  15
#define CAM_SDA   4
#define CAM_SCL   5
#define CAM_D0    11
#define CAM_D1    9
#define CAM_D2    8
#define CAM_D3    10
#define CAM_D4    12
#define CAM_D5    18
#define CAM_D6    17
#define CAM_D7    16
#define CAM_VSYNC 6
#define CAM_HREF  7
#define CAM_PCLK  13
