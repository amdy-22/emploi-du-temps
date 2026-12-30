# Bout en bout : abonnement d'un « appareil », envoi, déchiffrement indépendant (Python/cryptography)
import json, os, re, subprocess, time, base64, datetime as dt
from cryptography.hazmat.primitives.asymmetric import ec
from cryptography.hazmat.primitives import hashes, hmac, serialization
from cryptography.hazmat.primitives.ciphers.aead import AESGCM
from cryptography.hazmat.primitives.asymmetric.utils import encode_dss_signature
from common import *
LOG = "/tmp/mockpush.jsonl"
b64u = lambda b: base64.urlsafe_b64encode(b).rstrip(b"=").decode()
unb64u = lambda s: base64.urlsafe_b64decode(s + "=" * (-len(s) % 4))
def hm(key, data):
    h = hmac.HMAC(key, hashes.SHA256()); h.update(data); return h.finalize()

class Device:
    """Un téléphone simulé : ses clés p256dh / auth, comme le navigateur les génère."""
    def __init__(s):
        s.priv = ec.generate_private_key(ec.SECP256R1())
        s.pub = s.priv.public_key().public_bytes(serialization.Encoding.X962, serialization.PublicFormat.UncompressedPoint)
        s.auth = os.urandom(16)
    def decrypt(s, body):
        salt, rs, idlen = body[:16], int.from_bytes(body[16:20], "big"), body[20]
        as_pub = body[21:21 + idlen]; data = body[21 + idlen:]
        shared = s.priv.exchange(ec.ECDH(), ec.EllipticCurvePublicKey.from_encoded_point(ec.SECP256R1(), as_pub))
        ikm = hm(hm(s.auth, shared), b"WebPush: info\0" + s.pub + as_pub + b"\x01")
        prk = hm(salt, ikm)
        cek = hm(prk, b"Content-Encoding: aes128gcm\0\x01")[:16]; nonce = hm(prk, b"Content-Encoding: nonce\0\x01")[:12]
        plain = AESGCM(cek).decrypt(nonce, data, None)
        assert plain.endswith(b"\x02") and rs == 4096
        return json.loads(plain[:-1])

def received():
    return [json.loads(l) for l in open(LOG)] if os.path.exists(LOG) else []

def check_vapid(headers, aud):
    m = re.match(r"vapid t=([^,]+), k=(.+)", headers["Authorization"])
    jwt, k = m.group(1), m.group(2)
    h, c, sig = jwt.split(".")
    claims = json.loads(unb64u(c))
    pub = ec.EllipticCurvePublicKey.from_encoded_point(ec.SECP256R1(), unb64u(k))
    raw = unb64u(sig)
    pub.verify(encode_dss_signature(int.from_bytes(raw[:32], "big"), int.from_bytes(raw[32:], "big")), f"{h}.{c}".encode(), ec.ECDSA(hashes.SHA256()))
    return claims["aud"] == aud and headers["Content-Encoding"] == "aes128gcm" and headers["TTL"] == "3600"

open(LOG, "w").close()
a = C(); a.post("login", {"email": "alex@test.bj", "password": "nouveau123"}, "login")
h = a.get("account")
check('data-push-key="' in h and "Activer sur cet appareil" in h, "section Notifications dans Compte")
phone = Device()
sub = {"endpoint": "http://127.0.0.1:9999/ok/telephone-alex", "keys": {"p256dh": b64u(phone.pub), "auth": b64u(phone.auth)}}
r = a.ajax("push_subscribe", sub); check(r.get("ok"), "abonnement de l'appareil enregistré")
a.ajax("push_subscribe", sub)
check(sql("SELECT COUNT(*) FROM push_subscriptions") == "1", "pas de doublon si l'appareil se réabonne")
bad = a.ajax("push_subscribe", {"endpoint": "http://127.0.0.1:9999/x", "keys": {"p256dh": "abc", "auth": "def"}})
check(not bad.get("ok"), "clés invalides refusées")

# Notification de test
r = a.ajax("push_test", {}); time.sleep(0.3)
msgs = received(); check(r.get("ok") and len(msgs) == 1, "notification de test envoyée au service de push")
m = msgs[-1]; body = bytes.fromhex(m["body"])
check(check_vapid(m["headers"], "http://127.0.0.1:9999"), "signature VAPID valide (vérifiée avec cryptography)")
d = phone.decrypt(body)
check(d["title"] == "Notifications activées" and d["url"].endswith("week"), f"le téléphone déchiffre le message : « {d['title']} »")
r2 = a.ajax("push_test", {}); check(not r2.get("ok") and "Patientez" in r2.get("error", ""), "anti-abus : un test toutes les 10 s")

# Rappel par le cron : créneau dans 10 min avec rappel 15 min
now = dt.datetime.now(); st = (now + dt.timedelta(minutes=10)).replace(second=0)
if st.date() == now.date() and st.hour < 23:
    a.post("event", {"title": "Réunion NOC", "start_date": st.date().isoformat(), "start_time": st.strftime("%H:%M"),
                     "end_date": st.date().isoformat(), "end_time": (st + dt.timedelta(minutes=45)).strftime("%H:%M"),
                     "location": "Salle Bohicon", "reminder_minutes": "15", "action": "save", "id": "0", "force": "1"}, "event")
    check("Rappel (notification et email)" in a.get("event"), "libellé du rappel mis à jour")
    n0 = len(received())
    out1 = subprocess.run(["php", ROOT + "/cron/reminders.php"], capture_output=True, text=True).stdout
    time.sleep(0.3)
    new = received()[n0:]
    check(len(new) == 1 and "1 notification(s)" in out1, f"cron : notification envoyée ({out1.strip()[20:]})")
    d = phone.decrypt(bytes.fromhex(new[0]["body"]))
    check(d["title"] == "Réunion NOC" and d["body"].startswith("Dans ") and "Salle Bohicon" in d["body"] and d["tag"].startswith("rappel-"),
          f"contenu du rappel : « {d['title']} — {d['body']} »")
    out2 = subprocess.run(["php", ROOT + "/cron/reminders.php"], capture_output=True, text=True).stdout
    check("0 notification(s)" in out2 and len(received()) == n0 + 1, "pas de doublon au passage suivant du cron")
else:
    print("SKIP rappel (trop proche de minuit)")

# Appareil désinstallé : le service répond 410 -> abonnement supprimé
old = Device()
a.ajax("push_subscribe", {"endpoint": "http://127.0.0.1:9999/gone/vieux-telephone", "keys": {"p256dh": b64u(old.pub), "auth": b64u(old.auth)}})
check(sql("SELECT COUNT(*) FROM push_subscriptions") == "2", "deuxième appareil abonné")
time.sleep(10.5); a.ajax("push_test", {}); time.sleep(0.3)
check(sql("SELECT COUNT(*) FROM push_subscriptions WHERE endpoint LIKE '%gone%'") == "0", "abonnement expiré (410) supprimé automatiquement")

# Désabonnement, isolation entre comptes
b = C(); b.post("login", {"email": "bob@test.bj", "password": "secret123"}, "login")
b.get("account"); b.ajax("push_unsubscribe", {"endpoint": sub["endpoint"]})
check(sql("SELECT COUNT(*) FROM push_subscriptions WHERE endpoint LIKE '%telephone-alex%'") == "1", "un autre compte ne peut pas désabonner l'appareil d'Alex")
a.get("account"); a.ajax("push_unsubscribe", {"endpoint": sub["endpoint"]})
check(sql("SELECT COUNT(*) FROM push_subscriptions") == "0", "désabonnement")
done()