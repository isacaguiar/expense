#!/usr/bin/env bash
# Backup do banco e dos arquivos enviados (feature 20261225-politica-backup-banco-producao, plan §1, §2, §4, §6).
#
# Gera UM pacote criptografado com:
#   dump.sql       - mysqldump --single-transaction do banco
#   MANIFEST.txt   - data, banco e hash do dump
#   comprovantes/, avatares/, ledger/ - de storage/app (o que existir)
# O pacote sai como d-AAAAMMDD-HHMM.tar.gz.gpg, criptografado só com a chave PÚBLICA do gpg.
#
# Silencioso quando dá certo; em erro escreve em stderr e sai com código diferente de 0 (o cron do cPanel envia a
# saída por e-mail). A senha do MySQL só vai pelo arquivo de opções (--defaults-extra-file), nunca na linha de comando.
#
# Uso (TASK-1037): backup.sh --package-only [--out PASTA]
#   Gera o pacote em PASTA (padrão: $WORK_DIR/out) e imprime o caminho dele. O envio ao Google Drive e a retenção
#   entram na TASK-1038.
set -Eeuo pipefail
umask 077

fail() {
  echo "backup: erro: $*" >&2
  exit 1
}

PACKAGE_ONLY=0
OUT_DIR=""
while [ "$#" -gt 0 ]; do
  case "$1" in
    --package-only) PACKAGE_ONLY=1 ;;
    --out)
      shift
      [ "$#" -gt 0 ] || fail "--out precisa de uma pasta"
      OUT_DIR="$1"
      ;;
    *) fail "argumento desconhecido: $1" ;;
  esac
  shift
done

[ "$PACKAGE_ONLY" -eq 1 ] || fail "o envio ao Drive ainda não existe (TASK-1038); use --package-only"

# --- configuração -----------------------------------------------------------------------------------------------
BACKUP_CONF="${BACKUP_CONF:-$HOME/.expense-backup/backup.conf}"
[ -r "$BACKUP_CONF" ] || fail "configuração ilegível: $BACKUP_CONF"
# shellcheck disable=SC1090
. "$BACKUP_CONF"

: "${APP_DIR:?APP_DIR não definido}"
: "${DB_NAME:?DB_NAME não definido}"
: "${MYSQL_CNF:?MYSQL_CNF não definido}"
: "${GPG_RECIPIENT:?GPG_RECIPIENT não definido}"
: "${WORK_DIR:?WORK_DIR não definido}"
MIN_FREE_MB="${MIN_FREE_MB:-1024}"
MYSQLDUMP_BIN="${MYSQLDUMP_BIN:-mysqldump}"
GPG_BIN="${GPG_BIN:-gpg}"
TAR_BIN="${TAR_BIN:-tar}"
if [ -n "${GNUPGHOME_DIR:-}" ]; then
  export GNUPGHOME="$GNUPGHOME_DIR"
fi

STORAGE_APP="$APP_DIR/storage/app"
[ -d "$STORAGE_APP" ] || fail "pasta inexistente: $STORAGE_APP"
[ -r "$MYSQL_CNF" ] || fail "arquivo de opções do MySQL ilegível: $MYSQL_CNF"
[ -n "$OUT_DIR" ] || OUT_DIR="$WORK_DIR/out"

mkdir -p "$WORK_DIR" "$OUT_DIR"

# --- trava: uma execução por vez --------------------------------------------------------------------------------
LOCK="$WORK_DIR/lock"
mkdir "$LOCK" 2>/dev/null || fail "outra execução em andamento ou trava velha em $LOCK"

STAMP="$(date -u +%Y%m%d-%H%M)"
STAGE="$WORK_DIR/stage.$$"
PARTIAL="$OUT_DIR/.d-$STAMP.partial.$$"
FINAL="$OUT_DIR/d-$STAMP.tar.gz.gpg"

cleanup() {
  rm -rf "$STAGE" "$LOCK" 2>/dev/null || true
  rm -f "$PARTIAL" "$WORK_DIR/pacote.$$.tar.gz" 2>/dev/null || true
}
trap cleanup EXIT

mkdir -p "$STAGE"

# --- espaço livre -----------------------------------------------------------------------------------------------
STORAGE_KB="$(du -sk "$STORAGE_APP" | cut -f1)"
FREE_KB="$(df -Pk "$WORK_DIR" | awk 'NR==2 {print $4}')"
NEED_KB=$((STORAGE_KB * 3))
MIN_KB=$((MIN_FREE_MB * 1024))
[ "$NEED_KB" -ge "$MIN_KB" ] || NEED_KB="$MIN_KB"
[ "$FREE_KB" -ge "$NEED_KB" ] || fail "espaço livre insuficiente em $WORK_DIR: ${FREE_KB} KB livres, exigidos ${NEED_KB} KB"

# --- dump -------------------------------------------------------------------------------------------------------
"$MYSQLDUMP_BIN" --defaults-extra-file="$MYSQL_CNF" \
  --single-transaction --quick --routines --triggers --no-tablespaces \
  --default-character-set=utf8mb4 "$DB_NAME" >"$STAGE/dump.sql" || fail "mysqldump falhou"

[ -s "$STAGE/dump.sql" ] || fail "o dump saiu vazio"
tail -n 5 "$STAGE/dump.sql" | grep -q '^-- Dump completed' || fail "o dump não termina com 'Dump completed' (incompleto)"

DUMP_HASH="$(sha256sum "$STAGE/dump.sql" | cut -d' ' -f1)"
{
  echo "criado_em_utc=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  echo "banco=$DB_NAME"
  echo "dump_sha256=$DUMP_HASH"
} >"$STAGE/MANIFEST.txt"

# --- empacota (só as pastas que existem) ------------------------------------------------------------------------
DIRS=()
for d in comprovantes avatares ledger; do
  [ -d "$STORAGE_APP/$d" ] && DIRS+=("$d")
done

TAR_ARGS=(-czf "$WORK_DIR/pacote.$$.tar.gz" -C "$STAGE" dump.sql MANIFEST.txt)
if [ "${#DIRS[@]}" -gt 0 ]; then
  TAR_ARGS+=(-C "$STORAGE_APP" "${DIRS[@]}")
fi
"$TAR_BIN" "${TAR_ARGS[@]}" || fail "tar falhou"
rm -rf "$STAGE"

# --- criptografa só com a chave pública -------------------------------------------------------------------------
"$GPG_BIN" --batch --quiet --yes --no-tty --trust-model always --compress-algo none \
  --encrypt --recipient "$GPG_RECIPIENT" --output "$PARTIAL" "$WORK_DIR/pacote.$$.tar.gz" || fail "gpg falhou"
[ -s "$PARTIAL" ] || fail "o pacote criptografado saiu vazio"
rm -f "$WORK_DIR/pacote.$$.tar.gz"

mv "$PARTIAL" "$FINAL"
echo "$FINAL"
