# Plan — Política de backup do banco de produção

> Traduz `specify.md` (v1.1) em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261225

---

## 1. Visão geral da mecânica (specify R1, R2, R3, D2, D7)

Uma rotina diária no servidor, em quatro passos, num script versionado:

1. **Dump** do MySQL com `mysqldump --single-transaction` (não trava as tabelas).
2. **Empacota** o dump junto com `storage/app/comprovantes`, `storage/app/avatares` e `storage/app/ledger` num único `.tar.gz`.
3. **Criptografa** com `gpg` usando só a chave **pública** (D6).
4. **Envia** ao Google Drive com `rclone` (D3) e **apaga** o que passou do prazo (D4).

O cron do cPanel chama o script (D7). O script mora em `backend/scripts/backup/` e chega ao servidor pelo deploy que já existe (`rsync` do `backend/`), então não há passo manual de cópia de arquivo. Segredos nunca entram no repositório (§8).

- **Por que um único pacote e não dump e arquivos separados:** a restauração casa banco e arquivos do mesmo instante. Dois pacotes poderiam ficar de dias diferentes.
- **Por que cópia cheia dos arquivos todo dia e não incremental:** o volume hoje é pequeno (limite de 6 MB por arquivo, poucos usuários) e o incremental complica a restauração. O script mede o tamanho do pacote e avisa se passar de um limite (§6), que é o gatilho para reabrir a decisão.
- **Por que o cron do cPanel e não o GitHub Actions (D7):** mantém credenciais do Drive só no servidor e não depende de o GitHub alcançar a porta 2222. Se a conferência do §10 mostrar que o cron ou o `mysqldump` não funcionam no shell restrito, o plano cai para um workflow agendado que executa o mesmo script por SSH. O script é o mesmo nos dois casos; só muda quem o dispara.

## 2. Os arquivos entram na cópia (specify §2.2, R3, D1)

- O pacote inclui `storage/app/comprovantes/` (layout por grupo e os legados) e `storage/app/avatares/`. Os legados do disco `public` ficam fora: a conferência da §10 verifica se ainda existe algum em produção. A memória do projeto registra que não há `public/storage` em produção, e o BL-157 foi fechado por esse motivo.
- `storage/logs` continua fora: já é excluído do deploy, não faz parte do dado de negócio e carrega o risco do BL-201 (e-mail em log).
- A restauração devolve os arquivos para `storage/app/` com as mesmas permissões que o deploy já cria (`chmod -R ug+rwX storage`).

## 3. Exclusão de conta e restauração (specify §2.3, R8, D5)

Hoje a exclusão anonimiza a linha em `ex_users` **dentro do banco**; depois de restaurar um dump anterior, a conta voltaria inteira. Solução adotada (D5, opção a), em duas peças:

**3.1 Registro de exclusões fora do banco.** Em `AccountLifecycleService::anonymize` (`backend/app/Services/AccountLifecycleService.php`), no mesmo ponto em que já existe `Log::info('Conta excluída', ...)`, **depois do commit**, grava-se uma linha JSON em `storage/app/ledger/exclusoes.jsonl`: `{"user_id": 123, "at": "2026-12-25T10:00:00Z"}`.

- Só id e data, sem nome, e-mail nem qualquer dado pessoal; nada que a Política precise tratar como dado da pessoa.
- Escrita por append com `LOCK_EX`, em disco `local` (privado).
- **Falha ao gravar não desfaz a exclusão**: a transação já fechou. Captura a exceção e registra `Log::error` só com a classe da exceção, como os outros pontos do serviço (`AccountLifecycleService.php:183` e `:193`). Os BL-163 a 166 já fixaram a regra de não logar a mensagem da exceção.
- Por que arquivo e não tabela: uma tabela viria junto com o dump e voltaria ao estado antigo. O arquivo vive no disco, fora do que o dump restaura. O arquivo também entra no pacote (§1), para o caso de perda total do servidor.

**3.2 Comando `account:reapply-deletions`.** Novo comando Artisan em `backend/app/Console/Commands/`, ao lado de `DeleteAccount.php`. Lê o registro e, para cada `user_id` que o banco restaurado ainda mostra como não anonimizado, chama o mesmo `AccountLifecycleService::anonymize`. Com `--dry-run` só relata.

- Saída com contagens e ids, nunca nome nem e-mail (mesma regra do `DeleteAccount`).
- Código de saída diferente de 0 se alguma conta ficar bloqueada por pendência nos grupos (`blocking`), para o operador tratar à mão. O estado restaurado pode ter bloqueios que já não existiam.
- Idempotente: conta já anonimizada é pulada.

**Limite honesto, que vai para o runbook (§7):** se o servidor inteiro for perdido, o registro vivo some junto, e só vale o que estava no pacote do dia. Uma exclusão feita nas últimas 24 horas antes da perda pode não estar nele. O operador reaplica essas poucas por `account:delete`, a partir do e-mail de aviso de exclusão que a pessoa recebeu.

## 4. Ambiente restrito (specify §2.4, RK5)

- O script usa só `bash`, `mysqldump`, `tar`, `gzip`, `gpg` e `rclone`. Tudo roda em espaço de usuário. O `rclone` é um binário único e é baixado para o diretório do usuário (`~/bin`), sem `root`.
- O PATH do cron é mínimo, então o script define o próprio PATH e usa caminhos absolutos para `php`, `mysqldump`, `gpg` e `rclone` vindos de variáveis no arquivo de configuração.
- O script não usa nada específico de `bash` 5 (o servidor pode ter 4); verificado com `bash -n` e, se existir, `shellcheck`.
- Credencial do MySQL num arquivo de opções do próprio usuário (`~/.expense-backup/mysql.cnf`, permissão 600) passado com `--defaults-extra-file`. **A senha nunca vai na linha de comando**, onde outro usuário do servidor compartilhado a veria em `ps`.
- Arquivo temporário do pacote em `~/.expense-backup/tmp/`, apagado ao fim (inclusive em erro, via `trap`). Antes do dump, o script confere o espaço livre; se for menor que três vezes o tamanho de `storage/app`, aborta com erro.

## 5. Destino: Google Drive (specify D3)

- **Mecanismo:** `rclone` com remote do tipo `drive`.
- **Escopo mínimo:** `drive.file`, que só enxerga os arquivos que o próprio `rclone` criou. Se o token do servidor vazar, não dá acesso ao resto do Drive do mantenedor. O `rclone` com `drive.file` consegue listar e apagar apenas os próprios arquivos, o que basta para a retenção.
- **Autenticação:** token OAuth do próprio mantenedor, autorizado uma vez no computador dele (`rclone authorize`) e copiado para o servidor, em `~/.config/rclone/rclone.conf` com permissão 600. A credencial de cliente (client id e secret) pertence ao projeto Google Cloud da conta Novemax, que é onde vivem as credenciais OAuth do projeto, e fica só no `rclone.conf` do servidor.
- **Pasta:** `expense-backups/`, criada pelo `rclone`.
- **Alternativa descartada:** conta de serviço. Em Drive pessoal ela não tem cota própria, e o envio falha com `storageQuotaExceeded`.
- **Risco aceito:** o refresh token pode ser revogado pelo Google (por exemplo, depois de meses sem uso, ou ao mudar a senha da conta). O verificador do §6 detecta isso, porque o envio falha e a conferência não acha o arquivo do dia.

## 6. Retenção, aviso de falha e criptografia (specify R4, R5, R6, D4, D6)

**Nomes e retenção (D4).** `d-AAAAMMDD-HHMM.tar.gz.gpg` toda noite. Aos domingos, o script envia também uma cópia `w-AAAAMMDD-HHMM.tar.gz.gpg`. Depois de enviar, o script apaga:
- `d-*` com mais de 7 dias;
- `w-*` com mais de 28 dias.

A cópia mais velha que pode existir é, portanto, de 28 dias; o texto da Política diz "até 30 dias" (margem para um atraso de execução). O script nunca apaga se o envio do dia falhou, para não esvaziar o histórico justamente quando o destino está com problema.

**Criptografia (D6).** `gpg --encrypt --recipient <impressão digital>` com a chave **pública** importada no chaveiro do servidor. A chave privada nunca está lá. Sem ela, nem quem invadir o servidor nem quem acessar o Drive abre uma cópia. Consequência: **perder a chave privada é perder os backups**; o runbook exige guardá-la em dois lugares (ação do mantenedor, §10).

**Aviso de falha (R6).** Dois mecanismos:
1. O script não imprime nada quando dá certo e imprime o erro (para `stderr`, com código de saída ≠ 0) quando falha. O cPanel envia a saída do cron por e-mail ao endereço configurado em "E-mail do cron", então o aviso é o próprio e-mail.
2. Um segundo script, `verify.sh`, roda ao meio-dia por outro cron, lista o Drive e **falha se não achar um `d-` das últimas 26 horas** ou se o pacote do dia for pequeno demais (suspeita de dump vazio). Ele cobre o caso em que o cron da madrugada não rodou e, portanto, nem chegou a gerar erro.

O mesmo `verify.sh` avisa se o pacote passar de 200 MB, o gatilho para reabrir a decisão da cópia cheia (§1).

## 7. Restauração (specify R7, R8, CA-5, CA-6)

Novo runbook `docs/tutorials/RESTAURACAO-DE-BACKUP.md`, no mesmo molde de `EXCLUSAO-DE-CONTA-OPERADOR.md`:

1. Baixar o pacote escolhido do Drive.
2. Descriptografar com `gpg --decrypt` (chave privada, no computador do mantenedor).
3. Descompactar: dump em um lado, arquivos em outro.
4. **Primeiro num banco de teste**, nunca direto em produção: criar o banco, importar o dump.
5. Restaurar os arquivos em `storage/app/`.
6. Rodar `php artisan account:reapply-deletions --dry-run` e depois sem a opção (§3.2).
7. Conferir: contagem de usuários, de despesas e de parcelas contra o esperado, e que uma conta de teste excluída depois da data da cópia continua excluída.
8. Só então, se for o caso, repetir em produção com o site em manutenção.

O ensaio de verdade acontece uma vez, no ambiente local isolado (MySQL numa porta própria, como na validação das outras features), com dados fictícios, e o resultado vai para `implementation.md`. O ensaio da restauração a partir do Drive real depende da conferência do §10 e fica com o mantenedor.

## 8. Segredos e repositório público (specify R10, CA-8)

| Segredo | Onde fica | Quem cria |
|---|---|---|
| Senha do MySQL para o dump | `~/.expense-backup/mysql.cnf` no servidor (600) | Mantenedor |
| Token e credencial de cliente do Drive | `~/.config/rclone/rclone.conf` no servidor (600) | Mantenedor |
| Chave **pública** do `gpg` | Chaveiro do servidor (pode ser pública) | Mantenedor |
| Chave **privada** do `gpg` | Só com o mantenedor, em dois lugares | Mantenedor |

O repositório recebe só o script, um `backup.conf.example` (nomes de variáveis, sem valores), o runbook e o código. Antes de cada commit, varredura de segredos no diff (o repositório é público). O `.gitignore` ganha `backup.conf` e `*.gpg` por segurança.

## 9. Política de Privacidade (specify R9, CA-7)

`site/src/legal/privacidade.php`, §5 (parágrafo "Registros técnicos e cópias de segurança", linhas 114-121): trocar "Hoje não mantemos cópias de segurança periódicas do banco de dados" por texto que diz o que as cópias guardam (banco e arquivos enviados), que ficam criptografadas num serviço de armazenamento em nuvem de terceiros (Google Drive), por até 30 dias, e que a restauração reaplica as exclusões e não devolve a conta excluída.

- O texto só é escrito depois que a rotina estiver rodando e o prazo for o real, para a Política nunca prometer o que ainda não existe.
- O commit **redata** o documento, regra de `site/src/legal/README.md`, que é o efeito certo.
- Pontos que são decisão jurídica sua, e eu só redijo: a citação do Google como operador, e a transferência internacional dos dados, porque o Drive pode guardar fora do Brasil.

## 10. Conferências no servidor, antes de implementar a mecânica (specify §2.4, §7, RK5)

Ações suas, antes da task que fecha o script. Se alguma falhar, o plano muda de acordo com o §1:

- `which mysqldump gzip tar gpg crontab` no SSH da porta 2222, e um `mysqldump --single-transaction` de teste do banco `isacag00_expense`;
- tamanho do banco e de `storage/app`, e se ainda há comprovante legado no disco `public`;
- se o cron do cPanel está disponível e se o "E-mail do cron" está preenchido;
- espaço livre em disco no servidor.

## 11. Ordem de execução

Há dependência técnica:

1. **Conferências do §10** primeiro (ação sua): decidem se a mecânica do §1 vale.
2. **Registro de exclusões e comando de reaplicação** (§3): código de backend, testável sozinho, sem depender do servidor. Quando a D5 estiver pronta, o backup já nasce com a restauração segura.
3. **Scripts de backup e de verificação** (§1, §4, §5, §6), com ensaio local de ida e volta.
4. **Runbook de restauração** (§7), depois do script, porque descreve o que ele gera.
5. **Instalação em produção** (cron, chaves, `rclone`): ação sua, guiada por um passo a passo que eu escrevo.
6. **Ensaio de restauração com um pacote real** e **Política** (§9) por último, porque o texto só vale depois da rotina rodando.
