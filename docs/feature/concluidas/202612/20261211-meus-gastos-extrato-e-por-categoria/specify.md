# Specify — Meus gastos: extrato por dia e visão por categoria

> Refazer a apresentação de `/app/meus-gastos` em dois modos, "Por dia" (padrão) e "Por categoria", com topo mais enxuto e rótulo "Categoria não informada". Origem: [backlog 172](../../../../backlog/concluidos/meus-gastos-layout-em-extrato-e-por-categoria.md), nascido de uma conversa de 2026-12-11 sobre a tela entregue pelo item 170 (v1.13.0). O que a API calcula não muda.

Versão: 1.0 · Criado em: 20261211 · Status: aprovado

---

## 1. Problema

Em "Gastos do mês" cada gasto é um card com borda, cerca de 110px de altura, e quase todo card de cota de grupo carrega um seletor de categoria de 180px (`SpendingRow`, `frontend/src/pages/MySpending.tsx:60-106`). A página traz até 50 itens (`PersonalSpendingService::DEFAULT_PER_PAGE`), então com muitos gastos a tela vira uma rolagem longa e repetitiva. Não há agrupamento por data nem subtotal, e o topo (um card de total, chips de categoria sem proporção e dois selects de filtro, `MySpending.tsx:238-318`) ocupa espaço sem mostrar o que importa.

A categoria é a informação que mais falta preencher hoje e a tela não ajuda: ela aparece como um campo igual em todas as linhas, inclusive nas já classificadas, e "Sem categoria" não indica que falta uma ação.

O usuário viu dois layouts desenhados (A, extrato por dia; B, por categoria com triagem) e escolheu o A como padrão, com a opção de alternar para o B.

## 2. Requisitos

### 2.1 Alternar entre as duas visões

- Um controle "Por dia | Por categoria" fica no topo da tela e vale para os dois modos.
- A escolha vive na URL como `?visao=categoria`; sem o parâmetro (ou com valor inválido) abre em "Por dia". Mês, origem e categoria já vivem na URL e continuam convivendo com `visao`.
- Trocar de visão mantém o mês e os filtros. Trocar o mês mantém a visão.
- A visão não é lembrada fora da URL (decisão D1).

### 2.2 Topo, nos dois modos

- Mostra o mês (navegação atual por setas, sem mudança), o **total do mês** e uma **barra empilhada por categoria**, um segmento por item de `by_category`, na ordem que a API manda e com a largura proporcional ao valor. O total e a barra cobrem o mês inteiro com os filtros ativos, não só a página carregada, como hoje.
- Os filtros de origem e categoria deixam de ser dois selects soltos e viram **chips** que abrem a escolha. O filtro ativo aparece como chip removível, e "Limpar filtros" continua existindo. A frase "Filtro ativo: os valores abaixo contam só o que passa nele." permanece.
- O botão **Adicionar despesa** continua sempre à vista.
- Substitui o card "Total do mês" e a linha de chips "Totais por categoria" atuais (`MySpending.tsx:238-318`). O `data-testid="spending-total"` e a leitura do total por leitor de tela são preservados.

### 2.3 Visão "Por dia" (A)

- Lista compacta, de cerca de 52px por linha, **agrupada por dia**, do mais novo para o mais velho (a ordem que a API já entrega: data decrescente, `PersonalSpendingService.php:234`). O cabeçalho de cada dia mostra a data e o **subtotal do dia**.
- Cada linha mostra: um ícone colorido da categoria à esquerda, a descrição, a origem (Pessoal ou o nome do grupo) e a parcela quando houver ("parcela 2/3"), e o valor à direita. Sem card com borda por item.
- **Sem categoria:** o item mostra um círculo tracejado com "?" no lugar do ícone, e o texto "Categoria não informada" na linha.
- **Tocar no ícone** (ou no círculo "?"): numa cota de grupo abre a escolha de categoria (as 6 categorias e "Categoria não informada"), que grava pelo mesmo `PUT /api/me/spending/classifications/{expenseId}`; num lançamento privado abre o diálogo de edição que já existe. O seletor deixa de existir em cada linha.
- **Subtotal do dia só em dia completo.** A lista chega em páginas de 50 e a página pode cortar um dia ao meio. Um dia está completo quando já existe, depois dele na lista, um item de data mais antiga, ou quando não há mais páginas (`hasMore` falso). Um dia incompleto mostra um traço no lugar do subtotal e passa a mostrar o valor quando a próxima página chega. Nunca se exibe um subtotal parcial.
- "Carregar mais" continua, com o mesmo comportamento (sem repetir item).

### 2.4 Visão "Por categoria" (B)

- Seções em **ordem de valor decrescente**, uma por item de `by_category`, mais a seção "Categoria não informada" quando existe. Cada seção mostra o ícone da categoria, o nome, o subtotal e uma **barra de proporção** em relação ao total do mês; os valores vêm de `by_category`, que cobre o mês inteiro.
- Só a seção de maior valor começa aberta. A "Categoria não informada" começa fechada, como as demais (decisão D2).
- **Abrir uma seção busca os itens dela** com o filtro de categoria que a API já tem, com paginação própria ("Carregar mais" dentro da seção) e respeitando a origem escolhida (decisão D3). Fechar e abrir de novo não precisa refazer a busca na mesma sessão da tela.
- Dentro da seção, as linhas são as mesmas da visão "Por dia" (ícone, descrição, origem, parcela, valor), sem o agrupamento por dia; como a seção não agrupa por data, cada linha mostra também a data curta.
- Com um filtro de categoria ativo, só aparece a seção correspondente.
- **Aviso de triagem:** quando `by_category` tem total em "Categoria não informada" maior que zero, um aviso no topo diz "R$ X sem categoria" e traz a ação **Classificar**, que aplica o filtro `none` (a seção passa a ser a única, já aberta). Não é um assistente novo. O aviso mostra **valor**, não quantidade: `by_category` não traz contagem de itens e a API não muda nesta feature.

### 2.5 Rótulo "Categoria não informada"

- "Sem categoria" vira **"Categoria não informada"** em todo lugar que o usuário lê: o seletor de categoria do item e do diálogo de lançamento privado, o filtro, o resumo por categoria e a lista.
- O rótulo sai da API (`SpendingCategory::label()`, `backend/app/Support/SpendingCategory.php:69`, usado em `category_label` e no rótulo de `none` em `by_category`), então a troca é feita **na origem**, no backend, em uma linha, e acompanhada nos textos fixos do frontend (`MySpending.tsx` e `SpendingExpenseDialog.tsx`). A chave interna `none`, os campos e o formato da resposta **não mudam**: o app Flutter e qualquer cliente continuam lendo o mesmo contrato.
- Os testes e fixtures que citam o texto antigo (11 ocorrências em 6 arquivos de teste do backend e 19 em 7 do frontend, contagem de 2026-12-11) são ajustados junto.

### 2.6 Cor e ícone por categoria

- Cada categoria tem um ícone e uma cor fixos, definidos no frontend (tabela única; decisão D4), e "Categoria não informada" tem o visual neutro tracejado. A categoria **nunca depende só da cor**: o ícone e o nome estão sempre presentes (leitor de tela lê o nome da categoria).
- As cores respeitam o tema claro e escuro da aplicação e mantêm contraste legível.

### 2.7 Tamanho de tela

- A tela usa **uma coluna**, com largura máxima de cerca de 720px, centralizada, no desktop; no celular ocupa a largura toda. Não há barra lateral nem tabela.
- A lista em "Por dia" mostra no celular o ícone, a descrição e o valor sem quebrar a linha, com o texto da descrição truncado com reticências.

### 2.8 O que não pode piorar

- **Totais coerentes:** o total do topo, a barra, os subtotais das seções e o `total` da resposta são os mesmos números que a API devolve hoje; a tela não recalcula valor a partir da lista, exceto o subtotal do dia (2.3), que só soma o que está carregado quando o dia está completo.
- **Privacidade e analytics:** a feature não cria evento de analytics. `?visao=` e a abertura de seções não entram no `page_path` nem no `dataLayer` (o teste `MySpending.analytics.test.tsx` continua valendo e ganha o caso da nova visão).
- **Acessibilidade:** o círculo "?" e o ícone clicável têm nome acessível ("Definir categoria de {descrição}", "Alterar categoria de {descrição}"); as seções do modo B são botões com `aria-expanded`; o controle de visão é um grupo de botões com estado marcado. Navegação por teclado completa.
- **Desempenho:** o modo A não faz consulta nova (usa a mesma `GET /api/me/spending`). O modo B faz uma consulta por seção aberta, com o mesmo teto de 1 a 100 itens por página; nenhuma consulta nova é feita para as seções fechadas.

## 2.9 Critérios de aceite

| ID | Cenário | Resultado esperado |
|---|---|---|
| CA-01 | Abrir `/app/meus-gastos` sem parâmetro | Visão "Por dia"; o controle mostra "Por dia" marcado; sem `visao` na URL. |
| CA-02 | Alternar para "Por categoria" | A URL ganha `?visao=categoria`, mês e filtros ficam; recarregar mantém a visão; `?visao=qualquer` abre "Por dia". |
| CA-03 | Mês com gastos em 3 dias, 2 grupos e 1 lançamento privado | Itens agrupados por dia, do mais novo ao mais velho, com o subtotal de cada dia e o total do topo igual ao `total` da API. |
| CA-04 | Primeira página termina no meio de um dia e há mais páginas | O último dia mostra um traço no lugar do subtotal; ao carregar a página seguinte, o subtotal aparece com o valor completo. |
| CA-05 | Item de grupo sem categoria | Círculo tracejado com "?" e o texto "Categoria não informada"; tocar no círculo abre a escolha e, ao escolher, o item muda de categoria e o mês é recarregado do servidor. |
| CA-06 | Lançamento privado: tocar no ícone | Abre o diálogo de edição existente, com os mesmos campos e a mesma exclusão. |
| CA-07 | Visão "Por categoria" com 4 categorias | Seções em ordem de valor decrescente com subtotal e barra; só a maior aberta; abrir outra busca só os itens dela; "Carregar mais" dentro da seção funciona e não repete item. |
| CA-08 | Há valor em "Categoria não informada" | O aviso "R$ X sem categoria" aparece; **Classificar** aplica o filtro `none`; a lista passa a ter só essa seção, já aberta. |
| CA-09 | Filtro de origem "Viagem" ativo na visão "Por categoria" | As seções e os itens contam só a Viagem; o total e a barra do topo também. |
| CA-10 | Criar um lançamento com filtro ativo | Continua limpando os filtros de origem e categoria (feature 170), em qualquer visão. |
| CA-11 | Texto | Não resta "Sem categoria" na tela nem em `category_label`/`by_category`; `none` continua sendo a chave. |
| CA-12 | Leitor de tela | Cada ícone clicável tem nome acessível; o círculo "?" também; as seções têm `aria-expanded`; nenhuma informação depende só da cor. |
| CA-13 | Analytics | O `dataLayer` não contém `visao`, descrições, valores nem filtros; só o `page_view` de `/app/meus-gastos` sem query. |
| CA-14 | Mês sem gastos | Estado vazio como hoje, nas duas visões ("Você ainda não tem gastos neste mês." ou a mensagem de filtro). |
| CA-15 | Celular (375px) | Uma coluna sem rolagem horizontal; descrição truncada; botão "Adicionar" à vista. |

## 3. Fora de escopo desta feature

- Mudança no cálculo ou no formato de `GET /api/me/spending`, além do texto do rótulo (2.5). Não há contagem de itens por categoria.
- A categoria **sugerida da despesa** e o "Voltar à sugerida" (item 171, que vem depois e se apoia nesta tela).
- Categoria personalizada, relatório por categoria dentro do grupo, tabela ou barra lateral para telas largas.
- Mudar o diálogo de criar e editar lançamento privado, além do texto do rótulo.
- Lembrar a visão fora da URL.

## 4. Decisões já tomadas e a fechar

As quatro decisões do backlog 172 entram como regra, com a recomendação dele; peça ajuste se alguma não servir.

| # | Decisão | Adotada | Onde |
|---|---|---|---|
| D1 | Lembrar a última visão | Só pela URL, sem `localStorage` | 2.1 |
| D2 | Seção "Categoria não informada" no modo B | Começa fechada; o aviso de triagem chama a atenção | 2.4 |
| D3 | Itens de uma seção do B | Buscados ao abrir, com o filtro de categoria e paginação própria | 2.4 |
| D4 | Cor e ícone por categoria | Tabela fixa no frontend | 2.6 |

Duas decisões novas, minhas, para você conferir:

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D5 | Triagem mostra valor ou quantidade | A) valor ("R$ X sem categoria")<br>B) quantidade ("N gastos"), o que exigiria contar na API | **A** | A API não traz contagem; B muda o contrato por um detalhe do aviso. O mock mostrava "3 gastos" e muda para valor. |
| D6 | Subtotal de um dia ainda incompleto | A) traço até completar<br>B) valor parcial com aviso | **A** | Número parcial parece certo e engana; o traço é honesto e some quando a página seguinte chega. |
