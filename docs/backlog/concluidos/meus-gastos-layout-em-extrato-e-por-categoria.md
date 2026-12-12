# Meus gastos: lista compacta por dia e visão alternativa por categoria

ID: 172
Origem: conversa de 2026-12-11 sobre a tela "Gastos do mês" (item 170): os cards ocupam muito espaço e ficam ruins com muitas despesas; dois layouts foram apresentados e o usuário escolheu o A como padrão, com a opção de alternar para o B.
Criado em: 2026-12-11
Prioridade: MEDIA
Status: Concluído (feature 20261211-meus-gastos-extrato-e-por-categoria)

## Descrição
Hoje cada gasto é um card com borda de cerca de 110px, e quase todo card de cota de grupo carrega um seletor de categoria de 180px. Com até 50 itens por página (`DEFAULT_PER_PAGE`), a tela vira uma rolagem longa e repetitiva, sem agrupamento por data, e o topo (total em card, chips de categoria, dois selects de filtro) não mostra proporção.

Este item refaz a apresentação de `/app/meus-gastos` em dois modos, sem mudar o que a API calcula:

- **Por dia (A, padrão):** extrato compacto agrupado por dia.
- **Por categoria (B):** seções recolhíveis por categoria, com triagem do que está sem categoria.

## Regras já adotadas (aprovadas em 2026-12-11)
- **Alternar:** controle "Por dia | Por categoria" no topo, guardado na URL como `?visao=categoria`; sem o parâmetro, abre em "Por dia".
- **Topo, nos dois modos:** total do mês, barra empilhada por categoria (a partir do `by_category`, que soma o mês inteiro) e filtros em chips; o filtro ativo vira um chip removível. Substitui o card de total e os dois selects.
- **A, por dia:** linhas compactas (cerca de 52px) com ícone colorido da categoria à esquerda, descrição e origem, e valor à direita; subtotal por dia. Quem está sem categoria mostra um círculo tracejado "?". Tocar no ícone abre a escolha de categoria (cota de grupo) ou a edição (lançamento privado). O seletor deixa de existir em cada linha.
- **Subtotal do dia só em dia completo:** a página corta em 50 itens e o último dia pode vir partido; esse dia só mostra o subtotal depois de carregado por inteiro, para nunca exibir número parcial.
- **B, por categoria:** seções em ordem de valor, cada uma com subtotal e barra de proporção (do `by_category`); só a maior abre sozinha. Abrir uma seção busca os itens dela com o filtro `categoria` que já existe.
- **Triagem:** o aviso "N gastos sem categoria" aplica o filtro `none`; não é um assistente novo.
- **Texto:** "Sem categoria" vira **"Categoria não informada"** (tela, filtro, resumo por categoria e `category_label`/`by_category` da API). A chave interna `none` e o formato da API ficam como estão. **Esta troca sai do item 171 e fica aqui.**
- **Desktop:** a mesma coluna única, com largura máxima de cerca de 720px, centralizada. Sem barra lateral nem tabela.
- **Ordem entre itens:** este item vem **antes** do 171. O 171 depois acrescenta a categoria sugerida (e o "Voltar à sugerida") na linha e no seletor novos.

## Decisões em aberto
A fechar no specify, se o item for promovido.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Lembrar a última visão escolhida | A) só pela URL<br>B) lembrar no navegador (`localStorage`) | **A** | O estado da tela já vive na URL; lembrar abriria um segundo lugar de verdade e surpreenderia quem abre um link. |
| D2 | Seção "Categoria não informada" no modo B | A) começa aberta<br>B) começa fechada como as outras, com o aviso da triagem acima | **B** | O aviso já chama a atenção para ela; abrir sozinha empurra a categoria mais cara para baixo. |
| D3 | Itens de uma seção do B | A) buscar ao abrir, com o filtro `categoria` e paginação própria<br>B) carregar tudo do mês de uma vez | **A** | O mês pode ter centenas de itens; B estouraria o limite de 100 por página (`MAX_PER_PAGE`). |
| D4 | Cor e ícone por categoria | A) definidos no front, uma tabela fixa<br>B) vir da API junto de `categories` | **A** | São só apresentação; evita mexer no contrato por algo visual. |

## Por que importa
Quem tem muitos gastos no mês precisa achar um lançamento e ver o total por categoria sem rolar por dezenas de cards. A categoria é a parte que mais falta preencher hoje, e a triagem ajuda nisso.

## Riscos a vigiar
- **Acessibilidade:** a categoria não pode depender só da cor; o ícone e o texto continuam, e o círculo "?" precisa de nome acessível ("Definir categoria de …"). Nos testes existentes o seletor da linha é encontrado por `aria-label`: esses testes mudam.
- **Totais coerentes:** a barra do topo, as seções do B e o `total` precisam bater com o `by_category` do servidor, e o subtotal do dia só pode somar o que está carregado quando o dia está completo.
- **Texto no backend:** `SpendingCategory::label(null)` e os testes que citam "Sem categoria" (`SpendingCategoryTest`, `SpendingControllerTest`, `ExpenseClassificationControllerTest` e comentários) mudam junto; são 11 ocorrências em 6 arquivos de teste do backend e 19 em 7 do frontend (contagem de 2026-12-11).
- **Analytics:** o `MySpending.analytics.test.tsx` garante que a tela não envia dado financeiro; o novo controle de visão e a nova URL (`?visao=`) precisam continuar fora do `page_path`.

## Fora deste item
- Mudança no cálculo ou no contrato de `GET /api/me/spending` (além do texto do rótulo).
- Categoria personalizada, categoria sugerida da despesa (item 171) e relatório por categoria no grupo.
- Tabela ou barra lateral para telas largas.

Tipo sugerido: frontend + backend (só o texto do rótulo; sem migration)

## Resolução
Concluído em: 2026-12-11
Feature: docs/feature/20261211-meus-gastos-extrato-e-por-categoria/   (ao mergear o PR em `dev` ela migra para `docs/feature/concluidas/202612/` — `ADR-009`)
Tasks: TASK-728 a TASK-746
PRs: PR único contra `dev`, a abrir (link entra aqui depois que existir)

Decisões D1 a D4 desta lista ficaram como recomendado (D1 só pela URL, D2 seção "Categoria não informada" fechada, D3 itens buscados ao abrir, D4 tabela fixa no front); o `specify.md` ainda fechou D5 (aviso de triagem em valor, não em quantidade) e D6 (traço no subtotal do dia incompleto). O item 171 continua aberto e agora depende só da linha e do seletor novos.
