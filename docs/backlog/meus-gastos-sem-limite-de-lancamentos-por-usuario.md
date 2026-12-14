# Meus gastos sem limite de lançamentos por usuário

ID: 185
Origem: revisão de segurança (`security-reviewer`) da TASK-815 da feature `docs/feature/concluidas/202612/20261213-meus-gastos-tipo-de-despesa/` (achado 4, informativo); `backend/app/Http/Controllers/PersonalExpenseController.php` (`store`) e `backend/app/Services/PersonalSpendingService.php` (`personalOccurrences`).
Criado em: 2026-12-14
Prioridade: BAIXA
Status: Aberto

## Descrição
Nada limita quantos lançamentos individuais um usuário pode criar; só o `throttle:spending` freia o ritmo da criação. Desde a feature do item 183, cada leitura de `/me/spending` consulta e expande em memória todas as Fixas e Parceladas que alcançam o mês pedido (até 120 parcelas por lançamento), então o custo da leitura cresce com o número de lançamentos do usuário. Um usuário autenticado pode, devagar, acumular milhares de lançamentos e deixar a própria listagem lenta. O efeito fica na conta dele: a consulta filtra por `user_id` e não há dado nem lentidão que atinja outro usuário.

## Por que importa
Hoje é teórico: ninguém chega perto. O item existe para decidir com calma se um teto (como o `limite-grupos-fonte-unica` faz para grupos) vale a pena, antes de o orçamento de queries e de memória do `PersonalSpendingQueryBudgetTest` ser desafiado por uso real.

## Decisões em aberto
A fechar no specify, se o item for promovido.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Pôr um teto | A) teto por usuário de lançamentos ativos (Fixas e Parceladas em aberto contam; À Vista antigo não pesa na leitura)<br>B) não fazer e só monitorar o tempo de `/me/spending` | **B** até haver sinal real | Um teto mal escolhido bloqueia quem usa de verdade; o `throttle` e o filtro por `user_id` já contêm o risco. |
| D2 | Se A: onde fica o valor | A) constante única no backend, como a regra de limite de grupos<br>B) configurável por ambiente | **A** | Segue o padrão do `20260922-limite-grupos-fonte-unica`. |

## Riscos a vigiar
- Medir antes: tempo e nº de queries de `/me/spending` com, por exemplo, 500 e 5.000 lançamentos Fixas e Parceladas, para ver se há problema de fato.
- Contar só o que pesa na leitura (Fixas sem fim e Parceladas ainda dentro do prazo); contar tudo penalizaria quem só tem histórico à vista.
- Mensagem de recusa em português e igual à dos outros limites do produto.

Tipo sugerido: backend
