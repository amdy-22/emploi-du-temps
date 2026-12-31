from common import *

# ---------- Inscription + vérification email ----------
a = C()
a.post("register", {"name": "Alex", "email": "alex@test.bj", "password": "secret123", "password_confirm": "secret123"}, "register")
check("Presque fini" in a.html, "inscription : email de confirmation envoyé")
a.post("login", {"email": "alex@test.bj", "password": "secret123"}, "login")
check("pas encore confirmée" in a.html, "connexion refusée tant que l'email n'est pas confirmé")
a.get(last_link("verify"))
check("/login" in a.url and "Adresse email confirmée" in a.html and 'value="alex@test.bj"' in a.html, "lien de vérification : compte activé, retour à la connexion (email pré-rempli)")
check(sql("SELECT email_verified_at IS NOT NULL FROM users WHERE email='alex@test.bj'") == "1", "adresse marquée comme vérifiée")
a.post("login", {"email": "alex@test.bj", "password": "secret123"}, "login")
check("/week" in a.url, "connexion après vérification")
a.get(last_link("verify"))
check("invalide ou a expiré" in a.html, "lien de vérification à usage unique")

# ---------- Mot de passe oublié ----------
r = C()
r.post("forgot", {"email": "alex@test.bj"}, "forgot")
check("Si un compte existe" in r.html, "mot de passe oublié : message neutre")
r.post("forgot", {"email": "inconnu@test.bj"}, "forgot")
check("Si un compte existe" in r.html, "mot de passe oublié : même message pour une adresse inconnue")
link = last_link("reset")
r.get(link)
r.post(link, {"password": "nouveau123", "password_confirm": "nouveau123"})
check("Mot de passe modifié" in r.html, "réinitialisation du mot de passe")
r.post("login", {"email": "alex@test.bj", "password": "nouveau123"}, "login")
check("/week" in r.url, "connexion avec le nouveau mot de passe")
r.get(link)
check("invalide ou a expiré" in r.html, "lien de réinitialisation à usage unique")
a.get("week")
check("/login" in a.url, "réinitialisation : les autres sessions d'Alex sont fermées")
a = r

# ---------- Créneau sur plusieurs jours (passe minuit) ----------
a.post("event", {"title": "Garde de nuit", "start_date": D(1), "start_time": "22:00", "end_date": D(2), "end_time": "06:00", "action": "save", "id": "0"}, "event?date=" + D(1))
check("Créneau ajouté" in a.html, "créneau 22h → 6h le lendemain créé")
check("cont-after" in a.html and "cont-before" in a.html, "affiché sur deux jours (suite le lendemain)")
a.post("event", {"title": "X", "start_date": D(1), "start_time": "10:00", "end_date": D(1), "end_time": "09:00", "action": "save", "id": "0"}, "event")
check("doit être après" in a.html, "validation : fin avant début le même jour refusée")

# ---------- Semaines A/B ----------
a.post("event", {"title": "TP semaine A", "start_date": D(3), "start_time": "14:00", "end_date": D(3), "end_time": "16:00",
                 "weekly": "1", "weekdays[]": ["4"], "week_interval": "2", "action": "save", "id": "0"}, "event")
w1 = a.get("week?date=" + D(0)).count("TP semaine A")
w2 = a.get("week?date=" + D(7)).count("TP semaine A")
w3 = a.get("week?date=" + D(14)).count("TP semaine A")
check(w1 > 0 and w2 == 0 and w3 > 0, f"une semaine sur deux : S1={w1} S2={w2} S3={w3}")

# ---------- Conflits ----------
a.post("event", {"title": "Cours Réseaux", "start_date": D(0), "start_time": "08:00", "end_date": D(0), "end_time": "10:00",
                 "weekly": "1", "weekdays[]": ["1", "3"], "week_interval": "1", "action": "save", "id": "0"}, "event")
a.post("event", {"title": "Réunion", "start_date": D(7), "start_time": "09:00", "end_date": D(7), "end_time": "11:00", "action": "save", "id": "0"}, "event")
check("chevauche 1 autre" in a.html and "Enregistrer quand même" in a.html, "alerte de conflit avec un cours récurrent")
check(sql("SELECT COUNT(*) FROM events WHERE title='Réunion'") == "0", "rien enregistré tant que non confirmé")
a.post("event", {"title": "Réunion", "start_date": D(7), "start_time": "09:00", "end_date": D(7), "end_time": "11:00", "force": "1", "id": "0"})
check("Créneau ajouté" in a.html, "« Enregistrer quand même » fonctionne")

# ---------- Modifier une seule occurrence ----------
sid = sql("SELECT id FROM events WHERE title='Cours Réseaux'")
a.get(f"event?id={sid}&occ={D(2)}")
check("Cette occurrence seulement" in a.html, "choix de portée affiché")
a.post("event", {"id": sid, "occ": D(2), "scope": "occurrence", "dates_scope": "occurrence", "title": "Cours Réseaux (salle changée)",
                 "start_date": D(2), "start_time": "13:00", "end_date": D(2), "end_time": "15:00", "action": "save"})
h = a.get("week?date=" + D(0))
check("Cours Réseaux (salle changée)" in h and h.count(f"occ={D(0)}") >= 1, "occurrence modifiée, les autres inchangées")
child = sql("SELECT id FROM events WHERE parent_id=" + sid)
check(child != "" and sql(f"SELECT COUNT(*) FROM event_exceptions WHERE event_id={sid} AND exception_date='{D(2)}'") == "1", "copie rattachée + exception en base")
a.post("event", {"id": child, "action": "restore"}, f"event?id={child}")
h = a.get("week?date=" + D(0))
check("salle changée" not in h and f"id={sid}&amp;occ={D(2)}" in h, "« Rétablir comme la série »")
# Sans JS : portée série avec les dates de l'occurrence -> la série garde sa date de début
a.post("event", {"id": sid, "occ": D(2), "scope": "series", "dates_scope": "occurrence", "title": "Cours Réseaux",
                 "start_date": D(2), "start_time": "08:30", "end_date": D(2), "end_time": "10:30", "weekly": "1",
                 "weekdays[]": ["1", "3"], "week_interval": "1", "action": "save", "force": "1"}, f"event?id={sid}&occ={D(2)}")
check(sql(f"SELECT CONCAT(start_date,' ',start_time) FROM events WHERE id={sid}") == f"{D(0)} 08:30:00", "série modifiée sans perdre sa date de début")

# ---------- Glisser-déposer ----------
a.get("week")
oid = sql("SELECT id FROM events WHERE title='Réunion'")
res = a.ajax("move", {"id": int(oid), "occ": D(7), "scope": "occurrence", "date": D(8), "start": 600, "end": 690})
check(res.get("ok") and sql(f"SELECT CONCAT(start_date,' ',start_time,' ',end_time) FROM events WHERE id={oid}") == f"{D(8)} 10:00:00 11:30:00",
      "déplacer + redimensionner un créneau ponctuel")
res = a.ajax("move", {"id": int(sid), "occ": D(0), "scope": "series", "date": D(1), "start": 480, "end": 600})
check(res.get("ok") and sql(f"SELECT CONCAT(start_date,' ',weekdays) FROM events WHERE id={sid}") == f"{D(1)} 2,4", "déplacer toute la série d'un jour (lun/mer → mar/jeu)")
res = a.ajax("move", {"id": int(sid), "occ": D(8), "scope": "occurrence", "date": D(8), "start": 1020, "end": 1140})
check(res.get("ok") and sql(f"SELECT COUNT(*) FROM events WHERE parent_id={sid} AND original_date='{D(8)}'") == "1", "déplacer une seule occurrence")
gid = sql("SELECT id FROM events WHERE title='Garde de nuit'")
res = a.ajax("move", {"id": int(gid), "occ": D(1), "scope": "occurrence", "date": D(1), "start": 600, "end": 700})
check(not res.get("ok"), "glisser refusé pour un créneau sur plusieurs jours")
req = urllib.request.Request(B + fix("ajax?action=move"), b"{}", {"Content-Type": "application/json", "X-CSRF-Token": "bad"})
try: a.op.open(req); check(False, "AJAX sans CSRF refusé")
except urllib.error.HTTPError as e: check(e.code == 403, "AJAX sans CSRF refusé (403)")

# ---------- Vues jour / mois / liste ----------
check("Garde de nuit" in a.get("day?date=" + D(2)), "vue jour (suite du créneau de nuit)")
h = a.get("month?date=" + D(0))
check("month-cell" in h and "Cours Réseaux" in h, "vue mois")
check("Cours Réseaux" in a.get("list?q=r%C3%A9seaux&days=14"), "vue liste + recherche")

# ---------- Tâches ----------
a.post("tasks", {"action": "create", "title": "Rendre le TP 3", "event_id": sid, "occ_date": D(3), "due_date": D(3), "back": f"event?id={sid}&occ={D(3)}"}, f"event?id={sid}&occ={D(3)}")
check("Rendre le TP 3" in a.html, "tâche liée à une séance")
check("☑ 1" in a.get("week?date=" + D(0)), "badge de tâche sur le créneau")
tid = sql("SELECT id FROM tasks WHERE title='Rendre le TP 3'")
a.post("tasks", {"action": "toggle", "id": tid}, "tasks")
check(sql(f"SELECT done_at IS NOT NULL FROM tasks WHERE id={tid}") == "1" and "Terminées" in a.html, "cocher une tâche")
check("☑ 1" not in a.get("week?date=" + D(0)), "badge disparaît quand la tâche est faite")
a.post("tasks", {"action": "create", "title": "Acheter un cahier", "due_date": ""}, "tasks")
check("Sans date" in a.html, "tâche libre sans date")

# ---------- Statistiques ----------
h = a.get("stats")
check("Heures par catégorie" in h and "8 dernières semaines" in h and "vbar-stack" in h, "page statistiques")

# ---------- Import CSV + Excel ----------
import io
csv_bytes = a.op.open(B + fix("import-modele")).read()
check(csv_bytes.startswith(b"\xef\xbb\xbf") and b"Titre;Date" in csv_bytes, "modèle CSV téléchargeable")

def upload(client, name, data, ctype):
    client.get("import")
    bnd = "----edt"
    body = (f"--{bnd}\r\nContent-Disposition: form-data; name=\"csrf\"\r\n\r\n{client.csrf()}\r\n"
            f"--{bnd}\r\nContent-Disposition: form-data; name=\"action\"\r\n\r\nupload\r\n"
            f"--{bnd}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"{name}\"\r\nContent-Type: {ctype}\r\n\r\n").encode() + data + f"\r\n--{bnd}--\r\n".encode()
    req = urllib.request.Request(B + fix("import"), body, {"Content-Type": "multipart/form-data; boundary=" + bnd})
    client.html = client.op.open(req).read().decode()
    return client.html

before = int(sql("SELECT COUNT(*) FROM events"))
upload(a, "modele.csv", csv_bytes + "Mauvaise ligne;32/13/2026;8h;9h;;;;;;;;\n".encode(), "text/csv")
check("5</strong> ligne(s) prête(s)" in a.html and "Ligne 7" in a.html, "aperçu CSV : 5 valides, 1 erreur signalée")
a.post("import", {"action": "confirm"})
check(int(sql("SELECT COUNT(*) FROM events")) == before + 5, "import CSV confirmé (5 créneaux)")
check(sql("SELECT CONCAT(week_interval,'|',end_offset_days) FROM events WHERE title='TP Réseaux (semaine A)'") == "2|0"
      and sql("SELECT end_offset_days FROM events WHERE title='Garde de nuit' AND user_id=(SELECT id FROM users WHERE email='alex@test.bj') ORDER BY id DESC LIMIT 1") == "1",
      "import : semaines A/B et créneau de nuit bien lus")

from openpyxl import Workbook
wb = Workbook(); ws = wb.active
ws.append(["Titre", "Date", "Début", "Fin", "Jours", "Catégorie", "Salle"])
ws.append(["Anglais", dt.datetime.combine(mon + dt.timedelta(days=14), dt.time()), dt.time(9, 0), dt.time(10, 30), "lundi jeudi", "Langues", "B4"])
ws.append(["Projet", (mon + dt.timedelta(days=15)).strftime("%d/%m/%Y"), "14h", "16h30", "", "", ""])
buf = io.BytesIO(); wb.save(buf)
upload(a, "planning.xlsx", buf.getvalue(), "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet")
check("2</strong> ligne(s) prête(s)" in a.html, "aperçu Excel (.xlsx) : dates et heures Excel reconnues")
a.post("import", {"action": "confirm"})
check(sql("SELECT CONCAT(start_time,'|',weekdays,'|',location) FROM events WHERE title='Anglais'") == "09:00:00|1,4|B4"
      and sql("SELECT COUNT(*) FROM categories WHERE name='Langues'") == "1", "import Excel + création de catégorie")

# ---------- Rappels (cron) ----------
now = dt.datetime.now()
st = (now + dt.timedelta(minutes=10)).replace(second=0)
if st.date() == now.date() and st.hour < 23:
    a.post("event", {"title": "Appel client", "start_date": st.date().isoformat(), "start_time": st.strftime("%H:%M"),
                     "end_date": st.date().isoformat(), "end_time": (st + dt.timedelta(minutes=30)).strftime("%H:%M"),
                     "reminder_minutes": "15", "action": "save", "id": "0", "force": "1"}, "event")
    out1 = subprocess.run(["php", ROOT + "/cron/reminders.php"], capture_output=True, text=True).stdout
    out2 = subprocess.run(["php", ROOT + "/cron/reminders.php"], capture_output=True, text=True).stdout
    check("1 email(s)" in out1 and "0 email(s)" in out2 and "Rappel : Appel client" in open(MAIL).read(), "rappel envoyé une seule fois par le cron")
else:
    print("SKIP rappel (trop proche de minuit)")

# ---------- API ----------
a.post("account", {"action": "api_create", "token_name": "Test", "current_password": "nouveau123"}, "account")
token = re.search(r"(edt_[a-f0-9]{40})", a.html).group(1)
def api(method, path, body=None, tok=token):
    req = urllib.request.Request(B + fix("api/v1/" + path), json.dumps(body).encode() if body is not None else None, method=method,
                                 headers={"Authorization": "Bearer " + tok, "Content-Type": "application/json"})
    try:
        r = urllib.request.urlopen(req); return r.status, json.loads(r.read())
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read())
s, j = api("GET", "me"); check(s == 200 and j["email"] == "alex@test.bj", "API /me")
s, j = api("GET", f"events?from={D(0)}&to={D(6)}"); check(s == 200 and any(e["title"] == "Cours Réseaux" for e in j["data"]), "API liste des occurrences")
s, j = api("POST", "events", {"title": "Depuis l'API", "start_date": D(5), "start_time": "10:00", "end_time": "11:00",
                              "recurrence": {"weekdays": [6], "interval": 2}})
check(s == 201 and j["data"]["recurrence"]["interval"] == 2, "API création d'une série")
eid = j["data"]["id"]
s, j = api("POST", "events", {"title": "", "start_date": "nope"}); check(s == 422 and "title" in j["fields"], "API validation (422)")
s, j = api("POST", "tasks", {"title": "Tâche API", "due_date": D(4)}); check(s == 201, "API création de tâche")
s, j = api("PATCH", f"tasks/{j['data']['id']}", {"done": True}); check(s == 200 and j["data"]["done"], "API tâche terminée")
s, j = api("DELETE", f"events/{eid}"); check(s == 200, "API suppression")
s, j = api("GET", "me", tok="edt_" + "0" * 40); check(s == 401, "API clé invalide refusée (401)")

# ---------- Isolation entre comptes ----------
b = C()
b.post("register", {"name": "Bob", "email": "bob@test.bj", "password": "secret123", "password_confirm": "secret123"}, "register")
b.get(last_link("verify"))
b.post("login", {"email": "bob@test.bj", "password": "secret123"}, "login")
b.get(f"event?id={sid}")
check("introuvable" in b.html, "Bob ne peut pas ouvrir un créneau d'Alex")
b.get("week")
res = b.ajax("move", {"id": int(sid), "occ": D(1), "scope": "series", "date": D(2), "start": 0, "end": 60})
check(res.get("ok") is False, "Bob ne peut pas déplacer un créneau d'Alex")
b.post("account", {"action": "api_create", "token_name": "b", "current_password": "secret123"}, "account")
btok = re.search(r"(edt_[a-f0-9]{40})", b.html).group(1)
s, j = api("GET", f"events/{sid}", tok=btok); check(s == 404, "API : Bob ne voit pas les créneaux d'Alex")
b.post("tasks", {"action": "toggle", "id": tid}, "tasks")
check(sql(f"SELECT done_at IS NOT NULL FROM tasks WHERE id={tid}") == "1", "Bob ne peut pas modifier une tâche d'Alex")

# ---------- Administration ----------
try:
    a.get("admin"); check(False, "page admin interdite aux non-admins")
except urllib.error.HTTPError as e:
    check(e.code == 403, "page admin interdite aux non-admins (403)")
sql("UPDATE users SET is_admin=1 WHERE email='alex@test.bj'")
h = a.get("admin")
check("Inscrits" in h and "bob@test.bj" in h, "page admin : statistiques et liste")
bid = sql("SELECT id FROM users WHERE email='bob@test.bj'")
a.post("admin", {"user_id": bid, "action": "disable"}, "admin")
check("désactivé" in a.html, "désactivation d'un compte")
b.get("week")
check("/login" in b.url, "le compte désactivé est déconnecté immédiatement")
b.post("login", {"email": "bob@test.bj", "password": "secret123"}, "login")
check("désactivé" in b.html, "connexion refusée au compte désactivé")
s, j = api("GET", "me", tok=btok); check(s == 401, "ses clés API sont révoquées")

# ---------- Adresses sans .php ----------
for p in ["week", "day", "month", "tasks", "stats"]:
    a.get(p)
html = a.get("week")
links = re.findall(r'(?:href|action)="([a-z][a-z-]*(?:\.php)?)[?"#]', html)
if EXT:
    check(links and all(l.endswith(".php") for l in links), "sans réécriture : tous les liens internes sont en .php (%d)" % len(links))
else:
    check(links and not any(l.endswith(".php") for l in links), "avec réécriture : aucun lien en .php (%d)" % len(links))

print("\n%d échec(s)" % fails)
sys.exit(1 if fails else 0)
