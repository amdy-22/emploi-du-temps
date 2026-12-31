from common import *
a = C(); a.post("login", {"email": "alex@test.bj", "password": "nouveau123"}, "login")
eid = sql("SELECT id FROM events WHERE user_id=1 AND recurrence='weekly' LIMIT 1"); one = sql("SELECT id FROM events WHERE user_id=1 AND recurrence='none' LIMIT 1")
urls = ["week", "week?date=2026-02-30", "week?date=xx", "day", "day?date=2027-01-04", "month", "month?date=2026-02-01", "list", "list?days=7&q=a&cat=1", "list?days=999&from=bad",
        "agenda", "agenda?date=2026-11-05", f"event?id={eid}", f"event?id={eid}&occ={D(0)}", f"event?id={one}", "event?date=" + D(2), "event?id=999999", "tasks", "stats", "stats?month=2026-11",
        "categories", "account", "import", "import-modele", "admin", "admin?q=alex&page=2", "export-data", f"ics?date={D(0)}", "nexiste-pas", "api/v1", "offline.html"]
bad = []
for u in urls:
    try: r = a.op.open(B + u); code = r.status; body = r.read().decode(errors="ignore")
    except urllib.error.HTTPError as e: code = e.code; body = e.read().decode(errors="ignore")
    if code >= 500 or any(x in body for x in ["Fatal error", "TypeError", "Warning:", "Deprecated:", "Notice:", "Uncaught"]): bad.append((u, code, re.sub(r"<[^>]+>", "", body)[:200]))
# actions POST variées
a.post("categories", {"action": "update", "id": "1", "name": "Cours", "color": "#4f46e5"}, "categories")
a.post("account", {"action": "profile", "name": "Alex", "week_start_hour": "6", "week_end_hour": "22"}, "account")
a.post("account", {"action": "ical_create", "current_password": "nouveau123"}, "account"); tok = re.search(r"feed=([a-f0-9]{64})", a.html)
if tok:
    r = urllib.request.urlopen(B + "ics?feed=" + tok.group(1)); body = r.read().decode()
    if "BEGIN:VCALENDAR" not in body: bad.append(("ics feed", r.status, body[:100]))
for p in ["categories", "account"]:
    if any(x in a.html for x in ["Fatal error", "TypeError", "Warning:"]): bad.append((p, "post", a.html[:200]))
check(not bad, f"{len(urls)} adresses sans erreur PHP {bad}")
done()
