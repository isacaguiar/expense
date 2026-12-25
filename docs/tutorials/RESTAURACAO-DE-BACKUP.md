# Restaurar o banco e os arquivos a partir de um backup (operador)

Para quando for preciso voltar o sistema a um estado anterior: banco perdido ou corrompido, `migrate` com defeito, exclusão por engano. A cópia é gerada toda madrugada por `backend/scripts/backup/backup.sh` (decisões em `docs/feature/20261225-politica-backup-banco-producao/`).

**Regra de ouro:** restaure **sempre primeiro num banco de teste** (passos 1 a 7). Só depois decida se repete em produção (passo 8). Restaurar sobre o banco de produção **apaga o que foi feito depois da cópia**.

## O que há em cada pacote

`d-AAAAMMDD-HHMM.tar.gz.gpg` (e, aos domingos, também `w-AAAAMMDD-HHMM.tar.gz.gpg`), na pasta `expense-backups/` do Google Drive. A data no nome é UTC. Depois de descriptografado e descompactado:

| Item | O que é |
|---|---|
| `dump.sql` | o banco inteiro (`mysqldump --single-transaction`) |
| `MANIFEST.txt` | data, nome do banco e `sha256` do `dump.sql` |
| `comprovantes/`, `avatares/` | os arquivos enviados pelas pessoas |
| `ledger/exclusoes.jsonl` | o registro das contas excluídas **até o momento da cópia** |

Ficam de pé 7 cópias `d-` (hoje e os 6 dias anteriores) e 4 `w-` (28 dias). Nenhuma cópia passa de cerca de 30 dias.

## Antes de começar

- Você precisa da **chave privada do `gpg`**, que fica **só com o mantenedor, fora do servidor**. Sem ela nenhuma cópia abre. Guarde-a em dois lugares.
- Escolha a cópia: normalmente a mais recente anterior ao problema.
- Faça o trabalho num computador seu, não no servidor de produção.

## Passos

1. **Baixar o pacote** do Google Drive (pasta `expense-backups/`).
2. **Descriptografar:**
   ```bash
   gpg --decrypt d-AAAAMMDD-HHMM.tar.gz.gpg > pacote.tar.gz
   ```
3. **Descompactar** numa pasta nova e conferir o dump:
   ```bash
   mkdir restore && tar -xzf pacote.tar.gz -C restore
   cat restore/MANIFEST.txt
   sha256sum restore/dump.sql    # tem de bater com dump_sha256 do MANIFEST
   ```
   Se o hash não bater, **pare**: a cópia está corrompida. Use a anterior.
4. **Criar um banco de teste** (nunca o de produção) e importar:
   ```bash
   mysql -u<usuario> -p -e "CREATE DATABASE expense_restauracao CHARACTER SET utf8mb4"
   mysql -u<usuario> -p expense_restauracao < restore/dump.sql
   ```
5. **Restaurar os arquivos** na pasta de `storage/app/` do ambiente de teste (nunca por cima da produção neste passo): copie `restore/comprovantes`, `restore/avatares` e `restore/ledger` para dentro dela.
6. **Reaplicar as exclusões de conta** (veja a seção abaixo), apontando o Laravel do ambiente de teste para o banco de teste:
   ```bash
   php artisan account:reapply-deletions --dry-run
   php artisan account:reapply-deletions
   ```
7. **Conferir:**
   - contagem de usuários, despesas e parcelas contra o esperado (`SELECT COUNT(*)` em `ex_users`, `ex_expenses`, `ex_quotas`);
   - abrir um comprovante e uma foto de perfil;
   - uma conta que foi excluída **depois** da data da cópia continua excluída (`anonymized_at` preenchido).
8. **Só então**, se for o caso, repetir em produção: colocar o site em manutenção, restaurar o banco e a pasta `storage/app` do mesmo pacote, rodar `account:reapply-deletions` (passo 6) e tirar o site da manutenção. Registre a data, a cópia usada e o que foi conferido.

## Reaplicar as exclusões (passo 6)

Uma cópia antiga tem as contas excluídas depois dela como **ativas**. A Política de Privacidade promete que a restauração **não devolve** uma conta excluída, então isto não é opcional.

O `account:reapply-deletions` lê `storage/app/ledger/exclusoes.jsonl` (só `user_id` e data, nunca nome nem e-mail) e refaz a exclusão de cada conta que o banco restaurado ainda mostra como ativa. Não reenvia o e-mail de aviso e não mexe em conta já excluída; rodar duas vezes é seguro.

**Três cuidados, nesta ordem:**

1. **O registro tem de ser do mesmo ambiente do dump.** Um registro de outro ambiente (teste, cópia velha) anonimizaria **contas erradas, sem volta**. Confira que o `ledger/` que você vai usar é o do servidor de onde veio o dump.
2. **Sempre rode `--dry-run` antes** e leia a contagem (`reaplicada(s)`, `já excluída(s)`, `ausente(s) no banco`, `bloqueada(s)`). Só rode sem `--dry-run` se os números fizerem sentido.
3. **Conta bloqueada** (a saída lista `group_id`, `expense_id`, `reason`, código de saída 1): o estado restaurado tem uma pendência nos grupos que já não existia. Resolva a pendência e rode de novo, ou refaça a exclusão à mão pelo roteiro `docs/tutorials/EXCLUSAO-DE-CONTA-OPERADOR.md`.

## Qual registro usar: restauração parcial ou perda total

| Situação | Registro | Resultado |
|---|---|---|
| **Só o banco** foi perdido ou desfeito; o servidor está de pé | O `storage/app/ledger/` **vivo**, do servidor, que continua lá com todas as exclusões | Todas as exclusões posteriores à cópia são reaplicadas |
| **O servidor inteiro** foi perdido | O `ledger/` **de dentro do pacote** | Só as exclusões **até a cópia**. Uma exclusão feita nas últimas 24 horas antes da perda **não está no registro** |

No segundo caso, reaplique à mão cada exclusão do período que você conseguir identificar: o e-mail de aviso que a pessoa recebeu ("sua conta foi excluída") e os pedidos recebidos por e-mail ou pelo site mostram quem foi. Para cada uma, use o roteiro de exclusão pelo operador. Esse limite é conhecido e aceito (decisão D5 da feature).

## Monitorar a gravação do registro

Se o servidor falhar ao gravar o registro de uma exclusão, a exclusão **continua valendo**, mas ela não entra no registro, e uma restauração a ressuscitaria. O sinal é a linha `Falha ao gravar o registro de conta excluída` no log do Laravel (`storage/logs`). Procure por ela de vez em quando:

```bash
grep "Falha ao gravar o registro de conta excluída" storage/logs/*.log
```

Se aparecer, anote o `user_id` da linha: é uma exclusão que você precisa refazer depois de qualquer restauração. Confira também que `storage/app/ledger` não é legível por outros usuários do servidor (`ls -ld storage/app/ledger` deve mostrar permissão sem leitura para "outros").

## Se algo não bater

- Hash do `dump.sql` diferente do `MANIFEST.txt`: cópia corrompida, use a anterior.
- `gpg: decryption failed: No secret key`: falta a chave privada neste computador.
- Contagem muito menor do que a esperada: confira a data no nome do pacote (é UTC) e se não pegou uma cópia de antes do problema.
- Dúvida sobre apagar ou sobrescrever algo em produção: **pare** e confirme antes. O passo 8 não tem volta.

## Ensaio

O roteiro foi ensaiado em ambiente local, com dados fictícios, por `backend/scripts/backup/tests/rehearsal_restore.sh` (resultado em `implementation.md`, TASK-1040). O ensaio com um pacote **real** baixado do Drive é a TASK-1043.
