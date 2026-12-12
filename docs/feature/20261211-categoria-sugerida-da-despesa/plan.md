# Plan — Categoria sugerida da despesa

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261211 · Status: aprovado

---

## 1. Banco (specify §2.1 e §2.2)

Duas migrations separadas, para cada uma ser atômica e reversível por conta própria.

- **`ex_expenses.suggested_category`**: `string(20)`, `nullable`, sem índice (nunca é filtrada na tabela; a consulta de "Meus gastos" a lê por `whereIn('id')`). `down()` derruba a coluna. Aditiva: nenhuma linha existente muda (D2).
- **`ex_expense_classifications.category` passa a `nullable`**: é uma alteração de coluna, não um `create`. Conferir na task se o `->change()` do Laravel 10 exige `doctrine/dbal` neste projeto (`composer.json`); se exigir e a dependência não estiver, usar `DB::statement('ALTER TABLE ... MODIFY category VARCHAR(20) NULL')`, guardado por `Schema::hasColumn`, em vez de acrescentar uma dependência só para isto. Testar `up()` e `down()` no MySQL de teste. **`down()`** só pode voltar a `NOT NULL` depois de apagar as linhas em branco (`whereNull('category')->delete()`), senão a migration quebra; o comentário da migration diz isso e que o `down()` perde a escolha "em branco".
- **Por que não uma coluna `is_blank` nova:** `category` nula já diz "em branco" e evita um segundo campo que poderia contradizer o primeiro.
- **Por que `string(20)` e não enum:** a lista é fixa em código (`SpendingCategory`), como `ex_expense_classifications.category` e `ex_personal_expenses.category`; um enum no banco exigiria migration a cada categoria nova.

Sem backfill (D2): despesas antigas ficam com `suggested_category` nula.

## 2. API da despesa: cadastro e edição (specify §2.1)

- **Validação** em `ExpenseController::store` (`:546`) e `::update` (`:222`): `'suggested_category' => ['nullable', 'string', Rule::in(SpendingCategory::keys())]`; no `update` com `sometimes`, para quem não manda o campo não mudar nada. Mensagem `suggested_category.in` = "Escolha uma categoria da lista." (mesmo texto do `ExpenseClassificationRequest`). Os middlewares globais já convertem `""` em `null`, então o formulário pode mandar vazio.
- **Gravação:** `Expense::$fillable` ganha `suggested_category`. No `store`, entra no `create` da despesa. No `update`, `array_key_exists('suggested_category', $data)` grava, inclusive `null` (limpar a sugerida).
- **Não entra** em `PREPAYMENT_LOCKED_FIELDS`: não altera valor, parte de ninguém, credor nem data; vale mesmo com adiantamento (como a descrição).
- **Competência fechada (D1-C):** nenhuma mudança. `rejectIfCycleClosed` já roda no início do `update()`, então a sugerida segue a regra de toda edição; despesa fixa continua editável. Um teste fixa esse comportamento (CA-07) para ninguém "consertar" depois sem decidir.
- **Permissão:** `authorizeExpenseOwner` já cobre (criador ou pagador); nada novo (CA-08).
- **Idempotência:** `ExpenseRequestFingerprint::make` ganha `'suggested_category' => self::text($input['suggested_category'] ?? null)` no array normalizado, e o `store` passa o campo em `$request->only([...])` (`ExpenseController.php:589`). Efeito: mesma chave com outra categoria vira 409, reenvio idêntico segue devolvendo a despesa (CA-12). Cadastros já gravados antes do deploy não têm impressão com o campo; o reenvio de uma chave antiga é caso de segundos, não de dias, então o risco é desprezível (registrar em `implementation.md`).
- **Resposta:** a despesa já serializa todos os campos do model (exceto os `$hidden`), então `suggested_category` sai sem código novo; a task confere em teste.

## 3. Precedência em "Meus gastos" (specify §2.3)

Mexe só em `PersonalSpendingService::items()` (`:153-167`); `matchesCategory`, `byCategory` e o filtro partem de `$item['category']` e **herdam a regra sem alteração**, que é o que garante CA-10.

- **Classificações:** a consulta atual usa `->pluck('category', 'expense_id')`. Com coluna nula, "sem linha" e "linha em branco" ficam indistinguíveis por `get()`; usa-se `->has($expenseId)` na coleção (o `pluck` preserva a chave com valor `null`). Resolução por item:
  1. `$classifications->has($id)` → `validCategory($classifications->get($id))` (a chave, ou `null` = em branco de propósito);
  2. senão `validCategory($suggested->get($id))`;
  3. senão `null`.
- **Sugeridas:** uma consulta nova, `Expense::whereIn('id', $ids)->whereNotNull('suggested_category')->pluck('suggested_category', 'id')`, feita no mesmo ponto e sob a mesma condição das classificações (só quando há cota de grupo). É **uma consulta por mês**, não por despesa. O ciclo selado entra sem custo extra: o `expense_id` do snapshot já está em `$occurrences`.
- **`PersonalSpendingQueryBudgetTest`:** `QUERY_BUDGET` sobe de 8 para 9, no mesmo commit da consulta nova, com o motivo no comentário da constante e em `implementation.md`. O teste continua exigindo que o número seja o mesmo com 1 e com 50 grupos.
- **Alternativa descartada:** `leftJoin` de `ex_expenses` dentro da consulta de classificações. Não serve: a sugerida precisa existir também para quem não tem linha de classificação.
- **Campos novos no item** (para o menu da tela decidir "Voltar à sugerida"): `suggested_category` (chave válida ou `null`) e `suggested_category_label` (`null` quando não há), só em item de cota de grupo; `null` no lançamento privado. `SpendingController::present` (`:90-102`) repassa, com o mesmo `validCategory` para uma sugerida que deixou de ser válida.
- **Categoria inválida gravada** (lista é fixa em código): volta `null`, como já acontece com `validCategory`.

## 4. `PUT /api/me/spending/classifications/{expenseId}` (specify §2.2, D5 e D6)

- **`ExpenseClassificationRequest`:** `category` continua `present|nullable|string`, e a regra `in` passa a aceitar `SpendingCategory::keys()` **mais** `SpendingCategory::NONE`. Mensagens inalteradas.
- **`ExpenseClassificationController::update`:** três ramos:
  - `null` → apaga a linha (igual a hoje: volta à sugerida; sem sugerida, fica sem categoria);
  - `'none'` → `updateOrCreate(..., ['category' => null])` (em branco de propósito, D6-A: grava sempre, haja ou não sugerida);
  - chave → `updateOrCreate(..., ['category' => $chave])`.
- **Resposta:** devolve a categoria **efetiva** (`null` apagando a linha → a sugerida válida da despesa, ou `null`; `'none'` → `null`) e o rótulo, para o cliente não precisar adivinhar. O `expense` já é carregado no controller; a sugerida vem dele sem consulta nova.
- **Contrato aditivo:** quem manda `null` ou uma chave (o front de hoje) continua funcionando; só `'none'` é novo. O front passa a mandar `'none'` onde hoje manda `null` para "Categoria não informada" (§6).
- **Segurança:** a autorização do controller não muda (membro vivo, grupo vivo, participante do rateio, 404 uniforme). O `security-reviewer` roda no fechamento, porque o controller mexe num endpoint de dado pessoal.

## 5. Formulário e edição da despesa (specify §2.1)

- **Lista das categorias no front:** o cadastro não tem a resposta de `GET /api/me/spending` à mão, então precisa de uma lista local. A tabela de ícone/cor/rótulo que o item 172 criou (`CategoryIcon`, tabela única de categorias) é a fonte; se ela já guarda o rótulo, exporta-se a lista de opções dali; se não guarda, acrescenta-se o rótulo lá, em um lugar só, em vez de duplicar a lista em outro arquivo. Um teste confere que as chaves da tabela do front são exatamente as de `SpendingCategory::keys()` (lista copiada do backend para o teste), para as duas não divergirem em silêncio.
- **Componente** `SuggestedCategoryField` (um `TextField select`, rótulo "Categoria (sugerida)", opção vazia "Sem sugestão", as 6 categorias com o ícone pequeno), usado nos dois formulários para não haver duas implementações. Texto de ajuda: "Sugestão para os participantes em Meus gastos. Cada um pode trocar a sua." Opcional, sem `required`.
- **`ExpenseForm.tsx`:** novo estado `suggestedCategory` (vazio por padrão) e, no `buildExpenseBody` (`utils/expenseRequest.ts`), o campo entra no corpo **só quando preenchido** (corpo enviado como `FormData`; confirmar na task). A chave estável de idempotência do formulário não muda.
- **`ExpenseView.tsx`** (edição, `:285`): estado inicial a partir da despesa carregada; o `PUT` envia `suggested_category` (a chave ou `null`). A tela só habilita o campo para quem já pode editar a despesa (a mesma condição dos outros campos) e o 422 de competência fechada já aparece na mensagem de erro existente, sem tratamento novo.
- **Tipo `Expense`** (`types/expense.ts`) ganha `suggested_category`.

## 6. Menu de categoria em "Meus gastos" (specify §2.4)

- **Tipos:** `SpendingItem` ganha `suggested_category` e `suggested_category_label`; o tipo do valor enviado ao classificar passa a `SpendingCategoryKey | 'none' | null` (em `useSpendingActions.classify`, `MySpending.classify` e nas props `onClassify` de `SpendingRow`, `SpendingDayList`, `SpendingCategoryView` e `SpendingCategorySection`).
- **`SpendingRow`:** o menu fica: as 6 categorias; "Categoria não informada" (`'none'`); e, **só se `item.suggested_category !== null`**, um item "Voltar à sugerida: {rótulo}" (`null`), separado por um divisor. Nome acessível do item "Voltar à sugerida" inclui a categoria (CA-15). Sem selo novo na linha (D4): ela continua mostrando a categoria efetiva e o texto "Categoria não informada" quando for o caso.
- **Recarga:** nada novo; depois do `PUT`, `MySpending` já recarrega o topo e as seções abertas (item 172), e a categoria efetiva vem do servidor.
- **Aviso de triagem e filtro `none`:** não mudam; passam a contar só o que continua sem categoria depois da sugerida, porque o total vem do servidor.

## 7. Documentação (fecha a feature)

- `docs/sdd/01-specify.md` sobe da versão vigente para a seguinte (v1.17 depois do merge com a feature da chave Pix, que já usou a v1.16): §3.8 passa a descrever a categoria sugerida, a precedência e o contrato do `PUT` (e a regra de competência fechada).
- Comentários de código citam `docs/feature/20261211-categoria-sugerida-da-despesa/plan.md` e a seção.
- `docs/backlog/README.md` e o arquivo do item 171 no fechamento (skill, passo 6).

## 8. Testes

- **Backend (PHPUnit):** migration (`up` e `down`, com linhas em branco no `down`); cadastro e edição com e sem a categoria, categoria inválida (422), `null` limpa, não-dono 403, competência fechada 422 e despesa fixa editável; fingerprint (409 e replay); precedência completa (escolha, em branco, sugerida, nada, escolha de outra pessoa ignorada, sugerida que muda, sugerida inválida gravada); lista × `by_category` × filtro (`food`, `none`) coerentes; ciclo selado; `PUT` com `'none'`, chave, `null`, valor inválido, 404 uniforme; orçamento de consultas.
- **Frontend (Vitest):** `SuggestedCategoryField`; corpo do cadastro com e sem categoria; edição envia a chave e `null`; menu da linha com e sem "Voltar à sugerida" e os valores enviados (`'none'`, `null`, chave); lista de chaves igual à do backend.
- **Navegador (validação, CA-01 a CA-15):** cadastro com e sem categoria, dois usuários vendo a precedência, "Voltar à sugerida", competência fechada, 375px e leitor de tela no menu.
- Cada teste novo é checado com um mutante (a regra removida deve fazer o teste falhar), como nas features anteriores.

## 9. Ordem de execução

Dependência técnica: banco (§1) → API da despesa (§2) → serviço (§3) → endpoint de classificação (§4) → front (§5, §6) → documentação (§7). O §2 e o §3 não dependem um do outro em código, mas a validação de ponta a ponta do §3 precisa da coluna, e os testes do §3 criam despesas com sugerida pelo model. O front só começa depois que o backend estiver integrado, porque os tipos novos vêm da API. O fechamento inclui as suítes cheias, o `pr-readiness-checker` e o `security-reviewer`.
