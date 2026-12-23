# Specify — Resumo financeiro unificado e "Minha parte" na tela de Despesas

> Feature: na tela de Despesas do grupo, juntar os indicadores num único card "Resumo financeiro" que muda com a visão, mostrar a composição do valor a pagar, filtrar por responsabilidade e separar o valor total da despesa da parte que cabe ao usuário. Pedido novo (conversa de 2026-12-23), sem item prévio em `docs/sdd/03-tasks.md`.

Versão: 1.0 (aprovada em 2026-12-23) · Criado em: 20261223 · Referência visual aprovada: [maquete.html](maquete.html) (dados fictícios)

## 1. Problema e intenção

A feature `concluidas/202612/20261222-visao-financeira-personalizada` criou "Minha visão" só no painel lateral. Os três cartões do topo e a coluna "Valor" continuam mostrando números do grupo, então quem quer saber "quanto é meu" precisa sair do topo, ir ao painel e fazer conta na tabela.

**Objetivo:** em Minha visão, o que aparece primeiro é do usuário e de quem ele paga; a visão do grupo continua a um toque.

**Não objetivos:** mudar cálculo, rateio, saldo ou compensação; mudar a API; mexer em Pagamentos além da apresentação dos filtros (R12a), no Relatório de Fechamento ou no app móvel; pagamento parcial.

**Anti-objetivo:** dois números "a pagar" diferentes para a mesma pessoa em telas diferentes.

## 2. Abordagens consideradas

| Abordagem | Ganha | Custa |
|---|---|---|
| **1. Card único no topo, tabela em largura total (escolhida)** | Fiel às imagens de referência; tabela com espaço para a coluna nova; boa ordem no celular | É a que mais mexe na tela |
| 2. Card na coluna lateral | Muda menos | Card estreito; no celular os totais iriam para depois da lista |
| 3. Só trocar os números dos cartões atuais | Mais barata | Saldo continua separado; não fica como nas imagens |

## 3. Requisitos

**Vocabulário.** "Meu conjunto" = o usuário + quem ele paga no grupo (`buildPersonalScope`). A interface não usa "dependente" nem "responsabilidade sob".

### 3.1 Card "Resumo financeiro"

```
Aberto
Resumo financeiro  (Minha visão | Visão do grupo)        Prévia  ^
 Total do grupo | Meu pago    | Meu a pagar v | Meu saldo v
 R$ 13.976,62   | R$ 2.450,00 | R$ 350,00     | + R$ 1.728,98

Recolhido
Resumo financeiro  (Minha | Grupo)  A pagar R$ 350,00 · Saldo + R$ 1.728,98  Prévia  v
```

- **R1.** O card substitui, nesta tela, `CycleTotalsCards` e `SummarySidePanel`. A tabela passa a ocupar a largura toda. O selo Prévia/Definitivo vai para o cabeçalho do card; o selo de status do ciclo continua acima. Os quatro valores ficam numa faixa só; composição e saldo abrem abaixo dela.
- **R1a. Recolher.** Uma seta no card substitui o botão "Ocultar totais". Recolhido, o card mostra o título, o seletor de visão, o "a pagar", o saldo, o selo e a seta. Começa aberto; a escolha fica lembrada em `expense.despesas.totalsHidden` (quem já ocultava os totais passa a ver o card recolhido).
- **R2.** O seletor é o `PersonalViewToggle`, com a mesma preferência por grupo. Enquanto o vínculo não carrega, fica desabilitado na Visão do grupo.

| Parte | Minha visão | Visão do grupo |
|---|---|---|
| Total do grupo | `totals.total` | igual |
| Segundo valor | **Meu pago**: soma dos acertos **não pendentes** cujo devedor está no meu conjunto | **Pago pelo grupo**: `totals.paid` |
| Terceiro valor | **Meu a pagar**: soma dos acertos **pendentes** do meu conjunto (regra atual) | **A pagar pelo grupo**: `totals.pending` |
| Saldo (título) | **Meu saldo** | **Saldos** |
| Saldo (aberto) | abas Saldo e À pagar recortadas pelo meu conjunto, como hoje | as mesmas abas, de todos |

- **R3.** "Pendente" é o critério de `isSettlementPending`: sem confirmação, recusado, ou aguardando aceite do credor. "Pago" é o complemento exato. Soma em centavos inteiros.
- **R4.** O cabeçalho do saldo mostra, nas duas visões, o saldo do próprio usuário ("a receber", "a pagar" ou zerado). Sem saldo identificável para o usuário, mostra só o título.
- **R5.** Composição e saldo começam fechados. Cada um abre por teclado e expõe `aria-expanded`.
- **R6. Composição do a pagar.** Uma barra proporcional (decorativa, `aria-hidden`; quem deve zero não tem segmento) e uma linha por pessoa do meu conjunto: nome, "Você" ou "Você paga por essa pessoa", valor; no fim, o total. A soma das linhas é o total (mesma função, `pendingByPerson`). "Ver na lista" continua ali e aplica só o filtro de Devedores = meu conjunto, sem mexer no Status (substitui a D7 da feature anterior). O chip "Desfazer" acompanha esse filtro.
- **R7.** Com total zero a pagar, mostra "Você não tem valores a pagar neste ciclo.", sem expandir.
- **R8.** Recolher o card fecha a composição e o saldo. Recolhido ou aberto, a visão escolhida continua valendo para a tabela e os filtros.
- **R9.** Buscar e filtrar a lista não altera nada no card.

### 3.2 Filtro "Responsabilidade"

- **R10.** Três opções: **Todas** (padrão), **Minhas** e **Quem você paga**. Aparece só na Minha visão e só para quem paga por alguém. Ao sumir (troca de visão ou de ciclo), deixa de filtrar. Sem persistência.
- **R11.** "Minhas" = despesas em cujo rateio o usuário está; "Quem você paga" = despesas em cujo rateio há alguém que ele paga; "Todas" = todas as despesas do grupo, sem restrição. Combina em **E** com busca, credor, devedores, tipo e status.
- **R12.** A barra é compartilhada com Pagamentos; o filtro novo não aparece lá.
- **R12a. Apresentação dos filtros (Despesas e Pagamentos).** Responsabilidade (só em Despesas), Tipo e Status deixam de ser grupos de botões e passam a ser listas suspensas de escolha única, com o nome no próprio campo. Busca, Credor, Devedores e as listas formam uma grade: três colunas no computador; abaixo de `sm`, a busca em linha inteira e o resto em duas colunas. Credor e Devedores continuam de escolha múltipla. As opções de Tipo e Status passam a começar por **Todos**.

### 3.3 Tabela e cartões de despesa

- **R13.** Na Minha visão, a coluna "Valor" vira **Valor total** e ganha ao lado **Minha parte**. Na Visão do grupo, a tabela fica como hoje.
- **R14.** Minha parte = `valuePerPerson` × quantas pessoas do recorte estão no rateio. O recorte segue o filtro: Todas = meu conjunto; Minhas = só o usuário; Quem você paga = só os outros, com o título **Parte de quem você paga**. O cliente não divide `value`.
- **R15.** "Valor total" é o valor da despesa **neste ciclo** (numa parcelada, o da parcela), como a coluna atual.
- **R16.** Mostra "—" quando ninguém do recorte está no rateio, ou quando o ciclo selado antigo não tem `participantDetails`.
- **R17.** O status continua sendo o da despesa (o credor quitou), não o do reembolso.
- **R18.** Abaixo de `sm`, o cartão da despesa mostra "Valor total" e "Minha parte" em linhas próprias, e a faixa do resumo vira duas colunas por duas linhas, sem rolagem horizontal em 375 px.

### 3.4 Correção de texto incluída

- **R19.** O card atual diz "Inclui quem paga por você" e "Paga por você" para pessoas **por quem o usuário paga** (`MyPayableCard.tsx`; `buildPersonalScope` monta o conjunto a partir de quem indicou o usuário). O texto está invertido. Passa a "Inclui quem você paga" e "Você paga por essa pessoa".

## 4. O que muda em decisões anteriores

- A feature da visão pessoal fixou que os três totais não mudavam em nenhuma visão. Aqui, na Minha visão, "pago" e "a pagar" passam a ser os do usuário; o total de despesas continua o do grupo.

## 5. Restrições

- Só `frontend/`. A API não muda; os dados já vêm de `summary` e de `GET /members`.
- O Relatório de Fechamento continua usando `CycleTotalsCards` e `SettlementList` como hoje.
- Recorte é apresentação, não sigilo: a Visão do grupo segue mostrando tudo.
- A branch `feature/20261223-correcoes-auth-e-despesas` altera `ExpenseManager.test.tsx` (e pode alterar a tela); a implementação parte da `dev` depois que ela for integrada.

## 6. Limitações conhecidas

- "Meu pago" soma o valor **atual** de cada acerto confirmado. O resumo não o compara com o valor do comprovante: se uma despesa nova aumentar um acerto já confirmado, o "pago" cresce junto. É o mesmo comportamento da lista de acertos hoje.
- "Pago" e "a pagar" significam coisas diferentes nas duas visões: acertos entre membros na Minha visão, despesas quitadas pelo credor na do grupo.
- "Minha parte" não soma o "Meu a pagar": os acertos são compensados.
- "Minha parte" é a parte bruta do rateio; não desconta adiantamento aceito.
- `valuePerPerson` é arredondado; pode haver diferença de R$ 0,01 (BL-199).
- Ciclo passado usa o vínculo "quem paga por quem" de hoje.

## 7. Decisões minhas, para você conferir

| # | Decisão | Alternativa |
|---|---|---|
| C1 | Os percentuais "N% do total" saem do card (as imagens não os têm) | Manter na Visão do grupo |
| C2 | A faixa não tem legendas; a explicação "acertos pendentes" e "acertos confirmados" aparece ao abrir a composição | Legendas sempre visíveis |
| C5 | O seletor de visão continua visível com o card recolhido, porque muda a tabela | Recolher o seletor junto |
| C3 | O cabeçalho da coluna muda com o filtro (R14) | Manter "Minha parte" sempre |
| C4 | O filtro se chama "Responsabilidade" e a terceira opção, "Quem você paga" | Outros nomes |

## 8. Pontos que estavam abertos (decididos em 2026-12-23)

- **"Ver na lista"** deixa de filtrar por Pendentes. "Pendente" na lista é a despesa que o credor ainda não quitou, e o "a pagar" nasce de despesas quitadas ou não: a lista podia vir vazia com valor a pagar.
- **Filtros em listas suspensas** valem em Despesas e em Pagamentos, que usam a mesma barra.

## 9. Fica com quem implementar

Divisão em componentes, o que reaproveitar de `SummarySidePanel` e `MyPayableCard`, cores da barra dentro do tema de Despesas e a forma dos testes.

## 10. Critérios de aceite

- **CA-1.** Na Minha visão, um usuário com R$ 210 a pagar, que paga por duas pessoas com R$ 90 e R$ 50, vê R$ 350 e três linhas que somam R$ 350.
- **CA-2.** Confirmado e aceito um acerto de R$ 90, o "a pagar" cai R$ 90 e o "pago" sobe R$ 90. Aguardando aceite ou recusado, continua em "a pagar".
- **CA-3.** Na Visão do grupo, os três valores são os de hoje.
- **CA-4.** Numa despesa de R$ 600 dividida por 4, só com o usuário no rateio, "Minha parte" mostra R$ 150; com mais uma pessoa que ele paga, R$ 300 em "Todas" e R$ 150 em "Minhas".
- **CA-5.** Sem ninguém que o usuário pague, o filtro "Responsabilidade" não aparece.
- **CA-6.** Filtrar não altera o card.
- **CA-7.** Em 375 px não há rolagem horizontal, e seletor, composição e saldo funcionam por teclado.
- **CA-8.** O Relatório de Fechamento não muda. Em Pagamentos muda só a apresentação dos filtros; o resultado de cada filtro é o mesmo.
- **CA-9.** "Ver na lista" mostra as despesas do meu conjunto, quitadas e não quitadas.
