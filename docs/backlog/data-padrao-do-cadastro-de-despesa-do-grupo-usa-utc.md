# Cadastro de despesa do grupo: a data padrão vem do relógio em UTC e abre com a data de amanhã à noite

ID: 198
Origem: feature 20261215-web-usa-rateio-do-backend (TASK-869, validação local de 2026-12-17): `frontend/src/pages/ExpenseForm.tsx:46`
Criado em: 2026-12-18
Prioridade: MEDIA
Status: Promovido para TASK-932

## Descrição
`ExpenseForm.tsx:46` inicia a data com `new Date().toISOString().slice(0, 10)`, que é a data em **UTC**. No fuso de Brasília (UTC−3) isso dá a data de amanhã entre 21h e 23h59. Visto na validação local, perto das 22h de 17/12: o formulário do grupo abriu com `2026-12-18`, e o diálogo de Meus gastos, que usa a data local (`today()` em `SpendingExpenseDialog.tsx:44-46`), abriu com `2026-12-17`. É o único uso de `toISOString().slice(0, 10)` fora de testes no `frontend/src`.

A pessoa vê o campo preenchido e pode corrigir, mas quem só confirma cadastra a despesa com a data de amanhã. Na noite do último dia do mês a data cai no mês seguinte, e a despesa entra em outra competência. Inferido, não reproduzido: se o cadastro levar foto do comprovante (pagamento no cadastro) e essa data cair num ciclo que ainda não começou, o servidor recusa com 422 "Não é possível registrar o pagamento de uma competência que ainda não começou" (`ExpenseController.php:713-718`, `isFuture`).

Correção provável: mover o `today()` local do diálogo de Meus gastos para `frontend/src/utils/dates.ts` (exportado) e usá-lo nos dois formulários. O teste precisa fixar o fuso (`TZ=America/Sao_Paulo` no setup do Vitest) e o relógio (por volta das 22h locais): o runner do GitHub Actions roda em UTC por padrão, onde as duas datas coincidem e um teste sem isso passaria mesmo com o defeito.

É da mesma família do item 013 (concluído: `concluidos/expense-manager-data-exibida-com-um-dia-a-menos.md`, `new Date('YYYY-MM-DD')` lido como UTC e exibido com um dia a menos) e do 109 (cópias de formatadores de data); aqui o erro é na data inicial, não na exibição.

## Por que importa
Acontece toda noite entre 21h e 24h, justamente quando muita gente lança as despesas do dia. O dano de um dia é pequeno, mas no último dia do mês a despesa muda de competência sem a pessoa perceber, e com comprovante o cadastro pode ser recusado sem que o motivo seja óbvio. A correção é de uma linha mais um teste.

Tipo sugerido: frontend
