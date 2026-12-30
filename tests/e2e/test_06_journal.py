from common import *
import time
CFG = os.environ["EDT_CONFIG"]; orig = open(CFG).read()
a = C(); a.post("login", {"email": "alex@test.bj", "password": "nouveau123"}, "login")
h = a.get("admin"); check("aucun échec récent" in h, "journal vide au départ")
# email : fausse clé Brevo, réseau coupé dans ce bac à sable -> échec
open(CFG, "w").write(orig.replace("'brevo_api_key'=>''", "'brevo_api_key'=>'xkeysib-faux','brevo_endpoint'=>'http://127.0.0.1:9999/err/brevo'")); time.sleep(3)
try:
    C().post("forgot", {"email": "bob@test.bj"}, "forgot")
finally:
    open(CFG, "w").write(orig); time.sleep(3)
# notification : service de push en panne (500)
sql("INSERT INTO push_subscriptions (user_id,endpoint,endpoint_hash,p256dh,auth) VALUES (1,'http://127.0.0.1:9999/err/x',SHA2('err',256),'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4','BTBZMqHH6r4Tts7J_aSIgg')")
a.get("account"); r = a.ajax("push_test", {})
h = a.get("admin")
check("2 dans les dernières 24 h" in h, "admin : 2 échecs signalés")
check("Échec d&#039;envoi à b***@test.bj" in h, "échec d'email journalisé, adresse masquée")
check("réponse HTTP 500" in h, "échec de notification journalisé")
check(sql("SELECT COUNT(*) FROM app_log") == "2", "2 lignes dans app_log")
sql("UPDATE app_log SET created_at = NOW() - INTERVAL 40 DAY")
subprocess.run(["php", ROOT + "/cron/reminders.php"], capture_output=True)
check(sql("SELECT COUNT(*) FROM app_log") == "0", "le cron efface les entrées de plus de 30 jours")
done()