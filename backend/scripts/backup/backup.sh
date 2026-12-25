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
# Uso:
#   backup.sh                       gera o pacote, envia ao Google Drive (rclone), confere o envio e aplica a retenção
#   backup.sh --package-only [--out PASTA]
#                                   só gera o pacote em PASTA (padrão: $WORK_DIR/out) e imprime o caminho dele
#
# Retenção (specify D4, plan §6): d-* por 7 dias (hoje e os 6 anteriores) e w-* por 28 dias. Aos domingos (UTC) o
# mesmo pacote também sobe como w-*. A retenção só roda DEPOIS de o envio do dia ser conferido (existe no destino
# e tem o mesmo tamanho); se o envio falhar, nada é apagado.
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
RCLONE_BIN="${RCLONE_BIN:-rclone}"
DAILY_KEEP_DAYS="${DAILY_KEEP_DAYS:-7}"
WEEKLY_KEEP_DAYS="${WEEKLY_KEEP_DAYS:-28}"
if [ "$PACKAGE_ONLY" -eq 0 ]; then
  : "${RCLONE_REMOTE:?RCLONE_REMOTE não definido (ex.: gdrive-backup:expense-backups)}"
fi
if [ -n "${RCLONE_CONFIG_FILE:-}" ]; then
  export RCLONE_CONFIG="$RCLONE_CONFIG_FILE"
fi

STORAGE_APP="$APP_DIR/storage/app"
[ -d "$STORAGE_APP" ] || fail "pasta inexistente: $STORAGE_APP"
[ -r "$MYSQL_CNF" ] || fail "arquivo de opções do MySQL ilegível: $MYSQL_CNF"
[ -n "$OUT_DIR" ] || OUT_DIR="$WORK_DIR/out"

mkdir -p "$WORK_DIR" "$OUT_DIR"

# --- trava: uma execução por vez --------------------------------------------------------------------------------
LOCK="$WORK_DIR/lock"
mkdir "$LOCK" 2>/dev/null || fail "outra execução em andamento ou trava velha em $LOCK"

# BACKUP_FAKE_NOW existe só para o ensaio local fixar a data (retenção e domingo); em produção fica vazio.
now_utc() { date -u ${BACKUP_FAKE_NOW:+-d "$BACKUP_FAKE_NOW"} "$@"; }

STAMP="$(now_utc +%Y%m%d-%H%M)"
STAGE="$WORK_DIR/stage.$$"
PARTIAL="$OUT_DIR/.d-$STAMP.partial.$$"
FINAL="$OUT_DIR/d-$STAMP.tar.gz.gpg"

cleanup() {
  rm -rf "$STAGE" "$LOCK" 2>/dev/null || true
  rm -f "$PARTIAL" "$WORK_DIR/pacote.$$.tar.gz" "$WORK_DIR/lista.$$" 2>/dev/null || true
  # Fora do --package-only o pacote local é só trânsito: o que vale é a cópia no destino.
  if [ "$PACKAGE_ONLY" -eq 0 ]; then
    rm -f "$FINAL" 2>/dev/null || true
  fi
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

if [ "$PACKAGE_ONLY" -eq 1 ]; then
  echo "$FINAL"
  exit 0
fi

# --- envio e conferência ----------------------------------------------------------------------------------------
REMOTE_DIR="${RCLONE_REMOTE%/}"
LOCAL_SIZE="$(wc -c <"$FINAL" | tr -d ' ')"

remote_size() { # $1 = nome do arquivo; imprime o tamanho no destino ou nada
  "$RCLONE_BIN" lsf "$REMOTE_DIR" --files-only --format sp --separator ';' 2>/dev/null |
    awk -F';' -v n="$1" '$2 == n {print $1}' | head -n 1
}

send() { # $1 = nome no destino
  "$RCLONE_BIN" copyto "$FINAL" "$REMOTE_DIR/$1" || fail "envio de $1 ao destino falhou"
  got="$(remote_size "$1")"
  [ "$got" = "$LOCAL_SIZE" ] || fail "envio de $1 não confere: destino com '${got:-nada}', local com $LOCAL_SIZE bytes"
}

send "d-$STAMP.tar.gz.gpg"
if [ "$(now_utc +%u)" = "7" ]; then
  send "w-$STAMP.tar.gz.gpg"
fi

# --- retenção: só chega aqui com o envio de hoje conferido ------------------------------------------------------
TODAY_EPOCH="$(date -u -d "${STAMP:0:8}" +%s)"
"$RCLONE_BIN" lsf "$REMOTE_DIR" --files-only --format p 2>/dev/null >"$WORK_DIR/lista.$$" || fail "não consegui listar o destino para a retenção"
while IFS= read -r name; do
  case "$name" in
    d-*) keep="$DAILY_KEEP_DAYS" ;;
    w-*) keep="$WEEKLY_KEEP_DAYS" ;;
    *) continue ;;
  esac
  [[ "$name" =~ ^[dw]-([0-9]{8})-[0-9]{4}\.tar\.gz\.gpg$ ]] || continue
  file_epoch="$(date -u -d "${BASH_REMATCH[1]}" +%s 2>/dev/null)" || continue
  age_days=$(((TODAY_EPOCH - file_epoch) / 86400))
  if [ "$age_days" -ge "$keep" ]; then
    "$RCLONE_BIN" deletefile "$REMOTE_DIR/$name" || fail "não consegui apagar $name do destino"
  fi
done <"$WORK_DIR/lista.$$"
rm -f "$WORK_DIR/lista.$$"
