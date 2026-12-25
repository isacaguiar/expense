#!/usr/bin/env bash
# Só para o ensaio local (test_backup.sh): faz o papel do `mysqldump` do servidor usando o contêiner de teste.
# Lê a senha do --defaults-extra-file e a passa por variável de ambiente ao contêiner; registra os argumentos
# recebidos em $WRAPPER_LOG para o teste provar que a senha não veio pela linha de comando.
set -euo pipefail
cnf=""
rest=()
for a in "$@"; do
  case "$a" in
    --defaults-extra-file=*) cnf="${a#*=}" ;;
    *) rest+=("$a") ;;
  esac
done
printf '%s\n' "$@" >>"${WRAPPER_LOG:-/dev/null}"
pw="$(sed -n 's/^password=//p' "$cnf")"
MSYS_NO_PATHCONV=1 docker exec -e "MYSQL_PWD=$pw" "${TEST_MYSQL_CONTAINER:-mysql-expense-test}" mysqldump -uroot "${rest[@]}"
