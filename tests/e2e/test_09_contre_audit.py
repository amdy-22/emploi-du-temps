"""Contre-audit : rejoue les attaques de l'audit 2 (V1 à V10) en configuration de production."""
from common import *
import socket, statistics, threading

CFG = os.environ.get("EDT_CONFIG", ROOT + "/config/config.php")
ORIG = open(CFG).read()
KEYS = {"p256dh": "BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4", "auth": "BTBZMqHH6r4Tts7J_aSIgg"}


def set_config(extra):
    """Ajoute des réglages à la fin de la configuration (puis attend qu'OPcache la relise)."""
    s = ORIG.replace("'allow_insecure_endpoints'=>true", "'allow_insecure_endpoints'=>false")
    s = s.rstrip().rstrip("];").rstrip() + "\n" + extra + "\n];\n"
    open(CFG, "w").write(s)
    time.sleep(3)


def post_h(c, page, path, data, headers):
    """POST avec des en-têtes choisis (X-Real-IP du proxy, Referer...), sans suivre les redirections."""
    c.get(page)
    d = dict(data); d.setdefault("csrf", c.csrf())
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *a, **k): return None
    op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(c.cj), NoRedirect)
    req = urllib.request.Request(B + fix(path), urllib.parse.urlencode(d).encode(), headers)
    try:
        r = op.open(req); return r.status, r.headers, r.read().decode()
    except urllib.error.HTTPError as e:
        return e.code, e.headers, e.read().decode()


# Écouteur « interne » : aucune connexion ne doit y arriver
hits = []
srv = socket.socket(); srv.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1); srv.bind(("127.0.0.1", 8443)); srv.listen(20)
def listen():
    while True:
        try: c, a = srv.accept(); hits.append(a); c.close()
        except OSError: return
threading.Thread(target=listen, daemon=True).start()

try:
    set_config("'quotas' => ['categories' => 0],")
    a = C(); a.post("login", {"email": "alex@test.bj", "password": "nouveau123"}, "login"); a.get("account")

    # V1 : SSRF par l'adresse d'abonnement
    bad = ["https://2130706433:8443/x", "https://127.1:8443/x", "https://0x7f000001:8443/x", "https://[::1]:8443/x",
           "https://localtest.me:8443/x", "https://169.254.169.254/latest", "https://fcm.googleapis.com.evil.com/x",
           "https://evil.com\\@fcm.googleapis.com/x", "https://fcm.googleapis.com:8443/x", "http://fcm.googleapis.com/x"]
    accepted = [ep for ep in bad if a.ajax("push_subscribe", {"endpoint": ep, "keys": KEYS}).get("ok")]
    check(not accepted, f"V1 : les {len(bad)} adresses internes ou piégées sont refusées {accepted}")
    sql("INSERT INTO push_subscriptions (user_id,endpoint,endpoint_hash,p256dh,auth) VALUES (1,'https://2130706433:8443/ancien',SHA2('ancien',256),'%s','%s')" % (KEYS["p256dh"], KEYS["auth"]))
    time.sleep(10.5); a.get("account"); a.ajax("push_test", {}); time.sleep(0.5)
    check(not hits, f"V1 : aucune connexion vers le réseau interne, même pour un ancien abonnement ({len(hits)})")
    check(sql("SELECT COUNT(*) FROM push_subscriptions WHERE endpoint LIKE '%2130706433%'") == "0", "V1 : l'ancien abonnement invalide est supprimé")

    # V2 : 10 appareils au plus
    for i in range(14):
        a.ajax("push_subscribe", {"endpoint": f"https://fcm.googleapis.com/fcm/send/appareil-{i}", "keys": KEYS})
    check(sql("SELECT COUNT(*) FROM push_subscriptions WHERE user_id=1") == "10", "V2 : 10 appareils au plus par compte")
    check(sql("SELECT COUNT(*) FROM push_subscriptions WHERE endpoint LIKE '%appareil-13'") == "1", "V2 : le plus récent est gardé")
    sql("DELETE FROM push_subscriptions")

    # V3 : IP transmise par le proxy (connexion locale = proxy reconnu)
    for i in range(6):
        post_h(C(), "login", "login", {"email": "bob@test.bj", "password": f"faux{i}"}, {"X-Real-IP": "198.51.100.1"})
    s1, _, h1 = post_h(C(), "login", "login", {"email": "bob@test.bj", "password": "secret123"}, {"X-Real-IP": "198.51.100.1"})
    s2, _, h2 = post_h(C(), "login", "login", {"email": "bob@test.bj", "password": "secret123"}, {"X-Real-IP": "198.51.100.2"})
    check("Trop de tentatives" in h1 and s2 == 302, "V3 : chaque visiteur a sa propre limite (IP du proxy lue)")
    c = C(); c.op.addheaders = [("X-Real-IP", "198.51.100.7")]
    c.post("login", {"email": "alex@test.bj", "password": "nouveau123"}, "login")
    h = c.get("admin")
    check("198.51.100.7" in h, "V3 : l'admin affiche l'IP vue par l'application")
    r = urllib.request.urlopen(urllib.request.Request(B + fix("login"), headers={"X-Forwarded-Proto": "https"}))
    check("secure" in (r.headers.get("Set-Cookie") or "").lower(), "V3 : HTTPS annoncé par le proxy -> cookie de session Secure")
    sql("DELETE FROM login_attempts")

    # V4 : énumération des comptes
    nb = lambda: open(MAIL).read().count("Objet : Vous avez déjà un compte")
    n0 = nb()
    z = C(); z.post("register", {"name": "Intrus", "email": "alex@test.bj", "password": "Tamarin-Vert-42", "password_confirm": "Tamarin-Vert-42"}, "register")
    y = C(); y.post("register", {"name": "Nouvelle", "email": "nouvelle@test.bj", "password": "Tamarin-Vert-42", "password_confirm": "Tamarin-Vert-42"}, "register")
    check("existe déjà" not in z.html and "Presque fini" in z.html and "Presque fini" in y.html, "V4 : même écran pour une adresse déjà inscrite")
    check(nb() == n0 + 1, "V4 : c'est le titulaire du compte qui est prévenu par email")
    def median_login(email):
        ts = []
        for i in range(9):
            c = C(); c.get("login"); tok = c.csrf()
            t = time.perf_counter(); c.op.open(B + fix("login"), urllib.parse.urlencode({"csrf": tok, "email": email, "password": f"mauvais{i}"}).encode()); ts.append(time.perf_counter() - t)
            sql("DELETE FROM login_attempts")
        return statistics.median(ts) * 1000
    t_known, t_unknown = median_login("alex@test.bj"), median_login("personne@test.bj")
    check(abs(t_known - t_unknown) < 25, f"V4 : même temps de connexion, compte existant ou non ({t_known:.0f} ms / {t_unknown:.0f} ms)")
    def timed_forgot(email):
        c = C(); c.get("forgot"); tok = c.csrf()
        t = time.perf_counter(); c.op.open(B + fix("forgot"), urllib.parse.urlencode({"csrf": tok, "email": email}).encode()); return (time.perf_counter() - t) * 1000
    sql("DELETE FROM email_throttle")
    f1, f2 = timed_forgot("bob@test.bj"), timed_forgot("inconnu@test.bj")
    check(f1 >= 1150 and f2 >= 1150 and abs(f1 - f2) < 150, f"V4 : « mot de passe oublié » répond en temps constant ({f1:.0f} / {f2:.0f} ms)")

    # V5 : force brute répartie sur beaucoup d'IP
    sql("DELETE FROM login_attempts")
    for i in range(31):
        post_h(C(), "login", "login", {"email": "alex@test.bj", "password": f"devine{i}"}, {"X-Real-IP": f"203.0.113.{i + 1}"})
    s_new, _, h_new = post_h(C(), "login", "login", {"email": "alex@test.bj", "password": "nouveau123"}, {"X-Real-IP": "192.0.2.50"})
    s_known, _, _ = post_h(C(), "login", "login", {"email": "alex@test.bj", "password": "nouveau123"}, {"X-Real-IP": "198.51.100.7"})
    check("Trop de tentatives" in h_new, "V5 : après 31 échecs depuis 31 IP, une IP inconnue est bloquée")
    check(s_known == 302, "V5 : le titulaire, depuis une IP déjà connue, entre toujours")
    sql("DELETE FROM login_attempts")

    # V6 : un tiers ne peut pas épuiser à lui seul la limite d'emails d'une adresse
    sql("DELETE FROM email_throttle")
    for i in range(7):
        sql("UPDATE email_throttle SET sent_at = sent_at - INTERVAL 2 MINUTE")
        post_h(C(), "forgot", "forgot", {"email": "bob@test.bj"}, {"X-Real-IP": "198.51.100.66"})
    from_attacker = sql("SELECT COUNT(*) FROM email_throttle WHERE kind='reset' AND ip='198.51.100.66'")
    sql("UPDATE email_throttle SET sent_at = sent_at - INTERVAL 2 MINUTE")
    post_h(C(), "forgot", "forgot", {"email": "bob@test.bj"}, {"X-Real-IP": "198.51.100.99"})
    check(from_attacker == "5" and sql("SELECT COUNT(*) FROM email_throttle WHERE kind='reset' AND ip='198.51.100.99'") == "1",
          "V6 : l'attaquant est arrêté à 5, le titulaire reçoit encore son lien")
    sql("DELETE FROM email_throttle")

    # V7 : redirection après un quota dépassé (Host sans port, comme en production)
    host = urllib.parse.urlparse(B).hostname
    locs = []
    for ref in [f"http://{host}/\\evil.example/", f"http://{host}//evil.example/", f"http://{host}/%5Cevil.example", "https://evil.example/categories"]:
        _, hd, _ = post_h(a, "categories", "categories", {"action": "create", "name": "x", "color": "#123456"}, {"Referer": ref, "Host": host})
        locs.append(hd.get("Location"))
    check(all(l and l.startswith("/") and not l.startswith("//") and "\\" not in l and "evil" not in l for l in locs), f"V7 : jamais de redirection hors du site {locs}")

    # V9 : identifiant de session inventé refusé
    r = urllib.request.urlopen(urllib.request.Request(B + fix("login"), headers={"Cookie": "EDTSESSID=choisiparlattaquant123"}))
    cookie = r.headers.get("Set-Cookie") or ""
    check("EDTSESSID=" in cookie and "choisiparlattaquant123" not in cookie, "V9 : un identifiant de session inventé est remplacé")

    # V10 : inscriptions par IP
    sql("DELETE FROM email_throttle")
    res = [post_h(C(), "register", "register", {"name": f"Robot {i}", "email": f"robot{i}@test.bj", "password": "Tamarin-Vert-42", "password_confirm": "Tamarin-Vert-42"}, {"X-Real-IP": "198.51.100.200"})[2] for i in range(6)]
    check(all("Presque fini" in h for h in res[:5]) and "Trop d&#039;inscriptions" in res[5], "V10 : 5 inscriptions par heure et par IP")
    sql("DELETE FROM email_throttle")

    # Durcissements : mot de passe courant, clé API sans mot de passe
    w = C(); w.post("register", {"name": "Faible", "email": "faible@test.bj", "password": "Azerty123", "password_confirm": "Azerty123"}, "register")
    check("trop courant" in w.html, "mot de passe courant refusé à l'inscription")
    a.post("account", {"action": "api_create", "token_name": "volée"}, "account")
    check("Mot de passe incorrect" in a.html and not re.search(r"edt_[a-f0-9]{40}", a.html), "clé API refusée sans le mot de passe")
    a.post("account", {"action": "ical_create", "current_password": "mauvais"}, "account")
    check("Mot de passe incorrect" in a.html, "lien d'agenda refusé avec un mauvais mot de passe")

    # V8 : sans app.url, aucun email
    set_config("")
    conf = re.sub(r"'url'=>'[^']*'", "'url'=>''", open(CFG).read())
    open(CFG, "w").write(conf); time.sleep(3)
    n0 = open(MAIL).read().count("Objet : Réinitialisation")
    C().post("forgot", {"email": "bob@test.bj"}, "forgot")
    check(open(MAIL).read().count("Objet : Réinitialisation") == n0, "V8 : aucun email quand app.url est vide")
    check(sql("SELECT COUNT(*) FROM app_log WHERE message LIKE 'Envoi refusé : app.url%'") != "0", "V8 : le refus est noté dans le journal")
finally:
    open(CFG, "w").write(ORIG); time.sleep(3)
    srv.close()
done()
