"""Outils partagés des tests de bout en bout (lancés par tests/e2e/run.sh)."""
import re, json, sys, os, subprocess, shlex, time, datetime as dt
import urllib.request, urllib.parse, urllib.error, http.cookiejar

B = os.environ.get("BASE", "http://127.0.0.1:8080/")
EXT = os.environ.get("EXT") == "1"   # serveur sans réécriture d'URL : pages en .php
def fix(p):
    if not EXT: return p
    if p.startswith("api/"): return "api.php/" + p[4:]
    return re.sub(r"^([a-z][a-z-]*)(?=[?#]|$)", r"\1.php", p)
ROOT = os.environ.get("E2E_ROOT", os.path.abspath(os.path.join(os.path.dirname(__file__), "..", "..")))
MAIL = ROOT + "/storage/mail.log"
fails = 0

def check(c, msg):
    global fails
    print(("OK   " if c else "FAIL ") + msg)
    if not c: fails += 1

class C:
    def __init__(s):
        s.cj = http.cookiejar.CookieJar()
        s.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(s.cj))
        s.html = ""
    def get(s, p):
        r = s.op.open(B + fix(p)); s.url = r.geturl(); s.html = r.read().decode(); return s.html
    def csrf(s):
        return re.search(r'name="csrf" value="(\w+)"', s.html).group(1)
    def post(s, p, data, page=None):
        if page: s.get(page)
        d = dict(data); d.setdefault("csrf", s.csrf())
        r = s.op.open(B + fix(p), urllib.parse.urlencode(d, doseq=True).encode())
        s.url = r.geturl(); s.html = r.read().decode(); return s.html
    def ajax(s, action, payload):
        tok = re.search(r'data-csrf="(\w+)"', s.html).group(1)
        req = urllib.request.Request(B + fix("ajax?action=" + action), json.dumps(payload).encode(),
                                     {"Content-Type": "application/json", "X-CSRF-Token": tok})
        try: return json.loads(s.op.open(req).read())
        except urllib.error.HTTPError as e: return json.loads(e.read())

def last_link(kind):
    link = re.findall(r"(http\S+/%s(?:\.php)?\?token=[a-f0-9]{64})" % kind, open(MAIL).read())[-1]
    return link[len(B):] if link.startswith(B) else link.split("/", 3)[3]

def sql(q):
    return subprocess.run(shlex.split(os.environ.get("E2E_MYSQL", "mariadb -uroot")) + [os.environ.get("E2E_DB", "emploi_du_temps"), "-N", "-e", q], capture_output=True, text=True).stdout.strip()

today = dt.date.today()
mon = today - dt.timedelta(days=today.weekday())
D = lambda n: (mon + dt.timedelta(days=n)).isoformat()


def done():
    """Bilan du fichier de test ; code de sortie 1 en cas d'échec."""
    print(fails, "échec(s)")
    sys.exit(1 if fails else 0)
