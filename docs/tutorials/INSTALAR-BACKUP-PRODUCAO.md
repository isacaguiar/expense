# Instalar o backup diário em produção (operador)

Passo a passo para ligar a rotina de `backend/scripts/backup/` no servidor: dump do banco e dos arquivos, criptografia com `gpg` e envio ao Google Drive com `rclone`. Contexto e decisões: `docs/feature/20261225-politica-backup-banco-producao/`. Para **restaurar**, use `docs/tutorials/RESTAURACAO-DE-BACKUP.md`.

**Este documento não contém nenhum segredo, e você não deve colocar nenhum nele.** Senhas, tokens e chaves privadas ficam só nos arquivos do servidor e no seu computador (o repositório é público). Onde o texto diz `<...>`, troque pelo valor do seu ambiente.

Faça os passos **na ordem**. Cada passo termina com uma **Conferência**: não siga se ela falhar.

## O que fica onde

| Peça | Onde | Quem a vê |
|---|---|---|
| Chave **pública** do `gpg` | chaveiro do servidor | pode ser pública |
| Chave **privada** do `gpg` | **só no seu computador e num segundo lugar seguro**, nunca no servidor | só você |
| Token do Google Drive | `~/.config/rclone/rclone.conf` no servidor (`chmod 600`) | só o usuário do servidor |
| Senha do MySQL | `~/.expense-backup/mysql.cnf` no servidor (`chmod 600`) | só o usuário do servidor |
| Configuração da rotina | `~/.expense-backup/backup.conf` no servidor (`chmod 600`) | só o usuário do servidor |

**Perder a chave privada é perder todos os backups.** Guarde-a em dois lugares (por exemplo, o gerenciador de senhas e um pendrive guardado fora do computador).

## Passo 0. Conferir o servidor (TASK-1034)

Conecte por SSH (porta 2222) e rode:

```bash
which mysqldump gzip tar gpg crontab bash unzip
df -h ~
du -sh ~/novemax/expense/api/storage/app
ls ~/novemax/expense/api/storage/app
```

Se faltar `mysqldump`, `gpg`, `crontab` ou `tar`, **pare e me avise**: o plano muda (a rotina pode passar para o GitHub Actions por SSH).

Teste um dump de verdade, apontando para o arquivo de opções do passo 3 (volte aqui depois dele se ainda não o criou):

```bash
mysqldump --defaults-extra-file="$HOME/.expense-backup/mysql.cnf" --single-transaction --no-tablespaces <nome-do-banco> | tail -n 3
```

**Conferência:** a última linha começa com `-- Dump completed`. Anote o tamanho do banco e de `storage/app` (para a decisão sobre o limite de 200 MB) e se ainda existe `storage/app/public` com comprovantes antigos.

## Passo 1. Gerar o par de chaves `gpg` (no SEU computador)

```bash
gpg --full-generate-key
```

Escolha RSA (4096 bits), validade que não expira, nome e e-mail da sua escolha, e **defina uma senha** para a chave privada (o servidor nunca a usa, então a senha não atrapalha a rotina). Anote a impressão digital:

```bash
gpg --list-keys --fingerprint
```

Exporte a chave **pública**:

```bash
gpg --armor --export <impressao-digital> > backup-publica.asc
```

Exporte e guarde a **privada** em dois lugares seguros (não envie para o servidor, não coloque no repositório):

```bash
gpg --armor --export-secret-keys <impressao-digital> > backup-privada.asc
```

**Conferência:** `backup-publica.asc` começa com `-----BEGIN PGP PUBLIC KEY BLOCK-----` e `backup-privada.asc` com `-----BEGIN PGP PRIVATE KEY BLOCK-----`. Depois de guardar a privada em dois lugares, **apague a cópia solta do disco**.

## Passo 2. Importar só a chave pública no servidor

Envie `backup-publica.asc` ao servidor (por exemplo, `scp -P 2222 backup-publica.asc <usuario>@<servidor>:~/`) e importe:

```bash
mkdir -p ~/.expense-backup && chmod 700 ~/.expense-backup
gpg --import ~/backup-publica.asc
rm ~/backup-publica.asc
```

**Conferência:**

```bash
gpg --list-keys --fingerprint        # mostra a chave pública
gpg --list-secret-keys               # tem de vir VAZIO: o servidor não pode ter a privada
```

## Passo 3. Arquivo de opções do MySQL

No servidor, crie `~/.expense-backup/mysql.cnf` com um editor (`nano`, `vi`), com este formato. Pegue usuário e senha do `.env` do Laravel de produção, **sem colar a senha em nenhum chat, ticket ou comando**:

```
[client]
user=<usuario-do-banco>
password=<senha-do-banco>
host=localhost
```

```bash
chmod 600 ~/.expense-backup/mysql.cnf
```

**Conferência:**

```bash
ls -l ~/.expense-backup/mysql.cnf    # tem de mostrar -rw-------
mysql --defaults-extra-file="$HOME/.expense-backup/mysql.cnf" -e "SELECT 1" <nome-do-banco>
```

## Passo 4. Instalar o `rclone` no servidor

O `rclone` é um binário único; não precisa de `root`. Baixe a versão **linux-amd64** do site oficial `https://downloads.rclone.org/` (arquivo `rclone-current-linux-amd64.zip`), confira o hash com o `SHA256SUMS` publicado na mesma página e instale:

```bash
mkdir -p ~/bin && cd ~/bin
# (baixe o zip e o SHA256SUMS para esta pasta)
sha256sum -c --ignore-missing SHA256SUMS
unzip -j rclone-current-linux-amd64.zip '*/rclone' -d ~/bin
chmod 700 ~/bin/rclone
rm -f rclone-current-linux-amd64.zip SHA256SUMS
```

**Conferência:** `~/bin/rclone version` mostra a versão e o `sha256sum -c` disse `OK`.

## Passo 5. Autorizar o Google Drive (no SEU computador)

O `rclone` precisa de um **token da sua conta Google**, autorizado uma vez num navegador. O servidor não tem navegador, então a autorização é feita no seu computador e o arquivo de configuração é levado ao servidor.

**5.1. No Google Cloud (projeto da Novemax, onde vivem as credenciais OAuth do projeto):**

1. Ative a **Google Drive API** no projeto.
2. Crie uma credencial OAuth do tipo **Aplicativo para computador** e anote o `client_id` e o `client_secret` (**não os cole em lugar nenhum além do `rclone config`**).
3. Na tela de consentimento, **publique o app** (status "Em produção"). **Atenção:** enquanto o app estiver em "Teste", o Google expira o token em **7 dias** e o backup para de enviar de repente. O escopo usado (`drive.file`) é o mais restrito e não costuma exigir verificação; se o Google pedir, siga as instruções da tela.

**5.2. No seu computador**, instale o `rclone` e rode:

```bash
rclone config
```

Escolha `n` (novo remote), nome **`gdrive-backup`**, tipo **`drive`**, informe o `client_id` e o `client_secret`, e no escopo escolha **`drive.file`** ("Access to files created by rclone only"). Deixe o resto no padrão, aceite a autorização automática (abre o navegador) e entre com a conta do Google onde as cópias vão ficar.

Ligue a **verificação em duas etapas** nessa conta Google: ela guarda cópias de todos os dados do sistema.

**5.3. Levar a configuração ao servidor.** Descubra o arquivo:

```bash
rclone config file
```

Envie-o ao servidor e proteja:

```bash
scp -P 2222 <caminho-do-rclone.conf> <usuario>@<servidor>:~/rclone.conf.novo
```

```bash
# no servidor
mkdir -p ~/.config/rclone
mv ~/rclone.conf.novo ~/.config/rclone/rclone.conf
chmod 600 ~/.config/rclone/rclone.conf
```

Depois **apague** a cópia do `rclone.conf` que ficou no seu computador, se não for usá-la.

**Conferência (no servidor):**

```bash
~/bin/rclone lsf gdrive-backup: --max-depth 1     # não pode dar erro (a lista pode vir vazia)
ls -l ~/.config/rclone/rclone.conf                # -rw-------
```

Observação: com o escopo `drive.file` o `rclone` só enxerga o que **ele mesmo** criou. Se um dia trocar o `client_id`, as cópias antigas deixam de aparecer para o novo remote.

## Passo 6. Arquivo de configuração da rotina

Os scripts chegam ao servidor pelo deploy normal do backend (pasta `scripts/backup/` dentro de `~/novemax/expense/api/`) quando a feature for para `main`. Antes disso você pode copiá-los à mão para testar.

No servidor:

```bash
cp ~/novemax/expense/api/scripts/backup/backup.conf.example ~/.expense-backup/backup.conf
chmod 600 ~/.expense-backup/backup.conf
```

Edite `~/.expense-backup/backup.conf` e preencha (os nomes das variáveis estão comentados no próprio arquivo):

- `APP_DIR` = `/home1/isacag00/novemax/expense/api`
- `DB_NAME` = o nome do banco
- `GPG_RECIPIENT` = a impressão digital do passo 1
- `RCLONE_REMOTE` = `gdrive-backup:expense-backups`
- `MYSQLDUMP_BIN`, `GPG_BIN`, `TAR_BIN` e `RCLONE_BIN` = os caminhos **absolutos** que o `which` mostrou no passo 0 (`RCLONE_BIN` = `$HOME/bin/rclone`). O PATH do cron é mínimo e não acha os comandos pelo nome.

**Conferência:** `bash -n ~/novemax/expense/api/scripts/backup/backup.sh` sem erro e `ls -l ~/.expense-backup/backup.conf` com `-rw-------`.

## Passo 7. Primeira execução à mão

```bash
bash ~/novemax/expense/api/scripts/backup/backup.sh
echo "saída: $?"
```

**Conferência:** nenhuma mensagem, `saída: 0`, e aparece um arquivo `d-AAAAMMDD-HHMM.tar.gz.gpg` na pasta `expense-backups/` do Google Drive (confira no navegador). Depois:

```bash
bash ~/novemax/expense/api/scripts/backup/verify.sh
echo "saída: $?"
```

**Conferência:** nenhuma mensagem e `saída: 0`.

Aproveite para **ajustar o limite mínimo**: veja o tamanho do arquivo no Drive e coloque `MIN_PACKAGE_BYTES` no `backup.conf` com cerca de metade dele. Se o arquivo já passar de 200 MB, me avise antes de seguir (é o gatilho para rever a cópia cheia dos arquivos).

## Passo 8. Agendar no cPanel

No cPanel, abra **Cron Jobs** e preencha o **E-mail do cron** com um endereço que você lê (o cPanel envia a saída de cada execução para lá; as duas rotinas só imprimem algo quando falham).

Crie duas tarefas:

| Quando | Comando |
|---|---|
| Todo dia, 03:15 | `/bin/bash /home1/isacag00/novemax/expense/api/scripts/backup/backup.sh` |
| Todo dia, 12:00 | `/bin/bash /home1/isacag00/novemax/expense/api/scripts/backup/verify.sh` |

Não acrescente `> /dev/null` nem `2>&1`: o aviso de falha **é** a saída que o cPanel envia por e-mail.

**Conferência:** no dia seguinte, existe um `d-` novo no Drive com a data do dia e nenhum e-mail de erro chegou. (As datas nos nomes dos arquivos são UTC.)

## Passo 9. Provar que o aviso de falha chega (CA-4)

Provoque uma falha controlada e confirme que o e-mail chega:

1. Renomeie temporariamente o token: `mv ~/.config/rclone/rclone.conf ~/.config/rclone/rclone.conf.parado`.
2. Crie uma terceira tarefa no Cron Jobs que rode `backup.sh` daqui a 2 ou 3 minutos.
3. Espere a execução: **tem de chegar um e-mail** com uma mensagem começando em `backup: erro:`.
4. Devolva o arquivo (`mv ... .parado ...rclone.conf`) e **apague a tarefa temporária**.

**Conferência:** o e-mail chegou e a tarefa temporária foi removida.

## Passo 10. Segurança dos arquivos

```bash
ls -ld ~/.expense-backup ~/.expense-backup/* ~/.config/rclone/rclone.conf
ls -ld ~/novemax/expense/api/storage/app/ledger
```

**Conferência:** nada legível por "outros" (a permissão não termina em `r--`, `r-x` nem `rwx`). A pasta `ledger/` só existe depois da primeira exclusão de conta feita com a versão nova.

## Manutenção

- **Token do Drive revogado** (o `verify.sh` passa a avisar): refaça o passo 5.2 e 5.3, ou, no computador onde está o `rclone.conf`, rode `rclone config reconnect gdrive-backup:` e leve o arquivo atualizado ao servidor.
- **Trocar a chave `gpg`:** gere um par novo (passo 1), importe a pública nova, troque `GPG_RECIPIENT` e **guarde a privada antiga**: as cópias já feitas só abrem com ela.
- **Parar o backup:** apague as duas tarefas do Cron Jobs. Os arquivos do Drive ficam até você apagá-los; lembre que a Política de Privacidade promete cópias de até 30 dias.
- **Ensaiar a restauração:** `docs/tutorials/RESTAURACAO-DE-BACKUP.md` (TASK-1043).
