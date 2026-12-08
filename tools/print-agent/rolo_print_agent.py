#!/usr/bin/env python3
"""Local print agent: receives ZPL from the ventas web app and sends it raw to the label printer.

Listens only on 127.0.0.1. Run with: python3 rolo_print_agent.py
Environment: ROLO_LABEL_PRINTER (CUPS queue), ROLO_AGENT_PORT, ROLO_ALLOWED_ORIGINS (comma separated).
"""

import json
import os
import re
import subprocess
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

PRINTER = os.environ.get("ROLO_LABEL_PRINTER", "_RP425_ZPL_203DPI_")
PORT = int(os.environ.get("ROLO_AGENT_PORT", "17777"))
ALLOWED_ORIGINS = {
    o.strip().rstrip("/")
    for o in os.environ.get("ROLO_ALLOWED_ORIGINS", "https://ventas.roloaccesorios.com").split(",")
    if o.strip()
}
LOCAL_ORIGIN = re.compile(r"^http://(localhost|127\.0\.0\.1)(:\d+)?$")
MAX_BYTES = 5 * 1024 * 1024


def origin_allowed(origin):
    return origin in ALLOWED_ORIGINS or bool(LOCAL_ORIGIN.match(origin or ""))


class Handler(BaseHTTPRequestHandler):
    def _cors(self):
        origin = self.headers.get("Origin", "")
        if origin_allowed(origin):
            self.send_header("Access-Control-Allow-Origin", origin)
            self.send_header("Vary", "Origin")
            self.send_header("Access-Control-Allow-Methods", "GET, POST, OPTIONS")
            self.send_header("Access-Control-Allow-Headers", "Content-Type")
            self.send_header("Access-Control-Allow-Private-Network", "true")

    def _json(self, status, payload):
        body = json.dumps(payload).encode()
        self.send_response(status)
        self._cors()
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_OPTIONS(self):
        self.send_response(204 if origin_allowed(self.headers.get("Origin", "")) else 403)
        self._cors()
        self.send_header("Content-Length", "0")
        self.end_headers()

    def do_GET(self):
        if self.path != "/status":
            return self._json(404, {"error": "not found"})
        if not origin_allowed(self.headers.get("Origin", "")) and self.headers.get("Origin"):
            return self._json(403, {"error": "origen no permitido"})
        self._json(200, {"ok": True, "printer": PRINTER})

    def do_POST(self):
        if self.path != "/print":
            return self._json(404, {"error": "not found"})
        if not origin_allowed(self.headers.get("Origin", "")):
            return self._json(403, {"error": "origen no permitido"})

        length = int(self.headers.get("Content-Length") or 0)
        if length <= 0 or length > MAX_BYTES:
            return self._json(400, {"error": "contenido vacío o demasiado grande"})
        data = self.rfile.read(length)
        if not data.lstrip().startswith(b"^XA"):
            return self._json(400, {"error": "no es ZPL"})

        result = subprocess.run(
            ["/usr/bin/lp", "-d", PRINTER, "-o", "raw"],
            input=data,
            capture_output=True,
            timeout=30,
        )
        if result.returncode != 0:
            message = (result.stderr or result.stdout).decode(errors="replace").strip()
            return self._json(500, {"error": message or "lp falló"})
        self._json(200, {"ok": True, "job": result.stdout.decode(errors="replace").strip()})

    def log_message(self, fmt, *args):
        pass


if __name__ == "__main__":
    ThreadingHTTPServer(("127.0.0.1", PORT), Handler).serve_forever()
