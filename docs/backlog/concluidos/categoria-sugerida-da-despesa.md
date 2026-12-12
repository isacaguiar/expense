# Categoria sugerida da despesa, informada no cadastro

ID: 171
Origem: conversa de 2026-12-11 depois de "Meus gastos" (item 170, v1.13.0): o usuário gostou da categorização e pediu para melhorar e ampliar; escolheu a opção B (categoria sugerida da despesa) e aprovou o desenho abaixo.
Criado em: 2026-12-11
Prioridade: MEDIA
Status: Concluído (TASK-766 a 780, PR #345)

## Descrição
Hoje a categoria de uma despesa de grupo é **privada e por pessoa** (`ex_expense_classifications`, uma linha por usuário e despesa) e só se define depois, na tela Meus gastos. O formulário de despesa do grupo (`ExpenseForm.tsx`) não tem categoria, então quase ninguém classifica o que acabou de lançar.

Este item acrescenta um campo **opcional** de categoria no cadastro e na edição da despesa do grupo. Esse valor é a **categoria sugerida da despesa**: todos os participantes começam com ela em Meus gastos e cada um pode trocar só a sua visão.

## Regras já adotadas (aprovadas em 2026-12-11)
- **Banco, aditivo:** coluna nova `ex_expenses.suggested_category` (nula nas despesas antigas). `ex_expense_classifications.category` passa a aceitar vazio: linha com vazio significa "deixei em branco de propósito".
- **Cadastro e edição:** campo opcional com as mesmas 6 categorias fixas (`SpendingCategory`: Alimentação, Moradia, Transporte, Saúde, Lazer, Outros), validado pela mesma lista. Muda a sugerida quem já pode editar a despesa, sem permissão nova.
- **Precedência em Meus gastos**, para cada pessoa: a escolha dela (inclusive em branco) → a sugerida da despesa → "Categoria não informada". A escolha de outra pessoa nunca aparece.
- **Seletor:** as 6 categorias; "Categoria não informada" (grava o vazio e vence a sugerida); e, só quando existe sugerida, "Voltar à sugerida" (apaga a linha da pessoa).
- **Se a sugerida mudar depois,** quem nunca escolheu passa a ver a nova; quem já escolheu não muda.
- **Texto:** a troca de "Sem categoria" para "Categoria não informada" **saiu deste item e é feita no item 172** (layout de Meus gastos). Aqui o rótulo já é o novo.
- **Ordem:** este item vem **depois do 172**: a categoria sugerida entra na linha compacta e no seletor novos, sem refazer o que o 172 entrega.
- **Lançamento privado** (`ex_personal_expenses`) não muda: já tem categoria própria.

## Decisões em aberto
A fechar no specify, se o item for promovido.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Mudar a sugerida de despesa em ciclo já fechado | A) permitir; vale também nos meses selados<br>B) permitir, mas os meses selados guardam a categoria do momento<br>C) bloquear a edição da sugerida em ciclo fechado | **A** | A categoria é só uma visão pessoal e não altera valor nem saldo; o snapshot do ciclo selado cobre os valores, não o rótulo. Confirmar no specify se o snapshot guarda a categoria. |
| D2 | Despesas que já existem | A) ficam sem sugerida<br>B) copiar a categoria do criador, se ele já classificou | **A** | B mistura uma escolha privada com um dado compartilhado, sem o criador ter concordado. |
| D3 | Avisar os participantes quando a sugerida mudar | A) não avisar<br>B) notificação na plataforma | **A** | É só um padrão de visão; um aviso por mudança vira ruído. |
| D4 | Mostrar a sugerida na lista da despesa dentro do grupo | A) não, só no Meus gastos<br>B) selo discreto na linha | **A** | Mantém o escopo; a pergunta ficou sem resposta dele em 2026-12-11 e a regra foi "só o que está acima". |

## Por que importa
Classificar na hora do cadastro é o único momento em que a pessoa sabe o que comprou. Os outros participantes passam a receber a despesa já classificada, e o Meus gastos fica útil sem trabalho extra.

## Riscos a vigiar
- A regra de precedência precisa dar o **mesmo resultado** na lista, no total por categoria (`by_category`) e no filtro, sem uma consulta a mais por despesa (há teste de orçamento de consultas em `PersonalSpendingQueryBudgetTest`).
- A linha e o seletor de categoria de Meus gastos são refeitos pelo item 172; conferir o estado real da tela antes do specify deste item.
- Tornar `category` anulável em uma tabela já em produção é uma migration de alteração (aditiva em efeito, mas não é só `create`): conferir o comportamento no MySQL do ambiente.

## Fora deste item
- Categoria personalizada (lista editável).
- Relatório ou filtro por categoria dentro do grupo.
- Qualquer mudança no lançamento privado.

Tipo sugerido: backend + frontend (migration aditiva, sem mudança de contrato existente)

## Resolução
Concluído em: 2026-12-12
Feature: docs/feature/concluidas/202612/20261211-categoria-sugerida-da-despesa/   (a pasta migra para lá quando o PR mergeia em `dev`, ADR-009)
Tasks: TASK-766 a TASK-780
PRs: https://github.com/isacaguiar/expense/pull/345
