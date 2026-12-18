# Exclusão de conta (backend, web e página pública)

ID: 072
Origem: análise do app na Google Play (conversa de 2026-10-06); política de dados de usuário da Google Play; specify, plan e tasks em `docs/feature/concluidas/202611/20261116-exclusao-de-conta/` (conversa de 2026-11-16)
Criado em: 2026-10-06
Prioridade: ALTA
Status: Concluído (ver "Resolução")

## Descrição
Hoje não há como excluir a conta: só existe `DELETE /user/photo` e não há nenhuma ocorrência de exclusão de conta no backend, no frontend, no site nem no backlog. A Google Play exige, para apps que permitem criar conta, um caminho dentro do app **e** uma URL web pública para pedir a exclusão da conta e dos dados, informada no formulário Data safety; desativar ou "congelar" a conta não vale (política da Play, conferir a versão vigente: https://support.google.com/googleplay/android-developer/answer/13327111). A LGPD (art. 18) também prevê a eliminação dos dados, e a política de privacidade do site (`site/src/legal/privacidade.php`, §5 e §6) já promete a exclusão por e-mail **sem que o operador tenha ferramenta para atendê-la**.

Toca autenticação e dado sensível: `security-reviewer` antes do PR, e Triagem do BFF não se aplica (é feature).

## Escopo definido (specify v1.2, aprovado em 2026-11-16)
**Duas ações sobre a própria conta**, pela API e por botões no perfil da web, mais uma página pública no site:

1. **Desativar conta** (pausa reversível, sem prazo): grava `deactivated_at`; a pessoa continua nos grupos e com os dados como estão, mas não loga, os tokens caem e ela deixa de receber e-mail e WhatsApp. **Reativa** pela recuperação de senha (o `verify` que já existe, só com o token de recuperação) ou pelo login com o Google; login por senha não reativa.
2. **Excluir definitivamente** (irreversível): **anonimiza** a linha de `ex_users` (apagar é barrado pelas chaves estrangeiras e apagaria o histórico dos outros) e remove só o que é pessoal. Antes, a pessoa sai de todos os grupos pela regra da saída do item 086 (`MemberExitBlockers`): se for credora de parcela aberta ou estiver numa fixa ativa, a exclusão é recusada com a lista e nada muda.

### Decisões tomadas (D1 a D8, como recomendado)
| # | Decisão | Adotado |
|---|---|---|
| D1 | Confirmar a ação em conta sem senha (Google) | **A:** digitar o e-mail da conta. Código por e-mail fica como evolução (item 190) |
| D2 | Grupo criado pela pessoa que segue com outros membros | **A:** fica sem criador (`created_by` nulo), só a saída própria remove alguém |
| D3 | Nome nos fechamentos já selados | **B** (trocar só o rótulo), **condicionada a uma sonda** (TASK-875); se quebrar o relatório, volta a A e a política diz isso |
| D4 | Arquivos de comprovante que a pessoa enviou | **A:** manter, sem ligação com ela; a política diz que ficam (decisão jurídica do mantenedor) |
| D5 | Página pública do site | **A:** página informativa e pedido por e-mail, atendido com o comando `account:delete --dry-run` do operador. Formulário público fica no item 190 |
| D6 | O que os outros veem de conta desativada | **A:** nada muda (selo no item 189) |
| D7 | Credor que desativa com parcelas a receber | **A:** o diálogo avisa e permite (confirmação por outro membro no item 189) |
| D8 | Prazo da desativação | **A:** sem prazo (exclusão automática e agendador no item 188) |

Regras que valem a pena lembrar: o rótulo é único por conta (`Conta excluída #<id>`, para duas contas excluídas não se fundirem nos snapshots antigos); o nome some também das notificações dos outros (`Notifier` grava `actorName`, `debtorName` e `paidByName` como texto, sem id); um e-mail único de aviso ao desativar e ao excluir; teste de varredura de resíduos e uma convenção em `docs/sdd/06-context-backend.md`; a política de privacidade passa a dizer o que é apagado e o que fica, inclusive que, dentro do grupo, o contexto pode permitir deduzir quem era (para os membros é mais próximo de pseudonimização).

### Correções do plan ao specify (ler antes de codar)
| # | Armadilha | Solução |
|---|---|---|
| C1 | `password` nulo faz `Hash::check` lançar e o login dar **500** (item 134) | A conta anonimizada recebe um **hash inutilizável** (bcrypt custo 4), como `GroupInvitationService::placeholderPassword` |
| C2 | `deleted_at` lembra `SoftDeletes` e esconderia a linha, quebrando o ex-membro | Coluna `anonymized_at`, sem o trait |
| C3 | Diferenciar conta desativada no `start` do pré-cadastro vazaria o estado da conta | A mensagem específica só no `verify` do pré-cadastro, depois do código do e-mail |
| C4 | O login já mostra o `error` do 403 e já tem "Esqueci minha senha" | Nenhum código novo na tela de login |
| C5 | Reativar dentro dos 60 min do token faria um token **anterior** à desativação voltar a valer | Coluna `sessions_valid_after`, gravada na reativação; o middleware recusa token com `iat` menor |
| C6 | O diálogo de desativar precisa saber se há parcela a receber ou fixa ativa | Rota de leitura `GET /api/user/account-impact` (o `dry-run` da anonimização, sem gravar e sem lock) |

## Estado do desenvolvimento (2026-11-16)
| Documento | Versão | Estado |
|---|---|---|
| `docs/feature/concluidas/202611/20261116-exclusao-de-conta/specify.md` | 1.2 | **Aprovado** (D1 a D8 como recomendado) |
| `docs/feature/concluidas/202611/20261116-exclusao-de-conta/plan.md` | 1.0 / 1.1 | v1.0 **aprovado**, com o **aval de hard delete** (só dado pessoal, ver plan §12); v1.1 (C5 e C6) **aguarda aprovação** |
| `docs/feature/concluidas/202611/20261116-exclusao-de-conta/tasks.md` | 1.0 | **Aguarda aprovação** (33 tasks) |
| Código | | **Nada foi codado.** A execução foi **adiada** por decisão do mantenedor |

Promovido para TASK-872 em 2026-12-15 (tasks v1.1, TASK-872 a 906, aprovadas por ele). O arquivo só vai para `concluidos/` no fechamento da execução (TASK-906).

## Como retomar
1. Conferir o maior `TASK-0xx` de **todo** o projeto (`docs/` e `git log --all`). As tasks propostas usam **TASK-872 a TASK-906, provisórios**; renumerar em `tasks.md` se outra feature já os usou.
2. Reler `specify.md` e `plan.md` v1.1; pedir a aprovação do plan v1.1 e das tasks (o `/promover-backlog 072` retoma nesta etapa, porque a pasta da feature já existe).
3. Marcar este item como "Promovido para TASK-872" (ou o ID novo) no README e aqui.
4. Executar a partir da TASK-872, **uma task por vez, parando após cada uma**, teste primeiro (RED executado), commit local, nada empurrado sem aval. A primeira task de backend monta a stack de teste isolada (contêiner MySQL na 3307, `.env.testing`); a última a desmonta.
5. Antes do PR: `security-reviewer` (TASK-895), `pr-readiness-checker`, validação local do mantenedor e um PR único contra `dev`.

## Ações do mantenedor antes de começar
- **Conferir em produção o `LOG_CHANNEL`** (o `daily` guarda 14 dias, `backend/config/logging.php:72`, mas o canal efetivo não foi visto) **e o prazo dos backups do cPanel**: sem isso a TASK-903 (texto da política) não pode ser escrita.
- **Migration em produção:** uma migration aditiva em `ex_users` (`deactivated_at`, `anonymized_at`, `sessions_valid_after`); é gate humano no deploy.
- **Aval de hard delete** já dado para o que está no plan §12: `DELETE` físico só de notificações dela, convites **pendentes** dela como convidada, linhas de `ex_user_pre_create` com o e-mail dela e o arquivo da foto. Se o escopo crescer, pedir de novo.
- **Decisão jurídica** sobre a D4 (comprovantes ficam) e sobre o texto da política (R15).

## Tasks propostas (provisórias; critérios de aceite e dependências em `tasks.md`)
| # | Título | Tipo |
|---|---|---|
| 647 | Criar a migration de estado da conta e os helpers de estado no `User` | backend |
| 648 | Extrair `MemberExitService::exit` de `GroupMemberController::destroy`, sem mudar comportamento | backend |
| 649 | Criar o `SnapshotNameScrubber` com teste de unidade | backend |
| 650 | Rodar a sonda da D3 e fixar a configuração do scrubber | backend |
| 651 | Criar o middleware `account.active` (estado da conta e `sessions_valid_after`) | backend |
| 652 | Recusar o login por senha de conta desativada com 403, sem token | backend |
| 653 | Criar `AccountLifecycleService::reactivate` e reativar pela recuperação de senha | backend |
| 654 | Reativar pelo login com o Google | backend |
| 655 | Fazer o `WhatsAppNotifier` pular conta desativada | backend |
| 656 | Apontar a recuperação no `verify` do pré-cadastro e fixar o convite pendente a conta desativada | backend |
| 657 | Criar o limiter `account`, a confirmação da D1-A e o campo `has_password` em `GET /api/me` | backend |
| 658 | Criar os mailables e as views dos dois e-mails de aviso | backend |
| 659 | Criar `AccountLifecycleService::deactivate`, `POST /api/user/deactivate` e o aviso ao desativar | backend |
| 660 | Criar a fase 1 do `anonymize` (levantar bloqueios nos grupos) e o `dry-run` | backend |
| 661 | Criar `GET /api/user/account-impact` | backend |
| 662 | Fazer o `anonymize` sair dos grupos, soltar `created_by` e apagar os dados pessoais | backend |
| 663 | Fazer o `anonymize` anonimizar a linha de `ex_users` e apagar a foto depois do commit | backend |
| 664 | Aplicar o scrubber nos fechamentos selados dentro do `anonymize` (D3-B) | backend |
| 665 | Trocar o nome dela nas notificações dos outros (R12) | backend |
| 666 | Criar `DELETE /api/user` com o 422 `blocking` e o aviso ao excluir | backend |
| 667 | Escrever o teste de varredura de resíduos (R16) | backend |
| 668 | Escrever a matriz de autorização, rodar o `security-reviewer` e a suíte cheia do backend | backend |
| 669 | Criar o comando `account:delete` com `--dry-run` | backend |
| 670 | Escrever o runbook do operador | doc |
| 671 | Criar o hook `useAccountActions` e os tipos | frontend |
| 672 | Criar o `AccountActionDialog` (desativar e excluir) | frontend |
| 673 | Ligar os dois blocos no `Profile` e a saída da sessão | frontend |
| 674 | Fixar o 403 da conta desativada no login e a mensagem de reativação | frontend |
| 675 | Criar `excluir-conta.php` e ligá-la no rodapé, no sitemap e no contato | site |
| 676 | Reescrever §5 e §6 de `privacidade.php` (R15) | site |
| 677 | Registrar a convenção de dado pessoal e a regra de conta em `06-context-backend.md` e `01-specify.md` | doc |
| 678 | Descrever desativar e excluir no `MANUAL.md` e no `manual.html` | doc |
| 679 | Fechar a feature: suítes cheias, `pr-readiness-checker`, `implementation.md`, backlog 072 e desmontagem do ambiente | doc |

## Relação com outros itens
- **074** (app Flutter): adiado em 2026-11-16. A exclusão é pré-requisito do release dele, mas **vale sozinha**, pela LGPD e pela promessa da política. Se for baixar a prioridade deste item de ALTA para MEDIA enquanto o app não volta, é decisão do mantenedor.
- **Itens derivados, fora do escopo e já registrados:** 186 (exportar os dados da conta), 187 (gravar o id de quem agiu nas notificações), 188 (exclusão automática de conta desativada e agendador), 189 (selo de conta desativada e confirmação por outro membro), 190 (confirmação por e-mail e pedido público) e 191 (logs de login e logout gravam o e-mail).
- **Vizinhos:** 134 (login por senha de conta sem senha dá 500; a C1 evita o mesmo erro na conta anonimizada), 119 (o oráculo de existência do `forgotPassword`, `exists:` no `InvitationController.php:65`; a feature só garante que a conta desativada continua recebendo o e-mail de recuperação), 044 (expurgo geral do pré-cadastro; aqui só as linhas do e-mail da conta), 095 (`GroupController::destroy` apaga o grupo fisicamente a pedido de qualquer membro) e 103 (snapshot antigo identifica credor e devedor por nome, que é o risco da D3-B).

## Por que importa
Sem isso a Google Play recusa a publicação do app, e a eliminação dos dados é uma obrigação de privacidade independente da loja. Enquanto o app não sai, o motivo que continua de pé é a LGPD: a política já promete a exclusão por e-mail e hoje não há como cumpri-la sem mexer no banco de produção à mão, o que não funciona (um `UPDATE` deixaria o login e os tokens vivos, e um `DELETE` é barrado pelas chaves estrangeiras).

Tipo sugerido: backend (com frontend e site)

## Requisitos e decisões registrados por outras features

Vindos da feature `docs/feature/concluidas/202612/20261206-controle-de-gastos-pessoais/` (item 170, Meus gastos, plan v1.1, decisão D7). Nenhum deles foi decidido aqui ainda.

- **Requisito (dados novos):** a exclusão deve chamar o `PersonalSpendingPurger::forUser($userId)`, serviço que a feature do item 170 entrega pronto e testado. Ele apaga fisicamente os lançamentos pessoais e as classificações privadas do usuário, e nada mais. Esses dados são privados: nos dados compartilhados, **nunca anonimizar os lançamentos pessoais para o grupo; apagar**. A primeira execução do serviço sobre dado real é deste item, e o hard delete é gate humano.
- **Decisão pendente (trava por dívida):** a conta só pode ser excluída se não houver dívida em aberto? O sistema hoje não tem exclusão de conta. O mais próximo é a saída de grupo, que só bloqueia o credor com parcela alheia não paga e quem participa de despesa fixa ativa (`MemberExitBlockers`); quem apenas deve uma parcela pode sair. A trava da exclusão de conta é uma regra à parte, a decidir no specify deste item, e não faz parte do serviço de remoção do item 170.

## Resolução
Concluído em: 2026-12-18
Feature: docs/feature/concluidas/202611/20261116-exclusao-de-conta/   (arquivada, ADR-009)
Tasks: TASK-872 a TASK-906
PRs: https://github.com/isacaguiar/expense/pull/497
