#!/usr/bin/env bash
# Tests de bout en bout : inscription, créneaux, conflits, import, API, sécurité, notifications...
# L'application tourne avec « php -S » sur une base de TEST dédiée, recréée à chaque lancement.
#
#   tests/e2e/run.sh
#
# Variables (facultatives) :
#   E2E_MYSQL   client MySQL avec ses options          (défaut : "mariadb -uroot")
#   E2E_DB      base de test, EFFACÉE au lancement       (défaut : edt_e2e)
#   E2E_DB_HOST / E2E_DB_USER / E2E_DB_PASS            accès de l'application à cette base
#   E2E_PORT    port du serveur PHP de test             (défaut : 8090)
# Prérequis : PHP 8.1+ (pdo_mysql, curl, openssl, zip, mbstring), MariaDB/MySQL, Python 3 + cryptography.
set -euo pipefail
cd "$(dirname "$0")/../.."
ROOT=$(pwd)

export E2E_MYSQL=${E2E_MYSQL:-"mariadb -uroot"}
export E2E_DB=${E2E_DB:-edt_e2e}
export E2E_ROOT=$ROOT
PORT=${E2E_PORT:-8090}
export BASE="http://127.0.0.1:$PORT/"
export EDT_CONFIG="$ROOT/tests/e2e/config.test.php"

if [[ "$E2E_DB" == "emploi_du_temps" ]]; then
  echo "Refusé : E2E_DB ne doit pas être votre vraie base (elle est effacée)." >&2; exit 1
fi

# Configuration de test : clés de notification jetables, emails écrits dans storage/mail.log
KEYS=$(php cron/vapid-keys.php)
PUB=$(sed -n "s/.*'public_key' *=> *'\([^']*\)'.*/\1/p" <<<"$KEYS")
PRIV=$(sed -n "s/.*'private_key' *=> *\"\([^\"]*\)\".*/\1/p" <<<"$KEYS")
cat > "$EDT_CONFIG" <<PHP
<?php
return ['db'=>['host'=>'${E2E_DB_HOST:-127.0.0.1}','port'=>3306,'name'=>'$E2E_DB','user'=>'${E2E_DB_USER:-root}','pass'=>'${E2E_DB_PASS:-}','charset'=>'utf8mb4'],
'app'=>['name'=>'Mon Emploi du Temps','timezone'=>'Africa/Porto-Novo','url'=>'http://127.0.0.1:$PORT','registration_open'=>true,'require_email_verification'=>true,'debug'=>true],
'mail'=>['brevo_api_key'=>'','from_email'=>'no-reply@test.bj','from_name'=>'EDT'],
'push'=>['public_key'=>'$PUB','private_key'=>"$PRIV",'subject'=>'mailto:test@exemple.com','allow_insecure_endpoints'=>true],
];
PHP

db() { $E2E_MYSQL "$@"; }
reset_db() {
  db -e "DROP DATABASE IF EXISTS \`$E2E_DB\`; CREATE DATABASE \`$E2E_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  db "$E2E_DB" < sql/schema.sql
}

: > storage/mail.log
php -S 127.0.0.1:$PORT -t public public/router.php >/tmp/edt-e2e-php.log 2>&1 & PHP_PID=$!
python3 tests/e2e/mockpush.py & PUSH_PID=$!
trap 'kill $PHP_PID $PUSH_PID 2>/dev/null; rm -f "$EDT_CONFIG"' EXIT
sleep 1

reset_db
FAILED=0
for t in tests/e2e/test_*.py; do
  # Les suites suivantes repartent des comptes créés par la première (Alex et Bob, actifs)
  db "$E2E_DB" -e "UPDATE users SET disabled_at = NULL; DELETE FROM email_throttle; DELETE FROM api_rate; DELETE FROM login_attempts; DELETE FROM push_subscriptions" 2>/dev/null || true
  if out=$(python3 "$t" 2>&1); then status=ok; else status=ÉCHEC; FAILED=1; fi
  printf '%-34s %s  (%s)\n' "$(basename "$t")" "$status" "$(grep -c '^OK ' <<<"$out") vérifications réussies"
  [[ $status == ok ]] || grep -E "^FAIL|Traceback|Error|File \".*test_" <<<"$out" | sed 's/^/    /'
done
[[ $FAILED == 0 ]] && echo "Tous les tests de bout en bout sont passés." || { echo "Des tests ont échoué." >&2; exit 1; }
