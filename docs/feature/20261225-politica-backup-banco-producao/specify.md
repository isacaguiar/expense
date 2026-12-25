# Specify — Política de backup do banco de produção

> Feature: dar ao sistema uma cópia de segurança fora do servidor, com prazo de retenção definido e restauração testada, e dizer a verdade sobre isso na Política de Privacidade. Origem: item de backlog BL-200 (issue #507), registrado em 2026-12-18 na conferência da TASK-903 da feature `docs/feature/concluidas/202611/20261116-exclusao-de-conta/`.

Versão: 1.1 · Criado em: 20261225

### Mudanças da v1.1 em relação à v1.0

- §4.1 (novo): decisões D1 a D7 tomadas pelo mantenedor em 2026-12-25. D3 = Google Drive; as demais seguem a recomendação.

---

## 1. Problema

Hoje o banco `isacag00_expense` (grupos, despesas, parcelas, acertos, contas) **não tem nenhuma cópia**. O cPanel da conta não gera backup automático e o mantenedor não faz cópias manuais. Uma falha do servidor, um `migrate --force` com defeito (o `deploy-backend.yml` roda `migrate` a cada merge em `main`) ou uma exclusão por engano perde tudo, sem volta.

Há um segundo efeito, jurídico: a Política de Privacidade (`site/src/legal/privacidade.php`, §5) afirma hoje "não mantemos cópias de segurança periódicas". Quando passar a haver cópia, o texto precisa informar o prazo em que ela pode reter dados, e uma restauração não pode devolver a conta que alguém já excluiu.

## 2. Achados confirmados

### 2.1 Não há cópia do banco (confirmado pelo mantenedor)

A tela Backup do cPanel diz que não há backups automáticos na conta, e o mantenedor confirmou que não faz backups manuais (relato do BL-200). Esta feature não tem como reconferir isso: é leitura do painel dele.

### 2.2 Os comprovantes e as fotos de perfil também não estão no banco

Só o dump do MySQL não cobre tudo. O banco guarda **o caminho** do comprovante e da foto, mas os arquivos moram no disco do servidor:

- Comprovantes: `storage/app/comprovantes/<grupoId>/...`, disco `local` (`backend/app/Support/ProofStorage.php:64`; os legados ficam no disco `public`, `ProofStorage.php:42`).
- Fotos de perfil: `storage/app/avatares/<userId>/...`, disco `local` (`backend/app/Support/AvatarStorage.php:18` e `:46`).

O deploy exclui `/storage/app` da sincronização (`.github/workflows/deploy-backend.yml:97`), então os arquivos sobrevivem aos deploys, mas existem em **um único lugar**. Restaurar só o banco devolveria despesas com comprovante que aponta para um arquivo inexistente. É uma decisão do §4 (D1).

### 2.3 O backup tem de conviver com a exclusão de conta

A feature de exclusão de conta já está em produção. Uma cópia antiga ainda contém os dados de quem pediu para sair, e a Política hoje diz isso com a frase "Hoje não mantemos cópias" (`privacidade.php:117-120`). Consequências:

- o **prazo máximo da cópia** vira o prazo máximo de retenção dos dados excluídos e entra na Política;
- uma **restauração** tem de reaplicar as exclusões feitas depois da data da cópia, para a conta excluída não voltar. O sistema não tem hoje um registro de exclusões que sobreviva a uma restauração (a linha da conta é anonimizada dentro do próprio banco). Isso é uma decisão do §4 (D5).

### 2.4 O ambiente limita as opções

Produção é HostGator compartilhado, com SSH na porta 2222 e shell restrito (`jailshell`, PATH reduzido). Isso já causou falhas no deploy (`php: command not found` em SSH não interativo; ver `docs/feature/20260831-deploy-backend-ssh/`). Antes de escolher a mecânica, é preciso conferir em produção se `mysqldump`, `gzip` e `cron` funcionam nesse shell. Esta é uma ação do mantenedor, listada no §7.

## 3. Requisitos

- **R1.** Existe uma rotina automática que gera uma cópia do banco de produção em frequência definida (D2).
- **R2.** A cópia sai do servidor e fica em um destino externo (D3). Uma cópia só no mesmo servidor não protege contra a perda do servidor.
- **R3.** A cópia cobre também os comprovantes e as fotos de perfil, ou o documento diz explicitamente que não cobre e por quê (D1).
- **R4.** Há retenção definida: quantas cópias e por quantos dias (D4). Cópias além do prazo são apagadas pela própria rotina.
- **R5.** A cópia é protegida: criptografada em repouso no destino e com acesso restrito (D6).
- **R6.** A rotina avisa quando falha. Um backup que falha em silêncio é pior do que nenhum, porque dá falsa segurança.
- **R7.** Existe um procedimento escrito de restauração, **testado** pelo menos uma vez num banco que não seja o de produção, com o resultado registrado em `implementation.md`.
- **R8.** A restauração reaplica as exclusões de conta feitas depois da data da cópia (D5).
- **R9.** A Política de Privacidade passa a descrever as cópias: o que guardam, onde, por quanto tempo, e que uma restauração não devolve conta excluída. O texto só é escrito depois que o prazo real estiver decidido e a rotina estiver rodando.
- **R10.** Nenhuma credencial do destino ou da criptografia vai para o repositório (o repositório é público). Elas ficam em variáveis do servidor e/ou secrets do GitHub.
- **R11.** A decisão fica registrada (ADR se alterar a arquitetura de deploy; caso contrário, uma seção no `plan.md` basta).

## 4. Decisões abertas

Cada uma precisa da sua resposta antes do `plan.md`.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| **D1** | O que entra na cópia | (a) só o banco; (b) banco + `storage/app` (comprovantes e fotos); (c) banco agora, arquivos em outra feature | **(b)** | Sem os arquivos, uma restauração deixa comprovantes quebrados. O volume é pequeno hoje, e o limite de upload é de 6 MB por arquivo. |
| **D2** | Frequência | (a) diária; (b) semanal; (c) diária e uma cópia mensal mais longa | **(a)** diária, de madrugada | O sistema registra pagamentos e acertos. Perder uma semana de pagamentos custa caro e é difícil de reconstituir. |
| **D3** | Destino externo | (a) Google Drive do mantenedor (já existe conta, sem custo); (b) bucket de armazenamento de objetos (S3 ou compatível, poucos centavos por mês); (c) outro servidor dele via `rsync` | **(a) ou (b)**, a decidir por você | (a) é grátis, mas depende de uma credencial de conta pessoal no servidor compartilhado. (b) isola melhor o acesso (chave só de escrita) e permite apagar por prazo. Eu não posso criar conta nem chave: é ação sua. |
| **D4** | Retenção | (a) 7 diárias + 4 semanais; (b) 14 diárias + 3 mensais; (c) 30 diárias | **(a)**, com teto de cerca de 30 dias | Quanto mais longa a retenção, mais tempo um dado excluído continua em cópia. Esse prazo vai para a Política (§2.3). |
| **D5** | Como reaplicar exclusões após restaurar | (a) um registro mínimo e permanente de contas excluídas (só id e data, sem dado pessoal) fora do banco restaurável; (b) procedimento manual: consultar o log de operação e repetir a exclusão; (c) não reaplicar e declarar na Política | **(a) se couber, senão (b)** | O item do backlog exige que a conta excluída não volte. A opção (c) contraria a promessa já feita na Política. A (a) mexe no backend e pode virar task própria; é preciso ver o que o log de produção já guarda (o canal não tem expiração automática, ver BL-201). |
| **D6** | Criptografia | (a) `gpg` com chave pública no servidor e a privada só com o mantenedor; (b) criptografia do próprio destino; (c) nenhuma | **(a)** | O dump tem e-mail, nomes, chaves Pix e telefones. Com a chave privada fora do servidor, quem invadir o servidor não consegue abrir as cópias antigas. É preciso conferir que o `gpg` existe no shell. |
| **D7** | Quem executa a rotina | (a) cron do cPanel rodando um script versionado no repositório; (b) GitHub Actions agendada que acessa o servidor por SSH, tira o dump e envia ao destino | **(b) se o cron do cPanel não suportar**, senão (a) | A (b) já tem o SSH configurado (secret `SSH_PRIVATE_KEY`) e os logs ficam no GitHub, mas coloca a credencial do destino nos secrets do repositório. A (a) deixa tudo no servidor. Depende da conferência da §2.4. |

### 4.1 Decisões tomadas (2026-12-25)

| # | Decisão adotada |
|---|---|
| D1 | Banco **e** `storage/app` (comprovantes, fotos e o registro de exclusões da D5). |
| D2 | Diária, de madrugada. |
| D3 | **Google Drive** (conta do mantenedor). |
| D4 | 7 cópias diárias e 4 semanais; nenhuma cópia passa de cerca de 30 dias. |
| D5 | Registro mínimo e permanente de contas excluídas (só id e data), reaplicado após restaurar; se não couber, procedimento manual. |
| D6 | `gpg`, com a chave privada só com o mantenedor, fora do servidor. |
| D7 | Cron do cPanel rodando script versionado; GitHub Actions por SSH só se o cron não servir (conferência do §7). |

## 5. Riscos

| # | Risco | Tratamento |
|---|---|---|
| RK1 | Backup que falha em silêncio | R6: a rotina avisa por e-mail ou pelo status da execução. |
| RK2 | Restauração nunca testada, que falha quando chega a hora | R7: teste obrigatório antes de dar a feature por concluída. |
| RK3 | Credencial do destino vazar no repositório público | R10: só secrets e variáveis de servidor; varrer o diff antes de qualquer commit. |
| RK4 | Dado de conta excluída ficar mais tempo do que a Política diz | D4 e D5 amarram o prazo; R9 só escreve o texto depois da rotina real. |
| RK5 | Dump grande esgotar tempo ou disco na hospedagem compartilhada | Conferir no §7 o tamanho do banco e de `storage/app` antes de fechar a mecânica. |

## 6. Critérios de aceite

- **CA-1.** Existe uma cópia do banco e de `storage/app` (se D1 = b) no destino externo, gerada pela rotina automática, com data do dia (R1, R2, R3).
- **CA-2.** O arquivo no destino não abre sem a chave privada (R5).
- **CA-3.** Apagando uma cópia de teste mais velha que o prazo, a rotina a remove na execução seguinte (R4).
- **CA-4.** Forçando uma falha (por exemplo, destino inacessível), o mantenedor é avisado (R6).
- **CA-5.** O procedimento de restauração foi executado num banco de teste e `implementation.md` registra comando e resultado reais (R7).
- **CA-6.** Numa restauração de teste, uma conta excluída depois da data da cópia continua excluída (R8).
- **CA-7.** `privacidade.php` descreve as cópias com o prazo real, e a frase "Hoje não mantemos cópias" some (R9).
- **CA-8.** `git grep` no diff não encontra senha, chave nem token (R10).

## 7. Ações que só o mantenedor pode fazer

Eu redijo scripts, workflow e documentos, e testo o que rodar localmente. Ficam com você:

- escolher o destino (D3) e criar a conta ou a chave de acesso;
- gerar o par de chaves `gpg` e guardar a chave privada fora do servidor (D6);
- cadastrar os secrets no GitHub ou as variáveis no servidor;
- conferir no servidor se `mysqldump`, `gzip`, `gpg` e `cron` funcionam, e o tamanho do banco e de `storage/app` (§2.4, RK5);
- agendar a rotina, se for pelo cron do cPanel;
- aprovar o texto jurídico da Política (a redação é minha; a decisão é sua, como na feature de exclusão de conta).

## 8. Fora de escopo desta feature

- **Retenção do log de produção (BL-201).** É parecido e também infra, mas é outro prazo e outro mecanismo. Só será citado na Política se já estiver decidido.
- **Backup do código ou do repositório.** O Git já guarda.
- **Alta disponibilidade, réplica ou failover.** Esta feature é cópia de segurança, não continuidade de serviço.
- **Exclusão automática de conta desativada (BL-188) e exportação de dados do usuário (BL-186).** São outros itens da fila da exclusão de conta.
- **Mudar a retenção de dados dentro do banco ativo.**
