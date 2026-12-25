#!/usr/bin/env bash
# Só para o ensaio local (test_backup.sh): imita o subconjunto do `rclone` que o backup.sh usa (copyto, lsf,
# deletefile) sobre uma pasta local. O remote "nome:caminho" vira $STUB_REMOTE_ROOT/caminho. NÃO prova o
# comportamento do rclone real com o Drive: isso é conferido na TASK-1042.
# Injeção de falha: STUB_FAIL_COPY=1 (copyto falha), STUB_TRUNCATE=1 (copyto grava arquivo menor), STUB_FAIL_LSF=1 (lsf falha).
set -euo pipefail
root="${STUB_REMOTE_ROOT:?}"
cmd="$1"
shift
path_of() { echo "$root/${1#*:}"; }

case "$cmd" in
  copyto)
    [ "${STUB_FAIL_COPY:-0}" = 1 ] && { echo "stub: copyto falhou" >&2; exit 1; }
    src="$1"
    dst="$(path_of "$2")"
    mkdir -p "$(dirname "$dst")"
    cp "$src" "$dst"
    [ "${STUB_TRUNCATE:-0}" = 1 ] && head -c 10 "$src" >"$dst"
    exit 0
    ;;
  lsf)
    [ "${STUB_FAIL_LSF:-0}" = 1 ] && { echo "stub: lsf falhou" >&2; exit 1; }
    dir="$(path_of "$1")"
    shift
    fmt="p"
    sep=";"
    while [ "$#" -gt 0 ]; do
      case "$1" in
        --format) fmt="$2"; shift ;;
        --separator) sep="$2"; shift ;;
      esac
      shift
    done
    [ -d "$dir" ] || exit 0
    for f in "$dir"/*; do
      [ -f "$f" ] || continue
      n="$(basename "$f")"
      case "$fmt" in
        p) echo "$n" ;;
        sp) echo "$(wc -c <"$f" | tr -d ' ')$sep$n" ;;
      esac
    done
    exit 0
    ;;
  deletefile)
    rm -f "$(path_of "$1")"
    exit 0
    ;;
  *) echo "stub: comando não suportado: $cmd" >&2; exit 2 ;;
esac
