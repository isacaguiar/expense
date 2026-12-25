#!/usr/bin/env bash
# Confere a cópia do dia no destino (feature 20261225-politica-backup-banco-producao, plan §6, R6, CA-4).
#
# Roda por outro cron, ao meio-dia, depois do backup.sh da madrugada. Cobre o caso em que o cron da madrugada nem
# chegou a rodar (e por isso nem gerou e-mail de erro) e o caso do token do Drive revogado.
# Falha (stderr + código diferente de 0) quando:
#   a) não há d-* com no máximo MAX_AGE_HOURS (26) horas, contadas pela data UTC no nome do arquivo;
#   b) o d-* mais recente tem menos de MIN_PACKAGE_BYTES (suspeita de dump vazio);
#   c) o d-* mais recente passa de MAX_PACKAGE_MB (200): gatilho para reabrir a decisão da cópia cheia (plan §1).
# Silencioso e com código 0 quando tudo está certo.
set -Eeuo pipefail

fail() {
  echo "verify: erro: $*" >&2
  exit 1
}

BACKUP_CONF="${BACKUP_CONF:-$HOME/.expense-backup/backup.conf}"
[ -r "$BACKUP_CONF" ] || fail "configuração ilegível: $BACKUP_CONF"
# shellcheck disable=SC1090
. "$BACKUP_CONF"

: "${RCLONE_REMOTE:?RCLONE_REMOTE não definido}"
RCLONE_BIN="${RCLONE_BIN:-rclone}"
MAX_AGE_HOURS="${MAX_AGE_HOURS:-26}"
MIN_PACKAGE_BYTES="${MIN_PACKAGE_BYTES:-20000}"
MAX_PACKAGE_MB="${MAX_PACKAGE_MB:-200}"
if [ -n "${RCLONE_CONFIG_FILE:-}" ]; then
  export RCLONE_CONFIG="$RCLONE_CONFIG_FILE"
fi

# BACKUP_FAKE_NOW existe só para o ensaio local fixar a data; em produção fica vazio.
now_utc() { date -u ${BACKUP_FAKE_NOW:+-d "$BACKUP_FAKE_NOW"} "$@"; }

LIST="$("$RCLONE_BIN" lsf "${RCLONE_REMOTE%/}" --files-only --format sp --separator ';')" || fail "não consegui listar o destino ($RCLONE_REMOTE)"

NOW_EPOCH="$(now_utc +%s)"
BEST_EPOCH=0
BEST_SIZE=0
BEST_NAME=""
while IFS=';' read -r size name; do
  [[ "$name" =~ ^d-([0-9]{4})([0-9]{2})([0-9]{2})-([0-9]{2})([0-9]{2})\.tar\.gz\.gpg$ ]] || continue
  epoch="$(date -u -d "${BASH_REMATCH[1]}-${BASH_REMATCH[2]}-${BASH_REMATCH[3]} ${BASH_REMATCH[4]}:${BASH_REMATCH[5]}" +%s 2>/dev/null)" || continue
  if [ "$epoch" -gt "$BEST_EPOCH" ]; then
    BEST_EPOCH="$epoch"
    BEST_SIZE="$size"
    BEST_NAME="$name"
  fi
done <<<"$LIST"

[ -n "$BEST_NAME" ] || fail "não há nenhuma cópia d-* no destino ($RCLONE_REMOTE)"

AGE_HOURS=$(((NOW_EPOCH - BEST_EPOCH) / 3600))
[ "$AGE_HOURS" -le "$MAX_AGE_HOURS" ] || fail "a cópia mais recente ($BEST_NAME) tem ${AGE_HOURS} h; o limite é ${MAX_AGE_HOURS} h"
[ "$BEST_SIZE" -ge "$MIN_PACKAGE_BYTES" ] || fail "a cópia $BEST_NAME é pequena demais (${BEST_SIZE} bytes; mínimo ${MIN_PACKAGE_BYTES}): suspeita de dump vazio"
MAX_BYTES=$((MAX_PACKAGE_MB * 1024 * 1024))
[ "$BEST_SIZE" -le "$MAX_BYTES" ] || fail "a cópia $BEST_NAME passou de ${MAX_PACKAGE_MB} MB (${BEST_SIZE} bytes): reabrir a decisão da cópia cheia (plan §1)"
