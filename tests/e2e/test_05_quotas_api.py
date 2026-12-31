from common import *
CFG = os.environ["EDT_CONFIG"]; orig = open(CFG).read()
n_ev = int(sql("SELECT COUNT(*) FROM events WHERE user_id=1")); n_cat = int(sql("SELECT COUNT(*) FROM categories WHERE user_id=1")); n_t = int(sql("SELECT COUNT(*) FROM tasks WHERE user_id=1"))
open(CFG, "w").write(orig.rstrip().rstrip("];").rstrip() + f"\n'quotas' => ['events' => {n_ev + 1}, 'tasks' => {n_t}, 'categories' => {n_cat}],\n'api' => ['rate_per_minute' => 5],\n];\n")
import time; time.sleep(3)
try:
    a = C(); a.post("login", {"email": "alex@test.bj", "password": "nouveau123"}, "login")
    a.post("event", {"title": "Dernier", "start_date": D(3), "start_time": "18:00", "end_date": D(3), "end_time": "19:00", "action": "save", "id": "0", "force": "1"}, "event")
    check("Créneau ajouté" in a.html, "créneau accepté jusqu'à la limite")
    a.post("event", {"title": "De trop", "start_date": D(3), "start_time": "20:00", "end_date": D(3), "end_time": "21:00", "action": "save", "id": "0", "force": "1"}, "event")
    check("Limite atteinte : " in a.html and "créneaux par compte" in a.html and sql("SELECT COUNT(*) FROM events WHERE title='De trop'") == "0", "créneau refusé au-delà, avec un message clair")
    check('value="De trop"' in a.html, "le formulaire reste rempli après le refus")
    a.post("tasks", {"action": "create", "title": "trop", "back": "tasks"}, "tasks")
    check("Limite atteinte" in a.html, "tâche refusée au-delà de la limite")
    a.post("categories", {"action": "create", "name": "En trop", "color": "#123456"}, "categories")
    check("Limite atteinte" in a.html, "catégorie refusée au-delà de la limite")
    a.post("copy-week", {"date": D(0)}, "week")
    check("Limite atteinte" in a.html, "copie de semaine refusée en bloc")
    # API : 5 requêtes par minute
    tok = sql("SELECT 1")  # clé créée via la page Compte
    a.post("account", {"action": "api_create", "name": "test", "current_password": "nouveau123"}, "account")
    key = re.search(r"edt_[a-f0-9]{40}", a.html).group(0)
    codes = []
    for i in range(7):
        req = urllib.request.Request(B + "api/v1/me", headers={"Authorization": "Bearer " + key})
        try: r = urllib.request.urlopen(req); codes.append((r.status, r.headers.get("X-RateLimit-Remaining")))
        except urllib.error.HTTPError as e: codes.append((e.code, e.headers.get("Retry-After")))
    check([c for c, _ in codes] == [200]*5 + [429]*2, f"API : 5 requêtes par minute puis 429 {codes}")
    req = urllib.request.Request(B + "api/v1/events", json.dumps({"title": "x", "start_date": D(4), "start_time": "08:00", "end_time": "09:00"}).encode(),
                                 {"Authorization": "Bearer " + key, "Content-Type": "application/json"}, method="POST")
    sql("DELETE FROM api_rate")
    try: urllib.request.urlopen(req); check(False, "API : quota")
    except urllib.error.HTTPError as e: check(e.code == 403 and "Limite atteinte" in e.read().decode(), "API : création refusée au-delà du quota (403)")
finally:
    open(CFG, "w").write(orig); time.sleep(3)
done()