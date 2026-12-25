#!/usr/bin/env bash
# Ensaio local de backup.sh (TASK-1037), com MySQL de teste e dados fictícios. Não roda no servidor nem no CI.
# Precisa de: bash, gpg, tar, o contêiner mysql-expense-test (porta 3307) e DB_PASSWORD em $TEST_DB_PASSWORD.
# Uso: TEST_DB_PASSWORD=... bash backend/scripts/backup/tests/test_backup.sh
set -uo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SCRIPT="$HERE/../backup.sh"
: "${TEST_DB_PASSWORD:?defina TEST_DB_PASSWORD}"
DB="${TEST_DB_NAME:-ex-db}"

T="$(mktemp -d)"
trap 'rm -rf "$T"' EXIT
PASS=0
FAILS=0
ok() { PASS=$((PASS + 1)); echo "  ok   $*"; }
ko() { FAILS=$((FAILS + 1)); echo "  FALHA $*"; }
check() { local d="$1"; shift; if "$@"; then ok "$d"; else ko "$d"; fi; }

# chaves de teste (sem senha) e um chaveiro só com a pública
export GNUPGHOME="$T/gpg-full"
mkdir -p "$GNUPGHOME" && chmod 700 "$GNUPGHOME"
gpg --batch --quiet --passphrase '' --quick-generate-key "backup-teste <teste@invalid>" rsa2048 encr never 2>/dev/null
FPR="$(gpg --list-keys --with-colons | awk -F: '/^fpr/ {print $10; exit}')"
PUBHOME="$T/gpg-pub"
mkdir -p "$PUBHOME" && chmod 700 "$PUBHOME"
gpg --export "$FPR" | gpg --homedir "$PUBHOME" --batch --quiet --import 2>/dev/null
unset GNUPGHOME

# app fictício
APP="$T/app"
mkdir -p "$APP/storage/app/comprovantes/7" "$APP/storage/app/avatares/3" "$APP/storage/app/ledger" "$APP/storage/app/outro"
printf 'comprovante-fake' >"$APP/storage/app/comprovantes/7/a.png"
printf 'foto-fake' >"$APP/storage/app/avatares/3/f.png"
printf '{"user_id":1,"at":"2026-12-25T10:00:00Z"}\n' >"$APP/storage/app/ledger/exclusoes.jsonl"
printf 'nao-deve-entrar' >"$APP/storage/app/outro/x.txt"

printf '[client]\nuser=root\npassword=%s\n' "$TEST_DB_PASSWORD" >"$T/mysql.cnf"
WORK="$T/work"
LOG="$T/wrapper.log"
: >"$LOG"
cat >"$T/backup.conf" <<CONF
APP_DIR="$APP"
DB_NAME="$DB"
MYSQL_CNF="$T/mysql.cnf"
GPG_RECIPIENT="$FPR"
WORK_DIR="$WORK"
MIN_FREE_MB=1
MYSQLDUMP_BIN="$HERE/mysqldump-docker.sh"
GNUPGHOME_DIR="$PUBHOME"
CONF
export BACKUP_CONF="$T/backup.conf" WRAPPER_LOG="$LOG"

echo "1. execução normal"
OUT="$(bash "$SCRIPT" --package-only 2>"$T/err")"; RC=$?
check "sai com 0" test "$RC" -eq 0
check "nome d-AAAAMMDD-HHMM.tar.gz.gpg" bash -c '[[ "$(basename "$1")" =~ ^d-[0-9]{8}-[0-9]{4}\.tar\.gz\.gpg$ ]]' _ "$OUT"
check "arquivo existe e não está vazio" test -s "$OUT"
check "sem saída de erro" test ! -s "$T/err"
check "trava e temporários apagados" bash -c '[ ! -e "$1/lock" ] && [ -z "$(ls -A "$1" | grep -v "^out$")" ]' _ "$WORK"

echo "2. criptografia"
check "sem a chave privada não abre" bash -c '! gpg --homedir "$1" --batch --quiet --decrypt "$2" >/dev/null 2>&1' _ "$PUBHOME" "$OUT"
export GNUPGHOME="$T/gpg-full"
gpg --batch --quiet --decrypt "$OUT" >"$T/pacote.tar.gz" 2>/dev/null
check "com a chave privada abre" test -s "$T/pacote.tar.gz"
unset GNUPGHOME
mkdir -p "$T/restore" && tar -xzf "$T/pacote.tar.gz" -C "$T/restore"

echo "3. conteúdo"
check "dump com tabela do app" grep -q 'CREATE TABLE `ex_users`' "$T/restore/dump.sql"
check "hash do dump bate com o MANIFEST" bash -c '[ "$(sha256sum "$1/dump.sql" | cut -d" " -f1)" = "$(sed -n "s/^dump_sha256=//p" "$1/MANIFEST.txt")" ]' _ "$T/restore"
check "comprovante idêntico" cmp -s "$APP/storage/app/comprovantes/7/a.png" "$T/restore/comprovantes/7/a.png"
check "foto idêntica" cmp -s "$APP/storage/app/avatares/3/f.png" "$T/restore/avatares/3/f.png"
check "registro de exclusões idêntico" cmp -s "$APP/storage/app/ledger/exclusoes.jsonl" "$T/restore/ledger/exclusoes.jsonl"
check "pasta fora da lista não entra" test ! -e "$T/restore/outro"

echo "4. senha fora da linha de comando"
check "o mysqldump não recebeu a senha" bash -c '! grep -q -- "$1" "$2"' _ "$TEST_DB_PASSWORD" "$LOG"
check "recebeu --defaults-extra-file e --single-transaction" bash -c 'grep -q -- "--single-transaction" "$1"' _ "$LOG"

echo "5. espaço livre insuficiente"
sed -i 's/^MIN_FREE_MB=.*/MIN_FREE_MB=99999999/' "$T/backup.conf"
bash "$SCRIPT" --package-only >"$T/o2" 2>"$T/e2"; RC=$?
check "aborta com código diferente de 0" test "$RC" -ne 0
check "explica o motivo" grep -q 'espaço livre insuficiente' "$T/e2"
check "não deixa trava nem temporário" bash -c '[ ! -e "$1/lock" ] && ! ls "$1"/stage.* >/dev/null 2>&1' _ "$WORK"
sed -i 's/^MIN_FREE_MB=.*/MIN_FREE_MB=1/' "$T/backup.conf"

echo "6. falha do dump limpa os temporários"
cp "$T/backup.conf" "$T/backup.conf.bak"
echo 'MYSQLDUMP_BIN="false"' >>"$T/backup.conf"
bash "$SCRIPT" --package-only >"$T/o3" 2>"$T/e3"; RC=$?
check "aborta com código diferente de 0" test "$RC" -ne 0
check "avisa que o mysqldump falhou" grep -q 'mysqldump falhou' "$T/e3"
check "não deixa trava nem temporário" bash -c '[ ! -e "$1/lock" ] && ! ls "$1"/stage.* >/dev/null 2>&1' _ "$WORK"
cp "$T/backup.conf.bak" "$T/backup.conf"

echo "7. trava de execução simultânea"
mkdir -p "$WORK/lock"
bash "$SCRIPT" --package-only >"$T/o4" 2>"$T/e4"; RC=$?
check "recusa com código diferente de 0" test "$RC" -ne 0
check "avisa da trava" grep -q 'outra execução' "$T/e4"
check "não apaga a trava alheia" test -d "$WORK/lock"
rmdir "$WORK/lock"

REMOTE="$T/remote"
printf '\nRCLONE_BIN="%s"\nRCLONE_REMOTE="stub:expense-backups"\n' "$HERE/rclone-local.sh" >>"$T/backup.conf"
export STUB_REMOTE_ROOT="$REMOTE"
seed() { # recria o destino com arquivos de datas variadas e limpa o pacote que o --package-only deixou
  rm -f "$WORK"/out/* 2>/dev/null
  rm -rf "$REMOTE" && mkdir -p "$REMOTE/expense-backups"
  for n in d-20261223-0300 d-20261217-0300 d-20261216-0300 d-20261201-0300 w-20261129-0300 w-20261125-0300 w-20261101-0300; do
    printf 'velho' >"$REMOTE/expense-backups/$n.tar.gz.gpg"
  done
  printf 'nota' >"$REMOTE/expense-backups/notas.txt"
  printf 'x' >"$REMOTE/expense-backups/d-abc.tar.gz.gpg"
}
has() { test -e "$REMOTE/expense-backups/$1"; }
run() { BACKUP_FAKE_NOW="$1" bash "$SCRIPT" >"$T/o" 2>"$T/e"; }

echo "8. envio e retenção num dia de semana (quarta, 2026-12-23)"
seed
run "2026-12-23 03:00" ; RC=$?
check "sai com 0 e sem saída" bash -c '[ "$1" -eq 0 ] && [ ! -s "$2" ] && [ ! -s "$3" ]' _ "$RC" "$T/o" "$T/e"
check "o pacote de hoje está no destino com o tamanho certo" bash -c '[ "$(wc -c <"$1")" -gt 1000 ]' _ "$REMOTE/expense-backups/d-20261223-0300.tar.gz.gpg"
check "o pacote de hoje abre com a chave privada" bash -c 'GNUPGHOME="$1" gpg --batch --quiet --decrypt "$2" 2>/dev/null | tar -tzf - | grep -q dump.sql' _ "$T/gpg-full" "$REMOTE/expense-backups/d-20261223-0300.tar.gz.gpg"
check "não é domingo: nada de w- de hoje" bash -c '! ls "$1"/w-20261223* >/dev/null 2>&1' _ "$REMOTE/expense-backups"
check "d- de 6 dias fica" has d-20261217-0300.tar.gz.gpg
check "d- de 7 dias sai" bash -c '! test -e "$1"' _ "$REMOTE/expense-backups/d-20261216-0300.tar.gz.gpg"
check "d- de 22 dias sai" bash -c '! test -e "$1"' _ "$REMOTE/expense-backups/d-20261201-0300.tar.gz.gpg"
check "w- de 24 dias fica" has w-20261129-0300.tar.gz.gpg
check "w- de 28 dias sai" bash -c '! test -e "$1"' _ "$REMOTE/expense-backups/w-20261125-0300.tar.gz.gpg"
check "w- de 52 dias sai" bash -c '! test -e "$1"' _ "$REMOTE/expense-backups/w-20261101-0300.tar.gz.gpg"
check "arquivo alheio e nome fora do padrão não são tocados" bash -c 'test -e "$1/notas.txt" && test -e "$1/d-abc.tar.gz.gpg"' _ "$REMOTE/expense-backups"
check "o pacote local não fica no servidor" bash -c '! ls "$1"/out/d-* >/dev/null 2>&1' _ "$WORK"

echo "9. domingo (2026-12-27): sobe também o w-"
seed
run "2026-12-27 03:00" ; RC=$?
check "sai com 0" test "$RC" -eq 0
check "d- e w- de hoje no destino, iguais" bash -c 'cmp -s "$1/d-20261227-0300.tar.gz.gpg" "$1/w-20261227-0300.tar.gz.gpg"' _ "$REMOTE/expense-backups"

echo "10. envio falha: nada é apagado"
seed
STUB_FAIL_COPY=1 run "2026-12-23 03:00" ; RC=$?
check "sai com código diferente de 0" test "$RC" -ne 0
check "explica que o envio falhou" grep -q 'envio de d-' "$T/e"
check "todos os antigos continuam" bash -c 'test -e "$1/d-20261201-0300.tar.gz.gpg" && test -e "$1/w-20261101-0300.tar.gz.gpg"' _ "$REMOTE/expense-backups"
check "sem pacote local nem trava" bash -c '! ls "$1"/out/d-* >/dev/null 2>&1 && [ ! -e "$1/lock" ]' _ "$WORK"

echo "11. envio chega truncado: nada é apagado"
seed
STUB_TRUNCATE=1 run "2026-12-23 03:00" ; RC=$?
check "sai com código diferente de 0" test "$RC" -ne 0
check "avisa que o envio não confere" grep -q 'não confere' "$T/e"
check "todos os antigos continuam" bash -c 'test -e "$1/d-20261201-0300.tar.gz.gpg" && test -e "$1/w-20261101-0300.tar.gz.gpg"' _ "$REMOTE/expense-backups"

echo "12. configuração sem destino"
grep -v '^RCLONE_REMOTE=' "$T/backup.conf" >"$T/sem-destino.conf"
BACKUP_CONF="$T/sem-destino.conf" bash "$SCRIPT" >"$T/o" 2>"$T/e"; RC=$?
check "recusa com código diferente de 0" test "$RC" -ne 0
check "diz que falta o destino" grep -q 'RCLONE_REMOTE' "$T/e"

VERIFY="$HERE/../verify.sh"
vseed() { rm -rf "$REMOTE" && mkdir -p "$REMOTE/expense-backups"; }
vfile() { head -c "$2" /dev/zero >"$REMOTE/expense-backups/$1"; }
vrun() { BACKUP_FAKE_NOW="$1" bash "$VERIFY" >"$T/vo" 2>"$T/ve"; }

echo "13. verify.sh (agora = 2026-12-23 12:00 UTC)"
vseed; vfile d-20261223-0300.tar.gz.gpg 50000
vrun "2026-12-23 12:00"; RC=$?
check "cópia de hoje, tamanho normal: sai com 0 e em silêncio" bash -c '[ "$1" -eq 0 ] && [ ! -s "$2" ] && [ ! -s "$3" ]' _ "$RC" "$T/vo" "$T/ve"

vseed; vfile d-20261222-1300.tar.gz.gpg 50000
vrun "2026-12-23 12:00"; RC=$?
check "cópia de 23 h atrás ainda vale" test "$RC" -eq 0

vseed; vfile d-20261222-0300.tar.gz.gpg 50000; vfile w-20261223-0300.tar.gz.gpg 50000
vrun "2026-12-23 12:00"; RC=$?
check "cópia de 33 h atrás falha, mesmo com w- de hoje" test "$RC" -ne 0
check "diz a idade" grep -q 'tem 33 h' "$T/ve"

vseed
vrun "2026-12-23 12:00"; RC=$?
check "destino vazio falha" test "$RC" -ne 0
check "diz que não há cópia" grep -q 'nenhuma cópia' "$T/ve"

vseed; vfile d-20261223-0300.tar.gz.gpg 100
vrun "2026-12-23 12:00"; RC=$?
check "pacote pequeno falha" test "$RC" -ne 0
check "cita dump vazio" grep -q 'dump vazio' "$T/ve"

vseed; vfile d-20261223-0300.tar.gz.gpg $((201 * 1024 * 1024))
vrun "2026-12-23 12:00"; RC=$?
check "pacote acima de 200 MB falha" test "$RC" -ne 0
check "cita a decisão da cópia cheia" grep -q 'cópia cheia' "$T/ve"
rm -f "$REMOTE/expense-backups/d-20261223-0300.tar.gz.gpg"

vseed; vfile d-20261223-0300.tar.gz.gpg 50000; vfile d-20261222-0300.tar.gz.gpg 100
vrun "2026-12-23 12:00"; RC=$?
check "vale a cópia mais recente, não a menor" test "$RC" -eq 0

vseed; vfile d-20261223-0300.tar.gz.gpg 50000
STUB_FAIL_LSF=1 vrun "2026-12-23 12:00"; RC=$?
check "destino inalcançável falha com mensagem" bash -c '[ "$1" -ne 0 ] && grep -q "listar o destino" "$2"' _ "$RC" "$T/ve"

echo
echo "Resultado: $PASS ok, $FAILS falha(s)"
[ "$FAILS" -eq 0 ]
