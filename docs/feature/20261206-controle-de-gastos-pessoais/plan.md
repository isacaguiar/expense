# Plan — Meus gastos

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.1 · Criado em: 20261206 · Status: em revisão

v1.1: D7 ajustada (serviço de remoção pronto, escolha do usuário); §3.4, §5 e a ordem de execução acompanham.

Referências lidas para este plan (código real, não suposição): `CycleSummaryService::entries()` (regra de data de cada ocorrência), `compute()` (rateio: `valuePerPerson = round(valor ÷ participantes, 2)`), `viewAt()` (ciclo selado lido do snapshot), `PersonalOverviewService` (padrão de leitura pessoal, `participantIds()` que falha fechado em snapshot antigo), `GroupController::destroy` e `GroupMemberController::destroy` (saída e exclusão de grupo), `OverviewController` e o limitador `overview` do `RouteServiceProvider`, `routes/api.php`, `simpleNavItems.ts` e as rotas de `App.tsx`.

---

## 0. Decisões que este plan toma (para você confirmar na aprovação)

| ID | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Como obter as cotas do mês | A) um serviço novo, em consulta única para todos os grupos, com teste de paridade contra `CycleSummaryService::entries()`<br>B) chamar `entries()` por grupo e mês | **A** | `entries()` é por grupo e carrega as despesas de todos os participantes. Com N grupos o custo cresce com N (hoje o Painel precisa de teto de 50 grupos). A consulta única fixa o número de queries. O preço é repetir a regra de data das ocorrências; o teste de paridade (CA-03, CA-04) trava qualquer divergência futura. Não altero `CycleSummaryService`, então o Painel e os acertos não correm risco. |
| D2 | Teto de grupos | A) sem teto<br>B) teto de 50 como no Painel | **A** | Um teto cortaria cotas e o total do mês ficaria errado em silêncio. Em vez do teto, a TASK de medição fixa o orçamento: número de queries independente de N e tempo medido com 50 grupos e 12 meses. |
| D3 | Meses aceitos | A) de 2020-01 até o mês atual<br>B) também meses futuros | **A** | O specify fala em meses anteriores. Fica limitado também o que a API aceita (422 fora da faixa), contra consultas arbitrárias. A data de um lançamento privado vale na mesma faixa (até o último dia do mês atual), para o lançamento nunca sumir da própria tela. |
| D4 | Categorias | A) lista fixa em código (`SpendingCategory`), `null` = Sem categoria<br>B) tabela de categorias | **A** | O specify exclui categoria personalizada. A lista fixa é validada com `Rule::in`; virar tabela quando houver categoria própria é aditivo. |
| D5 | Onde mora a classificação de despesa compartilhada | A) tabela própria `ex_expense_classifications` (usuário × despesa)<br>B) coluna na tabela `ex_expenses_payers` | **A** | A tabela de participantes é compartilhada; guardar uma escolha privada nela mistura dado privado com dado do grupo (CA-07, CA-08). A tabela própria tem `unique(user_id, expense_id)` e cascata na despesa e no usuário. |
| D6 | Paginação | A) `page`/`per_page` sobre a lista já consolidada em memória (padrão 50, máximo 100)<br>B) cursor no banco | **A** | O total e os subtotais precisam de todos os itens do mês e dos filtros de qualquer jeito (specify §2.1). A consolidação já passa por todos; paginar só a lista evita mandar o mês inteiro ao navegador. O mês de uma pessoa é limitado (poucas centenas de itens). |
| D7 | Exclusão de conta | A) cascata no banco **e** um serviço `PersonalSpendingPurger` pronto e testado, que o item 072 só precisa chamar<br>B) só a cascata e uma nota no 072<br>C) esperar o 072 para entregar | **A** (escolhida) | O item 072 não existe no código hoje (`exclusao-de-conta.md` está aberto), então o fluxo não pode ser integrado agora. O serviço torna a integração um fato verificável: apaga, de um usuário, os lançamentos pessoais e as classificações, e um teste prova que mais nada é tocado. A cascata fica como rede de segurança. O 072 recebe a exigência de chamar o serviço. O `specify.md` §2.3 passa a v1.1 dizendo isso. |
| D8 | Link no menu | A) só no menu fora de grupo<br>B) também no menu de grupo (como o Painel) | **B** | A visão é fora de grupo, mas quem está dentro de um grupo hoje chega ao Painel pelo menu de grupo; sem o link lá, "Meus gastos" ficaria escondido de quem mais o usa. A página continua no layout sem grupo. |

## 1. Consulta mensal (specify §2.1)

### 1.1 Contrato da API (aditivo, Constitution §4.1)

- `GET /api/me/spending?month=YYYY-MM[&origin=personal|group:{id}][&category=none|<chave>][&page=1][&per_page=50]`, dentro do grupo `jwt.auth`, com limitador próprio `spending` (por usuário, 30/min, mesmo molde e mesmo limite do `overview`).
- Resposta: `{ month, categories: [{key, label}], total, by_category: [{category, total}], items: [...], page, per_page, total_items, origins: [{type, group_id?, name}] }`.
  - `total` e `by_category` são calculados sobre **todos** os itens que passam pelos filtros, não só os da página. `by_category` não fecha com a lista da página, e sim com `total`: a soma dos subtotais é igual ao total (CA-01).
  - `origins` traz as origens existentes no mês (para montar o filtro sem outra chamada): Pessoal e os grupos com cota naquele mês.
  - Item: `{ key, kind: 'shared'|'personal', expense_id? , personal_id?, description, date, amount, category, origin: {type, group_id?, name}, installment?: {number, total} }`. `key` é estável: `s:{expense_id}:{data}` para cota de grupo (despesa × ocorrência) e `p:{id}` para lançamento pessoal.
  - Ordem: data decrescente, desempate por `key`. Valores em reais com 2 casas; as somas rodam em centavos inteiros, para não ter deriva de ponto flutuante entre lista, filtros e total.
- Validação: `month` fora da faixa de D3 ou mal formado → 422; `origin` de grupo em que o usuário não é membro → resultado vazio, nunca 403 nem 404 distintos (não confirma a existência do grupo).

### 1.2 Tela web

- Página `MySpending` na rota `/meus-gastos`, dentro de `SimpleShellLayout`, atrás de `RequireAuth`. Item "Meus gastos" em `simpleNavItems.ts` e, por D8, também na navegação do grupo.
- O mês e os filtros ficam na query da URL (`?mes=2026-12&origem=...&categoria=...`): o botão voltar do navegador e o recarregar mantêm a visão. Abre no mês atual; o botão de mês seguinte some no mês atual.
- Blocos: seletor de mês, filtros com indicação de filtro ativo e "limpar", total do mês, totais por categoria (lista com barra simples em MUI, sem biblioteca nova), lista paginada ("carregar mais"), estado vazio com **Adicionar despesa**, carregamento, erro com **Tentar novamente**.
- Responsivo: no celular, filtros em coluna e lista em cartões; no desktop, totais ao lado da lista. Segue o padrão visual de `MyPanel`.
- Analytics: nenhum evento novo. A rota fixa `/meus-gastos` não leva id nem valor, e `sanitizePath` já cobre o `page_view`. Um teste confirma que a tela não chama `trackEvent` com descrição, valor ou id.

## 2. Cotas dos grupos e mês de referência (specify §2.2)

### 2.1 Serviço de consolidação (D1)

`PersonalSpendingService::forMonth(User $user, string $month, filtros)`. Passos, com número fixo de queries (a medição da TASK de desempenho verifica):

1. **Grupos do usuário:** só grupos com `deleted = 0` em que ele é membro (mesmo escopo do `PersonalOverviewService`). Quem saiu, foi removido ou teve o grupo excluído deixa de ter qualquer item dele: a **autorização é a consulta**, não um filtro posterior. A linha em `ex_expenses_payers` de quem saiu continua existindo, por isso a checagem de membro é obrigatória e não pode ser trocada por "participa da despesa".
2. **Ocorrências vivas do mês civil** (intervalo `[dia 1, último dia]`), só das despesas em que o usuário é participante (`ex_expenses_payers`), com a contagem de participantes por despesa. As três regras repetem `CycleSummaryService::entries()` na janela do mês civil, e o teste de paridade garante o mesmo resultado:
   - À Vista: `date_payment` no mês, valor da parcela do mês se existir, senão `total_value`;
   - Parcelada: cada `Quota` com `date_expected` no mês (inclui parcelas retroativas nascidas quitadas, `born_paid`);
   - Fixa: a primeira ocorrência e as projetadas mês a mês, respeitando `fixed_recurrence_ends_at`, com o valor congelado da `Quota` quando existir e `total_value` quando for projeção.
3. **Cota do usuário:** `round(valor da ocorrência ÷ participantes, 2)`, a mesma conta de `valuePerPerson`. Não desconta adiantamento nem pagamento: `my_share` do Painel é líquida de adiantamento, e este serviço **não** usa esse campo. Quem apenas pagou por terceiros não está em `payers` e fica sem item (zero). O vínculo de "quem paga por quem" não entra na conta.
4. **Ciclo selado (histórico):** uma consulta traz os snapshots selados (`settled_at` preenchido) dos grupos que cruzam o mês. Para cada ocorrência cuja data cai dentro de um ciclo selado, vale o que o snapshot gravou (`valuePerPerson`, `participantDetails`, `date`, `id`, `installmentNumber`), e a versão viva dessa ocorrência é descartada. É o que garante o valor histórico quando a despesa for editada depois do selo e o que respeita a data de corte do próprio snapshot caso o `closing_day` do grupo mude. A identidade é `(expense_id, data, nº da parcela)`, para não contar duas vezes.
5. **Snapshot antigo:** sem `participantDetails`, resolve por nome entre os membros do grupo e **descarta** nome repetido ou nome que não resolve (mesma falha-fechada de `PersonalOverviewService::participantIds`). Cota ambígua nunca é atribuída por suposição (CA-05).
6. **Classificações e lançamentos pessoais:** uma query para as classificações do usuário nas despesas do mês e outra para os lançamentos pessoais do mês. Tudo é filtrado por `user_id`.
7. Aplica filtros de origem e categoria, soma em centavos, ordena, pagina.

Custo: o gargalo é a leitura do JSON dos snapshots selados. Para limitar, a query lê só `group_id`, `cycle_start`, `cycle_end` e `expenses` dos selados que cruzam o mês (no máximo 2 ou 3 por grupo). A TASK de desempenho mede com 50 grupos × 12 meses e, se o tempo ou a memória estourarem, o plano de contingência é paginar a leitura por grupo; não se corta dado.

### 2.2 Teste de paridade e testes de regra

- **Paridade:** para um conjunto de despesas (À Vista, Parcelada com retroativa, Fixa com e sem fim, ciclo que cruza o mês), o serviço e `CycleSummaryService::entries()` por grupo devolvem as mesmas ocorrências (despesa, data, valor) na mesma janela. Se alguém mudar uma das duas regras, o teste quebra.
- **Regras de aceite no nível do serviço:** CA-01 a CA-05 e CA-08 (ver §5).

## 3. Lançamentos e categorias privadas (specify §2.3)

### 3.1 Dados (convenção `ex_`, índices com nome explícito, colunas de data nulas, como no backlog 147)

- `ex_personal_expenses`: `id`, `user_id` (FK `ex_users`, cascata), `description` (≤ 120), `date` (date), `amount` (`decimal(10,2)`, > 0), `category` (string nula = Sem categoria), `deleted` (boolean, exclusão lógica como `ex_expenses`), `created_at`, `updated_at` (nulos). Índice `(user_id, date)`.
- `ex_expense_classifications`: `id`, `user_id` (FK, cascata), `expense_id` (FK `ex_expenses`, cascata), `category` (string), `created_at`, `updated_at`. `unique(user_id, expense_id)`. A cascata em `ex_expenses` cobre a exclusão física do grupo sem histórico (`GroupController::destroy`).
- Models `PersonalExpense` e `ExpenseClassification`; `SpendingCategory` (constante com as 6 chaves e rótulos; `null` = Sem categoria).

### 3.2 Rotas, dentro de `jwt.auth`, com o limitador `spending`

- `POST /api/me/personal-expenses`, `PUT /api/me/personal-expenses/{id}`, `DELETE /api/me/personal-expenses/{id}` (marca `deleted`). `FormRequest` valida descrição, `date` na faixa de D3, `amount` > 0 com até 2 casas e `category` em `Rule::in`.
- `PUT /api/me/spending/classifications/{expenseId}` com `{category: <chave>|null}`. Só aceita se o usuário **é membro de grupo vivo** dono da despesa **e** participante dela (mesma checagem da §2.1); do contrário, 404 sem distinguir "não existe" de "sem acesso" (CA-08). `null` apaga a classificação.
- Todo acesso busca por `id` **e** `user_id`: lançamento de outra conta responde 404, igual a inexistente. Administrador de grupo não tem caminho nenhum para esses dados.
- Depois de gravar, a resposta devolve o item no formato do §1.1 (a tela atualiza o mês afetado). Ao mudar a data de mês, a tela recarrega o mês antigo e o novo.

### 3.3 Tela de lançamento e classificação

- Diálogo de criar/editar lançamento (descrição, data, valor, categoria) e ação de excluir com confirmação; erro de salvamento mostra a mensagem, mantém os dados digitados e permite tentar de novo (CA-09).
- Em cada item compartilhado, um seletor de categoria que chama a rota de classificação; item pessoal tem editar e excluir.

### 3.4 Privacidade, exclusão de conta e analytics

- Privacidade: leitura, total, filtro e alteração sempre por `user_id` do token (§3.2). Revisão com o agent `security-reviewer` antes do PR (rotas novas com dado financeiro e pessoal).
- Exclusão de conta (D7-A): `PersonalSpendingPurger::forUser(int $userId): array{personal_expenses: int, classifications: int}` apaga **fisicamente**, dentro de uma transação, os lançamentos pessoais (inclusive os já marcados `deleted`) e as classificações do usuário, e devolve as contagens. É idempotente (segunda chamada devolve zeros), só consulta por `user_id` e nunca toca em despesa, cota, participante ou grupo. Não é exposto em rota nenhuma: quem chama é o fluxo do item 072, quando existir. A cascata em `ex_users` das duas tabelas continua como rede de segurança, não como o mecanismo.
- **Hard delete é gate humano** (`CLAUDE.md`, fronteira de autonomia): a aprovação deste plan cobre a **existência** do serviço e do seu teste. Nenhum código desta feature o executa sobre dado real; a primeira execução será a do item 072, com o gate dele.
- O item 072 (`docs/backlog/exclusao-de-conta.md`) ganha uma linha de requisito: "chamar `PersonalSpendingPurger` e, no escopo de dados compartilhados, nunca anonimizar os lançamentos pessoais para o grupo; apagar".
- Analytics: ver §1.2.

## 4. Documentação de contrato

- `docs/sdd/01-specify.md` (baseline) ganha "Meus gastos" no fechamento da feature, e o contrato de `GET /me/spending` fica descrito na própria feature (`implementation.md`). O app Flutter reutiliza o contrato sem mudança (specify, fora de escopo: interface nativa).

## 5. Mapa dos critérios de aceite

| CA | Onde é coberto |
|---|---|
| CA-01 (dois grupos + pessoal, filtro, soma dos subtotais) | Teste do serviço (total, filtro por origem, soma dos subtotais) e teste de tela |
| CA-02 (300 ÷ 3, adiantou, reembolso, pagou por terceiros) | Teste do serviço |
| CA-03 (parcelas com adiantamento e nascida quitada) | Teste do serviço e paridade |
| CA-04 (recorrência na virada do mês) | Teste do serviço e paridade |
| CA-05 (ciclo selado, legado ambíguo) | Teste do serviço com snapshot selado, editado depois, e com snapshot sem `participantDetails` |
| CA-06 (sem grupos: criar, editar, mudar de mês, excluir) | Teste de API dos lançamentos e teste de tela |
| CA-07 (duas pessoas classificam a mesma despesa) | Teste de API da classificação |
| CA-08 (isolamento, perda de acesso) e requisito de exclusão de conta (§2.3 v1.1) | Teste de API e teste do `PersonalSpendingPurger` (apaga só do titular; idempotente; deixa intactos os dados de outro usuário e as despesas dos grupos). Teste de API (404 em lançamento e classificação alheios; saída e remoção de membro e grupo excluído somem da lista e dos totais; lançamentos pessoais permanecem) |
| CA-09 (falha de consulta e de salvamento) | Teste de tela (erro, nova tentativa, dados preservados) |

## N. Ordem de execução

Há dependência técnica. Backend antes do frontend, porque a tela consome o contrato:

1. Migrations, models e `SpendingCategory` (§3.1).
2. `PersonalSpendingService` com o teste de paridade e as regras (§2).
3. Endpoint de consulta e limitador (§1.1).
4. Lançamentos privados e classificação (§3.2) e o `PersonalSpendingPurger` (§3.4), com o `security-reviewer`.
5. Medição de desempenho (§2.1) e correção, se preciso, antes de abrir a tela.
6. Tela: navegação, página, filtros e totais (§1.2), depois diálogo e classificação (§3.3).
7. Documentação, requisito no item 072 e fechamento (§3.4, §4).

Os itens 1 a 5 são sequenciais entre si; 6 só começa depois de 3, e o diálogo de lançamento só depois de 4.
