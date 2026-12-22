# Specify — Remover o endpoint GET /groups/{id}/expenses/gross-debts

> Feature: apagar a rota `GET /api/groups/{groupId}/expenses/gross-debts`, o método `ExpenseController::grossDebts` e os testes que só existiam por causa dele, sem perder a cobertura de privacidade e de pagamento que os outros testes davam por meio dele. Origem: item 193 do backlog, decisão D1 pela opção B (escolha dele, 2026-12-21).

Versão: 1.0 · Criado em: 20261221

---

## 1. Problema

O endpoint devolve a árvore credor → devedores em valores brutos. O único consumidor era o web (`useGroupGrossDebts` e `GroupGrossDebtsPanel`, a linha expansível do antigo `Dashboard`), e a feature do Painel unificado apagou os dois (TASK-834). Desde então a rota fica de pé sem ninguém que a chame, e o app Flutter (`app/`) ainda nem existe.

Custos de deixar como está:

- **Superfície de privacidade sem uso.** A rota mostra a qualquer membro do grupo o e-mail do credor e, se ele aceita compartilhar, o Pix. O item 175 teve de fechar isso com teste próprio.
- **Dois defeitos latentes que só existem enquanto ela existir:** o `500` por pagador nulo quando a exclusão de conta existir (item 087) e a divergência com `settlements`, porque ela pula a quota paga e `settlements` não (item 111).
- **Manutenção:** 12 testes dedicados mais quatro arquivos de outras frentes que a usam como sonda.
- **Risco para o app novo:** quem ler a documentação da API pode adotar a rota sem saber que ela diverge da fonte da verdade das telas (`settlements`).

Risco da remoção: é uma quebra de contrato (Constitution §4.1). Ver a decisão D1.

## 2. Achados confirmados

Conferidos no código atual (`dev` em `048c8570f9`).

### 2.1 A rota e o método

`backend/routes/api.php:122`: `Route::get('/groups/{groupId}/expenses/gross-debts', [ExpenseController::class, 'grossDebts']);`, dentro do grupo `jwt.auth`. O método está em `backend/app/Http/Controllers/ExpenseController.php:1367` (cerca de 95 linhas, até o `return` da árvore) e o docblock dele, logo acima, ainda diz "usada pela linha expansível do Dashboard". Nenhuma outra rota casa com esse URI, então depois da remoção a resposta é `404` (não `405`).

### 2.2 Nenhum consumidor, em três frentes

| Frente | Resultado |
|---|---|
| Repositório | `frontend/src` não chama o endpoint; as duas menções em `ExpenseView.tsx:119-120` são comentário sobre componentes já removidos. `app/` não existe. |
| Front em produção | O app é um único arquivo JS de cerca de 835 KB (`expense.novemax.com.br/app`, publicado em 20/12) e **não tem nenhuma ocorrência** de `gross-debts`. |
| Log de acesso da API (feito por ele via SSH) | Cobre **só 21/12 das 11:07 às 22:25** (cerca de 11 horas, é o log do dia) e **não tem nenhuma chamada** a `gross-debts` nem a `/api/dashboard`. |

### 2.3 Testes dedicados (12), que saem com o endpoint

`ExpenseControllerGrossDebtsTest.php` (6 testes, 190 linhas) e `ExpenseControllerGrossDebtsContactPrivacyTest.php` (6 testes, 182 linhas, Pix e contato do credor). Os dois arquivos só testam este endpoint.

### 2.4 Quatro arquivos de outras frentes usam o endpoint, e cada um pede um tratamento

| Arquivo | Como usa | Tratamento |
|---|---|---|
| `ExpenseControllerFormerMemberPayloadTest.php` (11 testes) | 4 testes e o helper `grossDebtsAs` são sobre o endpoint (`:214`, `:248`, `:263`, `:316`: contato do ex-membro e contagem de queries); os outros 7 cobrem `show` e `update`. | Apagar os 4 testes, o helper e a menção no docblock (`:20`); os 7 ficam. |
| `FormerMemberSecurityReviewTest.php:112` | Uma linha numa lista de 16 leituras que quem ficou faz sobre o grupo. | Tirar a linha. As outras 15 rotas da lista (membros, `show`, `closing-report`, `me/overview`...) seguem provando que nada carrega o contato de quem saiu. |
| `PendingInviteeSecurityTest.php:87` | Uma linha numa lista de 14 leituras de membro. | Tirar a linha. |
| `PurchasePaymentNonRegressionTest.php` (16 testes) | `:296-331` (NR-03) tem duas entradas `gross-debts` num mapa de saídas que não podem mudar com `paid_at`/`paid_by`; `:602-640` (NR-07) é um teste inteiro sobre a divergência `grossDebts` x `settlements`; `:873-881` mistura NR-05, NR-07 e NR-08 e tem uma asserção de `gross-debts`. | Tirar as 2 entradas do NR-03 e do docblock. No NR-07 e no teste de `:873`, tirar só o que é de `gross-debts` e **manter o que é de `settlements`** (que segue cobrando a dívida até o devedor confirmar). Renomear o que ficar sem a palavra `gross_debts`. |

### 2.5 Documentação viva que cita o endpoint

`docs/sdd/01-specify.md:122` lista `GET /groups/{groupId}/expenses/gross-debts` entre os pontos onde o Pix some para quem não é a própria pessoa. Depois da remoção a frase fica errada, então a feature a ajusta (v1.22). Os ADRs (`ADR-008`) só citam o endpoint como histórico e não mudam (ADR-002).

### 2.6 Outros itens do backlog que mencionam o endpoint

| Item | Como menciona | Efeito da remoção |
|---|---|---|
| 087 `gross-debts-pagador-nulo-sem-checagem` | É sobre `grossDebts` | **Perde o objeto** (fecha) |
| 111 `grossdebts-ignora-quota-paga-e-diverge-de-settlements` | É sobre `grossDebts` | **Perde o objeto** (fecha) |
| `acoes-de-pagamento-identificam-o-ciclo-por-cycles-ago` | Lista `gross-debts` entre as leituras com `cycles_ago` sem `min:0` (D3) | Segue aberto: continua valendo para `summary` |
| `corpo-do-404-do-find-or-fail-vaza-existencia-do-grupo` | Lista a rota numa tabela | Segue aberto |
| `endurecer-upload-e-download-de-comprovante` | D5 (teto de `cycles_ago`) cita `grossDebts` | Segue aberto: valem as outras rotas |
| `contato-do-credor-no-overview-e-pix-por-email`, `travar-o-gerador-de-pix...` | Citam `gross-debts` como exemplo ou histórico | Sem ação |

## 2.7 Requisitos

| # | Requisito |
|---|---|
| R1 | Remover a rota de `routes/api.php`, o método `ExpenseController::grossDebts` e o docblock dele, depois de repetir o `grep` na hora da task e confirmar que nada os usa fora do que está listado em 2.3 e 2.4. |
| R2 | Depois da remoção, `GET /api/groups/{id}/expenses/gross-debts` responde `404` com e sem token, e um teste novo trava isso (mesmo desenho do `DashboardRouteRemovedTest`). |
| R3 | Apagar os 2 arquivos de teste dedicados (12 testes) e tratar os 4 arquivos de sonda como na tabela 2.4. Nenhum outro teste é editado. |
| R4 | **Nenhuma cobertura se perde:** privacidade do contato (ex-membro, convidado pendente, Pix e WhatsApp) segue testada pelas outras rotas, e a cobrança de `settlements` com quota paga segue testada. A task mostra isso com um teste que ainda falha se o contato vazar por uma rota que sobrou (a mutação). |
| R5 | Suíte do backend verde e Pint limpo, com contagem esperada de testes calculada antes (12 + 4 + testes que saírem do `PurchasePaymentNonRegressionTest` + 2 novos). |
| R6 | Ajustar `docs/sdd/01-specify.md:122` (v1.22). |
| R7 | Fechar os itens 193, 087 e 111 (Resolução, `concluidos/`, README) e acrescentar uma nota de uma linha nos três itens abertos que listam a rota como alvo de outra mudança (tabela 2.6). |
| R8 | O front não é tocado. O comentário de `ExpenseView.tsx:119-120` fica (é história sobre componentes removidos). |

## 2.8 Decisões

| # | Decisão | Escolha | Observação |
|---|---|---|---|
| D1 do item | O que fazer com o endpoint | **B, remover agora** (escolha dele, 2026-12-21) | O item recomendava A (esperar o desenho do app Flutter) com B de destino. A conferência de que ninguém precisa dele agora foi feita nas três frentes de 2.2. |
| D1 | Risco de quebra de contrato (Constitution §4.1) | **Aceito por ele em 2026-12-21**, com a evidência de 2.2 | A janela do log é curta (cerca de 11 horas). Quem chamar a rota depois passa a receber `404`, e o log de acesso do Apache mostra essas chamadas. Registrar no PR. |
| D2 | Itens 087 e 111 | **Fechar os dois com esta feature** (proposta, ele confirma ao aprovar este specify) | Ambos só existem enquanto o endpoint existir. O 109 (datas curtas no front) não entra. |
| D3 | Notas nos itens que citam a rota | **Uma linha em cada um dos 3 itens da tabela 2.6 que a usam como alvo** (proposta) | Evita que quem os promover tente mexer numa rota que não existe mais. Não fecha nem reescreve esses itens. |

## 3. Fora de escopo

- O front (`frontend/`) e o app Flutter.
- `GET /me/overview`, `settlements`, `closing-report`, `summary` e qualquer outra rota: nada é criado nem alterado, só uma é removida.
- Os itens 109 e os outros que só citam o endpoint como exemplo (tabela 2.6).
- Os ADRs e as features arquivadas (histórico).
- Deprecação por período, cabeçalho `Deprecation` ou redirecionamento: não há consumidor para avisar.
