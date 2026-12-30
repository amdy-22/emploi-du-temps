# Faux service de push : enregistre chaque requête reçue
import http.server, json, threading, sys
LOG = "/tmp/mockpush.jsonl"
class H(http.server.BaseHTTPRequestHandler):
    def do_POST(self):
        body = self.rfile.read(int(self.headers.get("Content-Length", 0)))
        code = 410 if self.path.startswith("/gone") else (500 if self.path.startswith("/err") else 201)
        with open(LOG, "a") as f:
            f.write(json.dumps({"path": self.path, "headers": dict(self.headers), "body": body.hex(), "code": code}) + "\n")
        self.send_response(code); self.end_headers()
    def log_message(self, *a): pass
http.server.ThreadingHTTPServer(("127.0.0.1", 9999), H).serve_forever()
