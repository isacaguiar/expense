#!/usr/bin/env bash
# Ensaio local de restauração (TASK-1040, plan §7, CA-5, CA-6): gera um pacote com o backup.sh, exclui uma conta
# DEPOIS dele, restaura o pacote num banco novo e confere que o account:reapply-deletions reaplica a exclusão.
# Roda só no ambiente de teste (MySQL em 3307, contêiner mysql-expense-test) e semeia dados fictícios em ex-db.
# Uso: TEST_DB_PASSWORD=... bash backend/scripts/backup/tests/rehearsal_restore.sh
set -uo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BACKEND="$(cd "$HERE/../../.." && pwd)"
: "${TEST_DB_PASSWORD:?defina TEST_DB_PASSWORD}"
C="${TEST_MYSQL_CONTAINER:-mysql-expense-test}"
SRC_DB="ex-db"
RST_DB="ex-restore"

T="$(mktemp -d)"
PASS=0; FAILS=0
ok() { PASS=$((PASS + 1)); echo "  ok   $*"; }
ko() { FAILS=$((FAILS + 1)); echo "  FALHA $*"; }
check() { local d="$1"; shift; if "$@"; then ok "$d"; else ko "$d"; fi; }
sql() { MSYS_NO_PATHCONV=1 docker exec -e "MYSQL_PWD=$TEST_DB_PASSWORD" "$C" mysql -uroot -N -B "${2:-$SRC_DB}" -e "$1"; }
cleanup() { sql "DROP DATABASE IF EXISTS \`$RST_DB\`" >/dev/null 2>&1; rm -rf "$T"; }
trap cleanup EXIT

win() { cygpath -m "$1"; }
art() { # $1 = DB, $2 = pasta storage; resto = args do artisan
  local db="$1" st="$2"; shift 2
  (cd "$BACKEND" && DB_DATABASE="$db" LARAVEL_STORAGE_PATH="$(win "$st")" php artisan "$@" --env=testing 2>&1)
}

# --- ambiente: chaves, storage fictício, config -------------------------------------------------------------
export GNUPGHOME="$T/gpg-full"; mkdir -p "$GNUPGHOME"; chmod 700 "$GNUPGHOME"
gpg --batch --quiet --passphrase '' --quick-generate-key "ensaio <e@invalid>" rsa2048 encr never 2>/dev/null
FPR="$(gpg --list-keys --with-colons | awk -F: '/^fpr/ {print $10; exit}')"
PUB="$T/gpg-pub"; mkdir -p "$PUB"; chmod 700 "$PUB"
gpg --export "$FPR" | gpg --homedir "$PUB" --batch --quiet --import 2>/dev/null
unset GNUPGHOME

APP="$T/app"; ST="$APP/storage"
mkdir -p "$ST/app/comprovantes/1" "$ST/framework/cache/data" "$ST/logs"
printf 'comprovante-do-ensaio' >"$ST/app/comprovantes/1/a.png"
printf '[client]\nuser=root\npassword=%s\n' "$TEST_DB_PASSWORD" >"$T/mysql.cnf"
cat >"$T/backup.conf" <<CONF
APP_DIR="$APP"
DB_NAME="$SRC_DB"
MYSQL_CNF="$T/mysql.cnf"
GPG_RECIPIENT="$FPR"
WORK_DIR="$T/work"
MIN_FREE_MB=1
MYSQLDUMP_BIN="$HERE/mysqldump-docker.sh"
GNUPGHOME_DIR="$PUB"
CONF
export BACKUP_CONF="$T/backup.conf"

echo "1. semeia o banco de teste e gera o pacote"
SEED="$(cd "$BACKEND" && DB_DATABASE="$SRC_DB" LARAVEL_STORAGE_PATH="$(win "$ST")" php artisan tinker --env=testing --execute="require '$(win "$HERE")/seed_rehearsal.php';" 2>&1)"
IDS="$(echo "$SEED" | sed -n 's/^IDS=//p')"
CARLA="$(echo "$IDS" | cut -d, -f3)"; ANA="$(echo "$IDS" | cut -d, -f1)"
check "usuários criados (ids: $IDS)" test -n "$CARLA"
USERS0="$(sql 'SELECT COUNT(*) FROM ex_users')"; EXP0="$(sql 'SELECT COUNT(*) FROM ex_expenses')"; QUO0="$(sql 'SELECT COUNT(*) FROM ex_quotas')"
PKG="$(bash "$HERE/../backup.sh" --package-only 2>"$T/err")"
check "pacote gerado" test -s "$PKG"

echo "2. depois do pacote: a Carla pede a exclusão"
OUT="$(art "$SRC_DB" "$ST" account:delete carla.ensaio@restauracao.test)"
check "a exclusão passa" bash -c 'echo "$1" | grep -q "excluída"' _ "$OUT"
check "o registro vivo tem a Carla" grep -q "\"user_id\":$CARLA" "$ST/app/ledger/exclusoes.jsonl"
check "no banco de origem a Carla está anonimizada" test "$(sql "SELECT anonymized_at IS NOT NULL FROM ex_users WHERE id=$CARLA")" = "1"

echo "3. restaura o pacote num banco novo (runbook §4 a §6)"
export GNUPGHOME="$T/gpg-full"
gpg --batch --quiet --decrypt "$PKG" >"$T/pacote.tar.gz" 2>/dev/null
unset GNUPGHOME
mkdir -p "$T/restore" && tar -xzf "$T/pacote.tar.gz" -C "$T/restore"
sql "DROP DATABASE IF EXISTS \`$RST_DB\`; CREATE DATABASE \`$RST_DB\` CHARACTER SET utf8mb4" >/dev/null
MSYS_NO_PATHCONV=1 docker exec -i -e "MYSQL_PWD=$TEST_DB_PASSWORD" "$C" mysql -uroot "$RST_DB" <"$T/restore/dump.sql"
check "contagem de usuários igual à de antes da exclusão" test "$(sql 'SELECT COUNT(*) FROM ex_users' "$RST_DB")" = "$USERS0"
check "contagem de despesas igual" test "$(sql 'SELECT COUNT(*) FROM ex_expenses' "$RST_DB")" = "$EXP0"
check "contagem de parcelas igual" test "$(sql 'SELECT COUNT(*) FROM ex_quotas' "$RST_DB")" = "$QUO0"
check "no banco restaurado a Carla voltou como ativa" test "$(sql "SELECT anonymized_at IS NULL FROM ex_users WHERE id=$CARLA" "$RST_DB")" = "1"
mkdir -p "$T/restored/app" && cp -r "$T/restore/comprovantes" "$T/restored/app/"
check "comprovante restaurado idêntico" cmp -s "$ST/app/comprovantes/1/a.png" "$T/restored/app/comprovantes/1/a.png"

echo "4. reaplica as exclusões (restauração parcial: o registro vivo do servidor continua lá)"
OUT="$(art "$RST_DB" "$ST" account:reapply-deletions --dry-run)"
check "--dry-run relata 1 reaplicada e não grava" bash -c 'echo "$1" | grep -q "1 reaplicada" && [ "$2" = "1" ]' _ "$OUT" "$(sql "SELECT anonymized_at IS NULL FROM ex_users WHERE id=$CARLA" "$RST_DB")"
OUT="$(art "$RST_DB" "$ST" account:reapply-deletions)"
check "reaplicação conclui" bash -c 'echo "$1" | grep -q "1 reaplicada"' _ "$OUT"
check "CA-6: a Carla continua excluída no banco restaurado" test "$(sql "SELECT anonymized_at IS NOT NULL FROM ex_users WHERE id=$CARLA" "$RST_DB")" = "1"
check "a Ana não foi tocada" test "$(sql "SELECT anonymized_at IS NULL FROM ex_users WHERE id=$ANA" "$RST_DB")" = "1"
OUT="$(art "$RST_DB" "$ST" account:reapply-deletions)"
check "rodar de novo não faz nada (idempotente)" bash -c 'echo "$1" | grep -q "0 reaplicada(s), 1 já excluída"' _ "$OUT"
check "a saída não traz e-mail nem nome" bash -c '! echo "$1" | grep -qi "restauracao.test"' _ "$OUT"

echo "5. perda total do servidor: só o registro que estava no pacote (limite do runbook §8)"
sql "DROP DATABASE \`$RST_DB\`; CREATE DATABASE \`$RST_DB\` CHARACTER SET utf8mb4" >/dev/null
MSYS_NO_PATHCONV=1 docker exec -i -e "MYSQL_PWD=$TEST_DB_PASSWORD" "$C" mysql -uroot "$RST_DB" <"$T/restore/dump.sql"
mkdir -p "$T/ststorage-novo/app/ledger"
[ -d "$T/restore/ledger" ] && cp -r "$T/restore/ledger/." "$T/ststorage-novo/app/ledger/"
OUT="$(art "$RST_DB" "$T/ststorage-novo" account:reapply-deletions)"
check "o registro do pacote não tem a exclusão feita depois dele" bash -c 'echo "$1" | grep -qiE "nada a reaplicar|0 reaplicada"' _ "$OUT"
check "a Carla segue ativa: é a exclusão que o operador refaz com account:delete" test "$(sql "SELECT anonymized_at IS NULL FROM ex_users WHERE id=$CARLA" "$RST_DB")" = "1"

echo
echo "Resultado: $PASS ok, $FAILS falha(s)"
[ "$FAILS" -eq 0 ]
