"""Receive ESP32 JPEG uploads into this project's captures directory.

Run: python receiver.py
No third-party dependencies. Keep running while capturing; Ctrl+C stops it.
"""

import argparse
from datetime import datetime, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import hmac
import json
from pathlib import Path
import socket
from uuid import uuid4

PROJECT_DIR = Path(__file__).resolve().parent
UPLOAD_TOKEN = "6adf8173ca4f4d4eac90ab9a402fd31c"
MAX_BYTES = 8 * 1024 * 1024


class PhotoReceiver(BaseHTTPRequestHandler):
    def setup(self):
        super().setup()
        self.connection.settimeout(20)

    def reply(self, status, payload):
        body = json.dumps(payload).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self):
        if self.path != "/health":
            self.reply(404, {"error": "Not found"})
            return
        self.reply(200, {"status": "ready"})

    def do_POST(self):
        if self.path != "/upload":
            self.reply(404, {"error": "Not found"})
            return
        if not hmac.compare_digest(self.headers.get("X-Upload-Token", ""), UPLOAD_TOKEN):
            self.reply(403, {"error": "Invalid upload token"})
            return
        if self.headers.get("Content-Type", "").split(";")[0].strip() != "image/jpeg":
            self.reply(415, {"error": "Expected image/jpeg"})
            return
        if self.headers.get("Transfer-Encoding"):
            self.reply(400, {"error": "Use Content-Length, not chunked encoding"})
            return
        try:
            length = int(self.headers.get("Content-Length", "0"))
        except ValueError:
            self.reply(400, {"error": "Invalid Content-Length"})
            return
        if not 4 <= length <= MAX_BYTES:
            self.reply(413, {"error": "JPEG must be 4 bytes to 8 MiB"})
            return
        try:
            data = self.rfile.read(length)
        except (TimeoutError, OSError):
            self.reply(408, {"error": "Upload timed out"})
            return
        if len(data) != length or not data.startswith(b"\xff\xd8") or not data.endswith(b"\xff\xd9"):
            self.reply(400, {"error": "Incomplete upload or missing JPEG markers"})
            return
        stamp = datetime.now(timezone.utc).strftime("%Y%m%d_%H%M%S_%fZ")
        filename = f"photo_{stamp}_{uuid4().hex[:8]}.jpg"
        try:
            self.server.output_dir.mkdir(parents=True, exist_ok=True)
            destination = self.server.output_dir / filename
            with destination.open("xb") as photo:
                photo.write(data)
        except OSError:
            self.reply(500, {"error": "Could not save photo; check disk space and permissions"})
            return
        print(f"Saved: {destination}", flush=True)
        self.reply(201, {"saved": filename, "bytes": length})


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--port", type=int, default=8000)
    args = parser.parse_args()
    server = ThreadingHTTPServer(("0.0.0.0", args.port), PhotoReceiver)
    server.daemon_threads = True
    server.output_dir = PROJECT_DIR / "captures"
    print(f"Saving photos to: {server.output_dir}", flush=True)
    addresses = sorted({item[4][0] for item in socket.getaddrinfo(socket.gethostname(), None, socket.AF_INET)})
    for address in addresses:
        if not address.startswith("127."):
            print(f"Possible upload URL: http://{address}:{args.port}/upload", flush=True)
    print("Use the PC's Wi-Fi IPv4 address on the ESP32's network. Ctrl+C to stop.", flush=True)
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        print("\nReceiver stopped.")
    finally:
        server.server_close()


if __name__ == "__main__":
    main()
