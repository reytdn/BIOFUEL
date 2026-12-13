# ESP32-S3 photo capture to this project

The ESP32 sends JPEG photos over Wi-Fi to `receiver.py`. Photos are saved in
`captures` beside this file, regardless of the receiver's working directory.
The computer must be awake and running the receiver on the same local network.

## 1. Verify camera wiring

`esp32_camera_upload/camera_pins.h` currently contains a **provisional
ESP32-S3-EYE mapping**. This has not been verified for your board. N16R8 and
OV3660 do not identify the development board's wiring, even with a ribbon cable.
Use the exact board model, its schematic/vendor example, or a clear front/back
photo to identify the correct mapping. Update the header if necessary.

## 2. Start the PC receiver

Open a terminal in this project folder and run:

```powershell
python receiver.py
```

If your computer uses the Python launcher instead, run `py receiver.py`.
No pip installation is needed. If Windows Firewall prompts, allow Python on
your trusted private network so the ESP32 can reach TCP port 8000.

Copy the printed upload URL for your Wi-Fi adapter into `uploadUrl` in the
Arduino sketch. Use `ipconfig` to find the Wi-Fi adapter's IPv4 address if
multiple candidates appear. Do not use localhost or the ESP32's own IP.
For your reported network, the PC address is `192.168.100.9`, so the sketch
now uses `http://192.168.100.9:8000/upload`. The ESP32 is `192.168.100.39`.
The `169.254.83.107` candidate is not the address to use for this connection.
To check connectivity, open `http://PC_IP:8000/health` from another device
on the same network; it should report ready. Guest network isolation can
prevent devices from reaching one another.

## 3. Upload the sketch

Open `esp32_camera_upload/esp32_camera_upload.ino` in Arduino IDE. The accompanying
`camera_pins.h` must remain in the same sketch folder. Install the `esp32` board
package by Espressif Systems, then select:

- Board: ESP32S3 Dev Module
- Flash Size: 16MB (128Mb)
- PSRAM: OPI PSRAM
- USB CDC On Boot: Enabled when using native USB serial
- Correct USB serial port

If the boot log reports `quad_psram: PSRAM chip is not connected, or wrong
PSRAM`, verify PSRAM is **OPI PSRAM**, then compile and upload again. N16R8
uses octal PSRAM and quad SPI flash; choose QIO for Flash Mode, not OPI flash.
See [Espressif troubleshooting](https://docs.espressif.com/projects/arduino-esp32/en/latest/troubleshooting.html).

The Wi-Fi credentials you provided are already in the sketch. The upload token
must match `UPLOAD_TOKEN` in the receiver. Upload, open Serial Monitor at 115200
baud and press RESET. The sketch captures once on connection, then every 10
seconds. Send `c` in Serial Monitor for an extra photo. Set `captureIntervalMs`
to 0 to use manual captures only. Failed uploads are reported, not stored for
later delivery. Successful uploads print the saved filename.

Stop the Python receiver with Ctrl+C. The sketch and receiver use local HTTP;
keep the service on your trusted LAN. Files contain your Wi-Fi credentials.

## Verification limits

Receiver upload, rejection and saved-byte behavior can be tested locally.
The Arduino sketch requires compilation with the ESP32 package and testing
on your actual board. Camera initialization cannot be verified without the
correct board mapping and hardware.

References: [Espressif camera example](https://github.com/espressif/arduino-esp32/tree/master/libraries/ESP32/examples/Camera/CameraWebServer)
and [camera pin mappings](https://github.com/espressif/arduino-esp32/blob/master/libraries/ESP32/examples/Camera/CameraWebServer/camera_pins.h).

## Current capture settings

After striped, discolored images at UXGA, the sketch is restored to SVGA
(800 x 600) and JPEG quality 16 to reduce capture workload. Single-buffer
capture and failed-capture recovery remain enabled. Compile and upload in
Arduino IDE to apply the change. Compare new photos with the previous ones;
these settings do not guarantee a fix for ribbon, power or camera issues.

This change has not been compiled or tested on hardware by Codex.