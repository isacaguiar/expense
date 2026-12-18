# Plan — Meus gastos: tipo de despesa e exclusão por mês

> Atualização 2026-12-17: o rateio no cliente (`installments.ts`, `perPersonValue()`) foi removido pela feature `20261215-web-usa-rateio-do-backend`; a regra vive em `InstallmentSchedule`.

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261213

---

## 1. Armazenamento e modelo (specify §2.1)

- **Migration nova** em `ex_personal_expenses` (nome `2026_12_13_…_add_type_to_ex_personal_expenses_table`), três colunas, todas com default ou nulas para as linhas existentes valerem como À Vista sem backfill:
  - `expense_type` `string(20)` default `IN_CASH` (mesmos valores de `ex_expenses.expense_type`);
  - `installments` `unsignedSmallInteger` default `1`;
  - `recurrence_ends_at` `date` nullable.
  Sem coluna `timestamp NOT NULL` (armadilha do backlog 147). `down()` remove as três colunas.
- `Models/PersonalExpense.php`: `fillable` e casts (`installments` integer, `recurrence_ends_at` date). `database/factories/PersonalExpenseFactory.php`: estados `installments(n)` e `fixed()`.
- **O que `date` significa:** a data da 1ª ocorrência (À Vista: a única; Parcelada: a 1ª parcela; Fixa: o início). `amount` é o valor da ocorrência na Fixa e À Vista, e o **total** na Parcelada (igual ao `total_value` do grupo). Não se grava uma linha por parcela: as ocorrências são calculadas na leitura (decisão: o lançamento é um registro só, o que torna "encerrar a fixa" e "excluir a parcelada" uma atualização de uma linha, e a projeção reaproveita a regra do grupo).
- Sem tabela nova, sem mudança de índice: `(user_id, date)` continua servindo (ver §3).

## 2. Validação do cadastro e da edição (specify §2.1 e §2.4)

`Http/Requests/PersonalExpenseRequest.php`:
- `expense_type`: `nullable|in:IN_CASH,IN_INSTALLMENTS,FIXED` (ausente = `IN_CASH`, para o cliente antigo e os testes atuais continuarem válidos).
- `installments`: `required_if:expense_type,IN_INSTALLMENTS|integer|min:2|max:InstallmentSchedule::MAX_INSTALLMENTS` (a mesma regra de `ExpenseController::update()`, linha 238); nos outros tipos é ignorado e gravado como `1`. Além disso, `InstallmentSchedule::fits($date, $installments)` recusa a série que passa do ano 9999 (mesma conferência dos controllers do grupo).
- `date` e `amount` mantêm as regras de hoje (data de 2020-01-01 ao fim do mês atual; valor positivo, 2 casas, máximo 99999999.99). Na Parcelada o limite vale para o total; a parcela mínima é conferida por `InstallmentSchedule` (resto vai à última parcela, como no grupo).
- Mensagens novas em português: tipo inválido, "Informe em quantas parcelas…", limite de parcelas.

`PersonalExpenseController::update` (specify §2.4), depois da validação e do `owned()`:
- tipo diferente do gravado, ou `installments` diferente na Parcelada → **422** ("O tipo da despesa não pode ser alterado.");
- Parcelada **já iniciada** (mês atual depois do mês da 1ª parcela): `amount` ou `date` diferentes do gravado → **422** ("Esta parcelada já começou: só a descrição e a categoria podem ser alteradas."). O cliente reenvia os valores gravados, então salvar só a descrição passa; comparar valor decimal por centavos, data por string `Y-m-d`;
- demais casos gravam `description`, `date`, `amount`, `category` como hoje.

## 3. Cálculo das ocorrências do mês (specify §2.1 e §2.2)

`Services/PersonalSpendingService.php`, só o trecho de lançamentos privados de `items()` (a consulta das cotas de grupo, classificações e sugeridas fica como está):

- **Uma consulta única** dos lançamentos do titular, não excluídos, que podem tocar o intervalo `[start, end]`:
  `IN_CASH` com `date` no intervalo; `FIXED` com `date <= end` e (`recurrence_ends_at` nulo ou `> start`); `IN_INSTALLMENTS` com `date <= end` e `date >= start − 119 meses` (o máximo de 120 parcelas: filtro que o índice `(user_id, date)` atende; o corte exato é feito em PHP). O número de queries de `items()` não muda (`PersonalSpendingQueryBudgetTest` trava).
- **Expansão em PHP**, num método novo `personalOccurrences()`:
  - À Vista: 1 ocorrência em `date` (`key` `p:{id}`, igual a hoje).
  - Parcelada: `InstallmentSchedule::build(amount, installments, date)` e fica com as parcelas cujo `date_expected` cai no intervalo; cada uma vira ocorrência com `amount_cents` = a parcela e `installment {number, total}` (`key` `p:{id}:{data}`). Reusar `InstallmentSchedule` (já compartilhado, sem extrair nada de `ExpenseController`).
  - Fixa: uma ocorrência por mês do intervalo, a partir do mês de `date`, no mesmo dia (limitado ao último dia do mês, como o `liveIn` das fixas de grupo), enquanto `recurrence_ends_at` for nulo ou posterior à ocorrência (`gt`, igual ao grupo). `key` `p:{id}:{data}`.
- `personalItem()` passa a receber a data da ocorrência e o valor da ocorrência; devolve os campos novos:
  - `expense_type` e `expense_type_label` (`À Vista`, `Parcelada`, `Fixa`) em **todo** item. Nas cotas de grupo vem do `expense_type` da ocorrência (já calculado em `occurrence()`; linha antiga de snapshot sem tipo conhecido vira `null`, sem selo);
  - `personal` (só no lançamento individual; `null` na cota de grupo): `{start_date, total_amount, installments, recurrence_ends_at, can_delete, edit_locked}`, onde `start_date` é a `date` gravada (o diálogo edita ela, não a data da ocorrência), `total_amount` o valor gravado, e as duas flags são calculadas **no servidor** com o relógio dele (`can_delete` falso só na Parcelada já iniciada; `edit_locked` verdadeiro na mesma situação), para o cliente não reimplementar a regra de data.
- `Http/Controllers/SpendingController::present()` repassa `expense_type`, `expense_type_label` e `personal`. O contrato continua snake_case; campos novos, sem remover nenhum (cliente antigo ignora).
- Os totais, subtotais por categoria, filtros, ordem e paginação de `view()` não mudam: operam sobre os itens, que agora incluem as ocorrências. `origins` continua "Pessoal" se houver ocorrência no mês.

## 4. Exclusão por tipo (specify §2.3)

`PersonalExpenseController::destroy(Request $request, int $id)` recebe `month` (`AAAA-MM`, `date_format:Y-m`), validado antes de `owned()`. Rota e throttle `spending` não mudam (`routes/api.php:51`). Depois de `owned($id)`:

| Tipo | Regra | Resposta |
|---|---|---|
| `IN_CASH` | `deleted = true` | 200 `Lançamento excluído.` |
| `FIXED` | `month` é obrigatório; entre o mês de `date` e o mês atual, e antes do `recurrence_ends_at` (se houver); `recurrence_ends_at` = dia 1 do `month`. Se `month` = mês de `date`, `deleted = true` (equivale a excluir tudo) | 200 `Despesa fixa encerrada a partir de <mês>.`; mês fora da faixa → 422 |
| `IN_INSTALLMENTS` | mês atual igual ao mês da 1ª parcela → `deleted = true`; depois disso → **422** "Esta despesa parcelada já começou e não pode ser excluída." | 200 / 422 |

Lançamento alheio, excluído ou inexistente segue o 404 igual. Sem log de valor ou descrição.

## 5. Frontend (specify §2.1, §2.2, §2.3, §2.4)

- `types/spending.ts`: `SpendingExpenseType = 'IN_CASH' | 'IN_INSTALLMENTS' | 'FIXED'`; `SpendingItem` ganha `expense_type: SpendingExpenseType | null`, `expense_type_label: string | null` e `personal: SpendingPersonalInfo | null`; `PersonalExpenseInput` ganha `expense_type` e `installments`. Atualizar `types/spending.fixtures.ts`.
- `components/SpendingExpenseDialog.tsx`:
  - campo **Tipo** (select: À Vista, Parcelada, Fixa; padrão À Vista) e, só na Parcelada, **Parcelas** (inteiro de 2 a 120, validação e mensagem no campo). O rótulo do valor muda: "Valor total (R$)" na Parcelada, "Valor mensal (R$)" na Fixa, "Valor (R$)" na À Vista, com uma linha de apoio com o valor de cada parcela calculado no cliente (só informativo; o servidor é a fonte).
  - edição: o Tipo e as Parcelas aparecem desabilitados; com `personal.edit_locked`, valor e data também desabilitados e um aviso explica; o formulário reenvia os valores gravados (`personal.total_amount`, `personal.start_date`), não os da ocorrência.
  - exclusão: texto por tipo. Fixa: "Esta despesa fixa deixa de aparecer de <mês> em diante; os meses anteriores continuam." (usa `monthLabel` e a prop nova `month`); À Vista: o texto de hoje; Parcelada com `can_delete` falso: o botão **Excluir** não é oferecido e a explicação aparece no lugar.
  - novo prop `month: string` (mês da tela, `AAAA-MM`).
- `hooks/useSpendingActions.ts`: `deletePersonal(id, month)` envia `?month=AAAA-MM` (query string na DELETE; sem dado pessoal na URL). `pages/MySpending.tsx` passa `month` ao diálogo e ao `deletePersonal`.
- `components/SpendingRow.tsx` (usado pelas visões "Por dia" e "Por categoria"): a linha de detalhes troca `parcela n/N` por selo de tipo: `Parcelada n/N`, `Fixa`, `À Vista` (todo item com `expense_type_label`; `null` não mostra nada). Reuso de `expense_type_label` do servidor, sem tabela de rótulos duplicada no cliente.
- Nada muda em `ExpenseForm`/`ExpenseView`/`ExpenseManager` (grupo) nem em `utils/installments.ts`; o valor da parcela mostrado no diálogo usa `buildInstallmentQuotas` já existente.
- Testes que citam o texto antigo `parcela 2/6` na linha (`SpendingRow`, listas) são atualizados para o novo texto: alteração intencional, registrada no `implementation.md`.

## 6. Segurança, privacidade e produção

- Rotas e middleware de auth não mudam; todo acesso continua por `user_id` do token. `security-reviewer` roda sobre `PersonalExpenseController` e `PersonalExpenseRequest`; entradas: `expense_type` por allowlist, `installments` com teto, `month` por `date_format`, comparação de valor em centavos.
- A migration só adiciona colunas com default: aplica sem janela e é reversível. Em produção ela roda no deploy da `main` (promoção `dev` → `main` é gate humano).
- Nenhum valor, descrição ou categoria em log; `PersonalSpendingPurger` continua apagando por `user_id`, sem mudança.
- O app Flutter ainda não consome o contrato: o `implementation.md` registra os campos novos (`expense_type`, `expense_type_label`, `personal`, `DELETE ?month`) para o item 074.

## 7. Testes

- Backend (um worker por falta de memória; `migrate:fresh` antes): `PersonalExpenseControllerTest` (criar por tipo, validações, edição travada, exclusão das 3 regras, 404 alheio, `month` inválido); `PersonalSpendingServiceItemsTest` (projeção fixa e parcelada em meses diferentes, fim de mês, resto na última parcela, fixa encerrada, parcela fora do intervalo); `PersonalSpendingQueryBudgetTest` (contagem de queries igual à de hoje); `MySpendingJourneyTest`; paridade: a série da parcelada individual é igual à `InstallmentSchedule::build`; testes de grupo rodam sem edição.
- Frontend (vitest): diálogo (campos por tipo, validação de parcelas, textos de exclusão, parcelada iniciada sem "Excluir", campos travados), hook (`?month=`), `SpendingRow` (selos), página. `tsc` e lint.
- Validação local em stack isolada com o usuário antes de qualquer push (memória `validacao-local-stack-isolada` e `validar-local-antes-do-pr`).

## 8. Ordem de execução

Há dependência técnica: §1 (colunas) → §2 (validação) → §3 (leitura) → §4 (exclusão) → §5 (frontend, que consome o contrato dos quatro). Dentro do backend a ordem é essa para cada passo ficar testável sozinho (a migration não muda o comportamento; a leitura sem a validação já projeta fixas criadas por factory). O frontend só começa com o contrato do backend fechado e a revisão de segurança feita. `tasks.md` segue esta ordem, com os testes de cada parte na própria task.
