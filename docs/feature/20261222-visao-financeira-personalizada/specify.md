# Specify — Visão financeira personalizada

> Feature: na tela de Despesas do grupo, o usuário passa a ver, por padrão, só os **valores a pagar e a receber dele e de quem ele pode pagar** ("quem paga por quem"), com a **Visão do grupo** a um toque, sem mudar nenhum total nem cálculo. Pedido novo do usuário (conversa de 2026-12-22), sem item prévio em `docs/sdd/03-tasks.md` nem issue de backlog.

Versão: 1.1 (aprovada em 2026-12-22) · Criado em: 20261222 · Issue: BL-209 (isacaguiar/expense#533)

**Origem das decisões.** O pedido original era mais largo (três visões, totais pessoais, pagamento parcial, 17 tasks). Na conversa de 2026-12-22 o usuário o **estreitou** com três correções, que valem acima do texto original:

1. "Dependente" **é** "quem paga por quem" (feature `20261109-responsavel-do-devedor`). Não se cria modelo novo.
2. **Nenhum cálculo muda.** A mudança é só restringir o que o usuário vê: os valores dele e de quem ele pode pagar, omitindo os dos demais.
3. **Os totais do grupo (Total, Pago, A pagar) não mudam**, em nenhuma das visões. Evolui só a exibição do valor a pagar **por pessoa**.

Fora isso, o usuário aprovou: a **D2-A** (quem entra é você + quem indicou você como quem paga por ele), o slug desta pasta e a correção do percentual pelo BFF, separada.

**Vocabulário.** Na interface o texto é "Quem paga por você", nunca "dependente" nem "Responsável" (este já designa o criador do grupo). Neste documento, **"meu conjunto"** = o usuário logado + os membros que o indicaram como quem paga por eles (`ex_group_member_responsibles.responsible_user_id = usuário`), **no grupo aberto**.

**v1.1 (2026-12-22):** a feature passa a cobrir também a **tela de Pagamentos**, a pedido do usuário: ver os pagamentos que ele tem de fazer, os que quem ele paga tem de fazer e os que os outros membros devem **a ele**. Muda o título do resumo, a D8 (agora aprovada: Pagamentos entra), o §3.4 (novo), as regras R13 a R15, os CA-15 a CA-18 e o §4. Nada do que já estava aprovado para a Despesas mudou. Decisões novas aprovadas na conversa: o recorte vale **só para o painel de acertos** (abas "Valores a pagar" e "Valores pagos"), a lista "Despesas do ciclo" **não muda**, e a escolha da visão é **uma só por grupo**, compartilhada entre Despesas e Pagamentos.

---

## 1. Problema

A tela de Despesas mostra, no painel lateral (`SummarySidePanel`), o saldo e o "À pagar" de **todos** os membros, na mesma altura. Quem só quer saber "o que eu devo e o que a pessoa por quem eu pago deve" precisa achar as próprias linhas no meio das dos outros (o saldo já põe o usuário primeiro, mas as demais continuam ali). O usuário quer enxergar só o que é dele e de quem ele pode pagar, sem perder a visão do grupo.

### 1.1 Verificação prévia

Li o código listado abaixo, sem rodar nada.

- Front: `ExpenseManager.tsx` (`:111`, `:648`, `:664`, `:765`), `SummarySidePanel`, `BalanceCards`, `SettlementList`, `CycleTotalsCards`, `ExpenseFilterBar`, `PayableSettlementList`, `utils/cycleOrdering.ts`, `hooks/useGroupCycle.ts`, `types/group.ts`.
- Back: `CycleSummaryService` (`compute`, `entries`), `MemberResponsibleService`, `GroupMemberController::index`, `routes/api.php`.
- Docs: specify da feature `20261109-responsavel-do-devedor` e da `20261110-quem-paga-se-declara-e-credor-recusa`.
- Backlog: BL-139, BL-026, BL-199, BL-208.

## 2. Achados confirmados

### 2.1 O que a tela mostra hoje

- Três cartões de totais (`CycleTotalsCards.tsx`): Total de despesas, Pago, A pagar. Somam o `value` **inteiro** de cada parcela, conforme `quota.paid` (`CycleSummaryService.php:247-249`). **Não mudam** (decisão 3).
- Os totais vêm do `summary.totals`, **não da lista filtrada**: buscar ou filtrar não os altera (`ExpenseManager.tsx:643-650`). Esse comportamento já é o que o pedido quer definir; só fica registrado como regra (R7).
- O painel lateral tem duas abas: **Saldo** (`BalanceCards`, um cartão por membro com "a receber" ou "a pagar") e **À pagar** (`SettlementList`, os acertos par devedor→credor já compensados).
- Os filtros da lista (`ExpenseFilterBar`) são busca, credor, devedores, tipo e status; já existe o filtro **Devedores**.

### 2.2 Todos os valores por pessoa já vêm do backend

`summary.balances` (`user_id`, `name`, `avatarUrl`, `balance`) e `summary.settlements` (`from_user_id`, `to_user_id`, `amount`, estado do comprovante) trazem o que a visão pessoal precisa, com o id de cada pessoa. **Não há cálculo novo, nem campo novo, nem rota nova.** O saldo é por **membro** e o acerto é por **par** (já compensado, `CycleSummaryService::compute`, `:293-325`).

### 2.3 O vínculo "quem paga por quem" já chega ao front

`GET /api/groups/{id}/members` devolve `responsibles` (`id`, `name`) em cada membro (`GroupMemberController.php:28-39`, `types/group.ts:44`). Quem o usuário pode pagar = os membros cuja lista `responsibles` contém o id dele. O vínculo é **por grupo** e muda de grupo para grupo; a Despesas já é de um grupo só.

### 2.4 O "meu conjunto" já é usado em Pagamentos

`orderSettlementsForViewer(settlements, viewerId, nameFor, alsoFirstIds)` (`utils/cycleOrdering.ts:99-121`) já põe primeiro os acertos do usuário e os de quem ele paga (`alsoFirstIds`), e `PayableSettlementList` já libera os botões para `canPayFor`. A regra de pertencimento existe; falta aplicá-la como **recorte** (e não só como ordem) na tela de Despesas.

### 2.5 Não há "dependente" nem "pagamento parcial" no modelo

- O vínculo não tem hierarquia: um devedor pode ter **vários** responsáveis, e um responsável pode pagar por **vários** devedores (muitos-para-muitos, `MemberResponsibleService::replace`). O mesmo devedor pode, portanto, aparecer no conjunto de **duas** pessoas, cada uma na sua tela; **nunca** é somado duas vezes na mesma tela (R3).
- `quota.paid` é booleano. Pagamento parcial **não existe** e não é criado aqui (§4).

### 2.6 O percentual "100%" com pendência é um defeito já existente

`percentOf` usa `Math.round` (`CycleTotalsCards.tsx:16`): R$ 8,00 pendentes em R$ 13.976,62 mostram "100%" no Pago. Não depende desta feature e **não entra nela**: segue pelo BFF (`/novo-bug`), decisão do usuário.

### 2.7 Itens do backlog que tocam o tema

| Item | Relação |
|---|---|
| BL-139 | Painel pessoal (`GET /me/overview`) não enxerga quem paga por quem. **Outra tela**; fica fora, mas esta feature não o contradiz. |
| BL-199 | Divergência de R$ 0,01 entre o saldo e a soma das linhas. Pode aparecer na soma do "meu conjunto" (RK2). |
| BL-026 | Filtro e paginação no servidor da lista de despesas. Fora. |
| BL-208 | Avatares nos cartões de Pagamentos. Mesmo componente visual, outra tela. |

## 3. Requisitos

### 3.1 O que a feature entrega

Na tela de Despesas do grupo, o painel lateral ganha duas visões, escolhidas por um seletor de dois estados:

- **Minha visão** (padrão): só os saldos e os acertos do **meu conjunto**.
- **Visão do grupo**: tudo, como é hoje.

### 3.2 Regras

- **R1 — Pertencimento.** O meu conjunto é o usuário logado mais os membros que o indicaram como quem paga por eles **no grupo aberto**. Um membro que saiu do grupo e ainda é ponta de um acerto (`formerMember`) segue a mesma regra: entra se for o próprio usuário ou alguém que o indicou.
- **R2 — Recorte, não cálculo.** A Minha visão **filtra** `summary.balances` e `summary.settlements` pelo meu conjunto. Não recalcula, não soma o que o backend já fechou, não reordena regra de negócio. Um acerto entra se o **devedor** (`from_user_id`) está no meu conjunto **ou** se o **credor** (`to_user_id`) é o próprio usuário (o que eu tenho a receber continua visível); acerto entre dois outros membros fica de fora.
- **R3 — Sem duplicidade.** Cada pessoa e cada acerto aparece **uma vez** na tela, mesmo que a pessoa tenha mais de um vínculo com o usuário.
- **R4 — Meu total a pagar.** A Minha visão mostra, acima da lista, **"Meu total a pagar"** = a soma dos `amount` dos acertos cujo devedor está no meu conjunto e que ainda **não** estão quitados (mesmo critério de "pendente" que `PayableSettlementList` já usa). Rótulo secundário: "Inclui quem paga por você" quando o conjunto tem mais de uma pessoa. É uma **soma de valores que o backend já devolveu**, feita em centavos inteiros (mesmo cuidado de `cycleOrdering.ts`).
- **R5 — Detalhe por pessoa.** O "Meu total a pagar" expande (detalhamento progressivo) para uma linha por pessoa do conjunto: avatar, nome, vínculo ("Você" ou "Paga por você") e o valor a pagar dela. A soma das linhas é igual ao total (R10).
- **R6 — Totais do grupo intactos.** Os três cartões (`CycleTotalsCards`) não mudam de valor, de rótulo nem de posição em nenhuma das visões; no máximo ganham a palavra "do grupo" no "Total de despesas" se o usuário aprovar (D5).
- **R7 — Filtros não alteram indicadores.** Buscar e filtrar a lista **não** muda os totais nem o recorte do painel (comportamento atual, agora normativo). O painel lateral só muda com o seletor de visão e com o ciclo escolhido.
- **R8 — Sem exposição nova.** A API **não muda**. A Visão do grupo continua devolvendo e mostrando tudo, como hoje; portanto a omissão na Minha visão é de **apresentação**, não uma barreira de segurança (o usuário já pode ver os valores dos demais). Qualquer endurecimento disso seria outra feature (RK1).
- **R9 — Quem não tem ninguém.** Sem vínculos, o meu conjunto é só o usuário, e a Minha visão mostra só as linhas dele.
- **R10 — Consistência.** O "Meu total a pagar", a lista da aba À pagar e o detalhe por pessoa vêm da **mesma** filtragem e da mesma soma, sem recálculo paralelo.
- **R11 — Ciclos selados e antigos.** Snapshots antigos sem o vínculo ou sem `confirmationStatus` seguem o fallback atual. O vínculo lido é o **atual** (`GET /members`): a Minha visão de um ciclo passado usa quem é responsável **hoje**, não quem era na época. Isso é uma limitação documentada (RK3), não uma regra nova de retroatividade.
- **R12 — Estados.** Sem membros no conjunto com valor, a Minha visão mostra "Você não tem valores a pagar neste ciclo." (e a lista de quem recebe continua se houver). Grupo sem despesas mostra valores zerados, sem erro. Carregamento e erro seguem os da página.

### 3.3 Perguntas que o usuário já respondeu e as que ficam abertas

| # | Decisão | Proposta | Estado |
|---|---|---|---|
| D1 | Como é o "meu a pagar" | Soma dos **acertos já compensados** do meu conjunto (sem cálculo novo) | Aprovada ("não muda nada em cálculo") |
| D2 | Quem entra | Você + quem indicou você | Aprovada |
| D3 | Percentual "100%" | Bugfix pelo BFF, separado | Aprovada |
| D4 | Visão padrão | **Minha visão** | **Aberta**: recomendo sim, porque é o motivo do pedido; o seletor lembra a última escolha (D6) |
| D5 | Rótulo "Total de despesas" | Acrescentar "do grupo" | **Aberta**: recomendo sim, custo zero, evita ler como total pessoal |
| D6 | Persistir a escolha da visão | Por grupo, em `localStorage`, sem backend | **Aberta**: recomendo sim; padrão do projeto para preferências de tela |
| D7 | Atalho "Meu total a pagar" filtra a lista | Ao tocar, aplica na lista os filtros **Devedores = meu conjunto** + **Status = Pendentes** (reaproveita `useExpenseFilters`), com chip para desfazer | **Aberta**: é o único ponto que mexe na lista; recomendo incluir como task separada e opcional |
| D8 | Aplicar a Minha visão também na Pagamentos | Sim, só no painel de acertos (v1.1) | Aprovada (v1.1), substitui a proposta anterior de deixar fora |
| D9 | Preferência da visão | Uma só por grupo, valendo para Despesas e Pagamentos | Aprovada (v1.1) |

### 3.4 Pagamentos (v1.1)

Hoje o painel de acertos da Pagamentos (`PaymentSettlementsPanel`) mostra, nas abas "Valores a pagar" e "Valores pagos", os acertos de **todos** os membros, com os do usuário e de quem ele paga primeiro (`orderSettlementsForViewer`, `payForUserIds`). A mudança:

- **Minha visão** (padrão): só os acertos em que o **devedor** é o usuário ou alguém por quem ele paga, **ou** em que o **credor** é o próprio usuário. É a R2, sem mudança de função.
- **Visão do grupo**: como hoje.
- **R13 — Só o painel de acertos.** A lista "Despesas do ciclo" e a barra de filtros ao lado não mudam, em nenhuma visão.
- **R14 — Contagens.** "Valores a pagar (N)" e "Valores pagos (N)" contam só o que a visão atual mostra. A repartição entre as abas continua por `confirmedAt` (`splitSettlementsByConfirmation`), sem mudança.
- **R15 — Ações intactas.** Pix, envio de comprovante, aceite, recusa, exclusão e complemento seguem as regras atuais de `PayableSettlementList`; o recorte só decide quais linhas existem. O credor continua vendo "Deve pagar a você" e as ações de decisão dele.
- **R16 — Mesma preferência.** A escolha da visão é a mesma de Despesas (mesma chave por grupo, plan §3). O vínculo vem do `GET /members` que `Payments.tsx` já lê.
- **Vazio.** Sem nenhum acerto na visão: "Nenhum acerto seu neste ciclo." (a mensagem de "sem acertos no grupo" segue para o ciclo sem nenhum).

## 4. Fora de escopo desta feature

- Qualquer mudança de **cálculo**, rateio, saldo, compensação ou arredondamento (BL-199 segue à parte).
- Mudar os **totais do grupo** ou criar totais pessoais por cota de despesa.
- **Pagamento parcial**: não existe no modelo (`quota.paid` booleano); o CA07 do pedido original fica como limitação.
- **Mudança de contrato da API**, rota nova ou campo novo.
- Endurecer a API para **esconder** valores de outros membros (RK1).
- O percentual "100%" com pendência (BFF próprio).
- Painel pessoal (`/me/overview`, BL-139), relatório de fechamento e site.
- A lista "Despesas do ciclo" da Pagamentos e os seus filtros (R13).
- Orçamento, previsão, exportação, notificações, dashboard entre grupos, integração bancária.
- Troca de responsável com regra retroativa (RK3).

## 5. Riscos

| # | Risco | Tratamento |
|---|---|---|
| RK1 | O usuário pode achar que "Minha visão" protege os valores dos outros; a API continua entregando tudo | R8 documenta; a UI não promete sigilo |
| RK2 | Soma do meu conjunto diverge R$ 0,01 do saldo (BL-199) | Somar os `amount` dos acertos (já arredondados pelo backend), nunca recalcular de saldos; teste de consistência R10 |
| RK3 | Vínculo mudou depois do ciclo: ciclo selado mostra o conjunto de hoje | Limitação aceita e dita na tela do ciclo selado só se o usuário pedir |
| RK4 | `GET /members` não vem junto com o `summary`: janela de uma requisição sem o vínculo | Mostrar a Visão do grupo até o vínculo carregar, nunca a Minha visão incompleta (R12) |

## 6. Critérios de aceite (Given/When/Then)

- **CA-1 (sem vínculos).** Dado o usuário sem ninguém que o indique, quando abre Despesas, então a Minha visão mostra só os saldos e os acertos dele.
- **CA-2 (com vínculos).** Dado A (usuário) com R$ 210,00 a pagar e dois membros que o indicaram, com R$ 90,00 e R$ 50,00, quando abre a Minha visão, então "Meu total a pagar" mostra R$ 350,00 e o detalhe tem 3 linhas somando R$ 350,00.
- **CA-3 (terceiros).** Dado um acerto pendente de alguém fora do meu conjunto, quando abro a Minha visão, então ele não aparece nem entra no total.
- **CA-4 (grupo).** Quando escolho Visão do grupo, então vejo todos os saldos e acertos, idêntico a hoje.
- **CA-5 (totais).** Em qualquer visão, os três cartões de totais mostram os mesmos valores de hoje.
- **CA-6 (filtros).** Quando busco ou filtro a lista, então os totais, o painel e o "Meu total a pagar" não mudam.
- **CA-7 (a receber).** Dado que o usuário tem a receber de alguém fora do conjunto, então esse acerto aparece na Minha visão, e o a pagar não o oculta.
- **CA-8 (duplicidade).** Dado um membro que tem o usuário e outra pessoa como responsáveis, então ele aparece uma vez na tela do usuário.
- **CA-9 (padrão e memória).** Dado que escolhi a Visão do grupo, quando volto ao grupo, então ela continua escolhida (se D6 aprovada).
- **CA-10 (carregamento).** Enquanto o vínculo não carregou, a tela mostra a Visão do grupo e não a Minha visão incompleta.
- **CA-11 (atualização).** Quando um acerto é quitado, então o "Meu total a pagar", a lista e o detalhe refletem a nova situação.
- **CA-12 (grupo vazio).** Grupo sem despesas mostra zeros e o estado vazio, sem erro.
- **CA-13 (celular).** Em 375 px o seletor, o total e o detalhe ficam legíveis, sem rolagem horizontal.
- **CA-14 (acessível).** O seletor e o detalhe se operam por teclado, e o estado ("Minha visão", "Visão do grupo") não depende só de cor.
- **CA-15 (Pagamentos: o que devo).** Dado que devo a B e alguém por quem pago deve a C, quando abro Pagamentos na Minha visão, então vejo os dois acertos em "Valores a pagar".
- **CA-16 (Pagamentos: o que me devem).** Dado que D me deve, então o acerto "D deve pagar a você" aparece, e as ações do credor continuam disponíveis.
- **CA-17 (Pagamentos: terceiros).** Dado um acerto entre dois membros fora do meu conjunto, então ele não aparece na Minha visão e aparece na Visão do grupo.
- **CA-18 (Pagamentos: contagem e preferência).** As contagens das abas refletem a visão escolhida, e a escolha feita em Despesas vale em Pagamentos, e o inverso.
