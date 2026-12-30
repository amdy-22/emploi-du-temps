from common import *
cnt = lambda: open(MAIL).read().count("Réinitialisation de votre mot de passe")
n0 = cnt()
for i in range(5): C().post("forgot", {"email": "alex@test.bj"}, "forgot")
check(cnt() - n0 == 1, f"5 demandes sans cookie en 1 min : 1 seul email ({cnt()-n0})")
c = C(); c.post("forgot", {"email": "alex@test.bj"}, "forgot")
check("Si un compte existe" in c.html, "message toujours neutre quand la limite bloque")
# limite horaire par adresse : on vieillit les envois de 2 min
for i in range(6):
    sql("UPDATE email_throttle SET sent_at = sent_at - INTERVAL 2 MINUTE")
    C().post("forgot", {"email": "alex@test.bj"}, "forgot")
check(cnt() - n0 == 5, f"au plus 5 emails par heure vers une adresse ({cnt()-n0})")
# limite par IP : 20 adresses différentes
sql("DELETE FROM email_throttle")
for i in range(25): C().post("forgot", {"email": f"x{i}@test.bj"}, "forgot")
check(sql("SELECT COUNT(*) FROM email_throttle") == "20", "au plus 20 envois par heure depuis une IP")
sql("DELETE FROM email_throttle")
# inscription + renvoi de la confirmation
z = C(); z.post("register", {"name": "Zoé", "email": "zoe@test.bj", "password": "secret123", "password_confirm": "secret123"}, "register")
check("email de confirmation a été envoyé" in z.html, "inscription : email de confirmation")
z.post("login", {"email": "zoe@test.bj", "password": "secret123"}, "login")
z.post("verify", {}, "login")
check("Patientez" in z.html, "renvoi immédiat de la confirmation refusé")
sql("UPDATE email_throttle SET sent_at = sent_at - INTERVAL 2 MINUTE")
z.post("login", {"email": "zoe@test.bj", "password": "secret123"}, "login"); z.post("verify", {}, "login")
check("nouvel email de confirmation" in z.html, "renvoi accepté après une minute")
z.get(last_link("verify")); z.post("login", {"email": "zoe@test.bj", "password": "secret123"}, "login")
check("/week" in z.url, "le compte se confirme normalement")
done()