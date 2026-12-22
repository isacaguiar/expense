# `GET /groups/{id}/expenses/gross-debts` ficou sem consumidor no web: remover ou usar no app

ID: 193
Origem: docs/feature/concluidas/202612/20261214-painel-unificado-meus-grupos/specify.md §2.4 e regra A7 (§4); `backend/routes/api.php:119`, `backend/app/Http/Controllers/ExpenseController.php` (`grossDebts`, `:1364`)
Criado em: 2026-12-14
Prioridade: MEDIA
Status: Concluído

## Descrição
O endpoint `GET /api/groups/{groupId}/expenses/gross-debts` (`ExpenseController::grossDebts`) devolve a árvore credor → devedores em valores brutos, um valor por par, sem o netting de `summary`/`settlements`. O **único consumidor era o web** (`useGroupGrossDebts` e `GroupGrossDebtsPanel`, a linha expansível do antigo `Dashboard`), e a feature do Painel unificado removeu os dois (TASK-834): "quem deve a quem" já está na aba "À pagar" do grupo. A feature não toca o backend (A7: "remover backend é outra decisão"), então o endpoint continua de pé, **sem nenhum consumidor** (o `app/` Flutter ainda nem existe).

O que ficou pendurado no backend:

- **Rota e método:** `routes/api.php:119` e `ExpenseController::grossDebts`. O comentário do método ainda diz "usada pela linha expansível do Dashboard", o que deixou de ser verdade.
- **Testes dedicados (12):** `ExpenseControllerGrossDebtsTest.php` (6) e `ExpenseControllerGrossDebtsContactPrivacyTest.php` (6, Pix e contato do credor).
- **Testes de outras frentes que usam o endpoint como sonda:** `ExpenseControllerFormerMemberPayloadTest.php` (contato do ex-membro e contagem de queries), `FormerMemberSecurityReviewTest.php:112`, `PendingInviteeSecurityTest.php:87` e `PurchasePaymentNonRegressionTest.php` (`:330`, NR-07 que fixa a decisão D13, e `:881`). Remover o endpoint obriga a reapontar essas sondas para outra rota, sem perder a garantia de privacidade que elas dão.

## Por que importa
Manter uma rota sem uso tem custo e risco: são 12 testes mais as sondas para conservar; a rota mostra a qualquer membro o e-mail do credor e, se ele aceita compartilhar, o Pix (superfície de privacidade que o item 175 teve de fechar, com teste próprio); e ela carrega dois defeitos latentes já anotados, o `500` por pagador nulo quando a exclusão de conta existir (087) e a divergência com `settlements` por ignorar quota paga (111). Pior: um app novo que encontre a rota na documentação da API pode adotá-la sem saber que ela diverge da fonte da verdade das telas.

## Decisões em aberto
A fechar quando alguém promover o item.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | O que fazer com o endpoint | A) manter como está até o desenho das telas do app Flutter dizer se ele precisa da árvore bruta, e então remover<br>B) remover já: rota, método, os 12 testes dedicados e reapontar as 4 sondas<br>C) manter e passar a usá-lo no app | **A**, com B como destino se o app não pedir a árvore | Remover rota é quebra de contrato (Constitution §4, item 1: só rota ou campo aditivo, ou `/api/v2`), e as sondas de privacidade precisam ser reescritas com cuidado. Como o app ainda não tem telas desenhadas, decidir agora é cedo. C só vale se o app mostrar "quem deve a quem" bruto, e a divergência do 111 desaconselha: a fonte da verdade das telas é `settlements`. |
| D2 | O comentário de `grossDebts` | A) corrigir já, junto de qualquer mudança no backend<br>B) corrigir só quando a D1 decidir | **B** | A correção é de comentário, mas a feature do Painel é só frontend; o comentário morre ou é reescrito com a D1. |

## Efeito em outros itens do backlog
Conferido em 2026-12-14. Nenhum foi alterado por este item; ficam como sugestão para quem fechar a feature.

| Item | Situação depois da remoção do painel |
|---|---|
| 087 `gross-debts-pagador-nulo-sem-checagem` | Continua valendo enquanto o endpoint existir; **fecha sozinho** se a D1 for B. |
| 088 `informar-pagamento-botao-so-visual-destino` | **Perdeu o objeto:** o botão era do `GroupGrossDebtsPanel`, removido. **Fechado como obsoleto em 2026-12-15** (arquivo em `concluidos/`). |
| 089 `api-dashboard-stub-e-codigo-morto` | `Navbar.tsx` e `InternalLayout.tsx` seguem sem importação; o texto fala em redirecionar `/dashboard` para `/meus-grupos`, hoje `/painel`. |
| 109 `cinco-copias-da-data-curta-no-frontend` | Duas das cinco cópias (`GroupGrossDebtsPanel`, `MyItemsList`) foram apagadas; sobram três. |
| 111 `grossdebts-ignora-quota-paga-e-diverge-de-settlements` | O "Dashboard" que mostrava a divergência não existe mais; vale só se o endpoint for usado de novo. |

Relacionado: 074 (o app Flutter consome o contrato), 072 (exclusão de conta, que torna o 087 alcançável).

Tipo sugerido: backend

## Resolução
Concluído em: 2026-12-22
Feature: docs/feature/20261221-remover-endpoint-gross-debts/ (vai para `docs/feature/concluidas/202612/` depois do merge, ADR-009)
Tasks: TASK-941, TASK-942, TASK-943, TASK-944, TASK-945
Resultado: opção B da D1. Saíram a rota `GET /groups/{groupId}/expenses/gross-debts`, o `ExpenseController::grossDebts` e os 12 testes dedicados; as 4 sondas de privacidade foram reapontadas e um teste novo trava o `404`. O `01-specify` foi para a v1.22. O risco de algum cliente ainda chamar a rota foi aceito por ele, com a janela curta de log (cerca de 11 horas) conferida antes.
PRs: https://github.com/isacaguiar/expense/pull/525
