"""Fiche d'un compte dans l'administration : tout voir, en lecture seule, consultation tracée."""
from common import *

P = '<script>alert(1)</script>'
b = C(); b.post("login", {"email": "bob@test.bj", "password": "secret123"}, "login")
b.post("event", {"title": "Rendez-vous " + P, "location": "Salle " + P, "notes": "Note privée de Bob", "start_date": D(2), "start_time": "10:00",
                 "end_date": D(2), "end_time": "11:00", "action": "save", "id": "0", "force": "1", "reminder_minutes": "15"}, "event")
b.post("tasks", {"action": "create", "title": "Tâche de Bob", "back": "tasks"}, "tasks")
bob = sql("SELECT id FROM users WHERE email='bob@test.bj'"); alex = sql("SELECT id FROM users WHERE email='alex@test.bj'")
sql("DELETE FROM admin_views")

a = C(); a.post("login", {"email": "alex@test.bj", "password": "nouveau123"}, "login")
h = a.get("admin")
check(f'admin-user?id={bob}' in h.replace(".php", "") or f'admin-user.php?id={bob}' in h, "liste admin : lien vers la fiche de chaque compte")
h = a.get(f"admin-user?id={bob}")
check("Note privée de Bob" in h and "Tâche de Bob" in h and "15 min avant" in h, "fiche : créneaux, notes, rappels et tâches visibles")
check("&lt;script&gt;" in h and P not in h, "fiche : contenu des utilisateurs échappé (pas de XSS)")
check(not re.search(r'<form[^>]*method="post"(?![^>]*logout)', h, re.I) or all("logout" in f for f in re.findall(r'<form[^>]*method="post"[^>]*>', h, re.I)),
      "fiche : aucun formulaire de modification (lecture seule)")
check("password_hash" not in h and "$2y$" not in h, "fiche : aucun mot de passe affiché")
check(sql(f"SELECT COUNT(*) FROM admin_views WHERE user_id={bob} AND admin_id={alex}") == "1", "consultation enregistrée")
r = a.op.open(B + fix(f"admin-user?id={bob}&export=1")); j = json.loads(r.read())
check(r.headers.get("Content-Disposition", "").startswith("attachment") and any("Note privée" in (e.get("notes") or "") for e in j["creneaux"]), "export JSON du compte")
check("password_hash" not in json.dumps(j) and "token_hash" not in json.dumps(j), "export : ni mot de passe ni clés")
a.get(f"admin-user?id={alex}")
check(sql(f"SELECT COUNT(*) FROM admin_views WHERE user_id={alex}") == "0", "consulter son propre compte n'est pas compté")
h = b.get("account")
check("consulté 2 fois par l&#039;administration" in h or "consulté 2 fois par l'administration" in h, "Bob voit dans Compte que son compte a été consulté")
try:
    b.get(f"admin-user?id={alex}"); code = 200
except urllib.error.HTTPError as e: code = e.code
check(code == 403, "un compte non admin ne peut pas ouvrir une fiche (403)")
a.get("admin-user?id=999999"); check("introuvable" in a.html, "compte inexistant : message propre")
check("peuvent consulter, sans pouvoir les modifier" in C().get("donnees"), "page « Vos données » à jour")
done()
