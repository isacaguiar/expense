# Plan — Valor e data do cadastro de despesa

> Traduz `specify.md` (v1.1) em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261221

---

## 1. Um só `parseMoney` (R1, R2, R3, D1-B)

- **Onde e contrato.** `frontend/src/utils/money.ts`, ao lado de `formatMoney`. Função pura, sem dependência nova: `parseMoney(raw: string): number | null`. Devolve o valor em reais (maior que zero, até 2 casas) ou `null` quando o texto não é lido com segurança. Quem chama decide o que fazer com o `null`. O teto de 99.999.999,99 continua do diálogo de Meus gastos; no grupo não há teto (D3-A).
- **Regra.**
  1. `trim`; só passam dígitos, `.` e `,`, com ao menos um dígito. `R$`, espaço e letras dão `null`, como hoje nos três lugares.
  2. **Os dois separadores presentes:** o último é o decimal e o outro é milhar. O decimal aparece uma vez só; o que vem antes dele tem o primeiro grupo de 1 a 3 dígitos e os demais de exatamente 3.
  3. **Só vírgula:** uma única vírgula, e ela é o decimal. Mais de uma dá `null`.
  4. **Só ponto:** mais de um ponto é milhar (grupos como no item 2, sem parte decimal); um ponto só é decimal.
  5. **Parte decimal:** 1 ou 2 dígitos. Por isso `1.234` e `12,345` caem em `null` sem regra à parte: um ponto só é sempre o decimal, e 3 dígitos depois dele passam do limite de centavos (D1-B). Separador no fim (`12,`) dá `null`; separador no começo (`,50`, `.50`) vale `0,50` (R2).
  6. Valor igual ou menor que zero dá `null` (R3). O número sai de `Number(inteiro + '.' + decimal)` sobre os dígitos já separados, sem aritmética de ponto flutuante.
- **Validado antes de escrever isto**, num protótipo em Node fora do repositório: 19 textos aceitos (a tabela do Specify R2 e o que o diálogo já aceitava), 27 recusados, 20.012 idas e voltas (12 valores fixos até 99.999.999,99 e uma varredura de 20.000 valores) e duas mutações que quebram os vetores (decimal com 3 dígitos e montagem errada do número). Nesse protótipo, a conta antiga lê `1.000.000,00` como 1000 e `100.50` como 10050.
- **Por que assim e não outra.** (a) Consertar só o `replace` do cadastro não resolve `12.5` nem `1.234.567,89` e deixa o diálogo de fora. (b) Uma regex única ficaria ilegível para "o último separador é o decimal". (c) `Intl.NumberFormat` só formata, não lê; uma biblioteca (`currency.js`, `numbro`) seria dependência nova para uma regra que cabe em umas 30 linhas testáveis por vetor.

## 2. `formatMoneyInput` e a ida e volta (R4, specify §2.2)

- **Onde.** `money.ts`: `formatMoneyInput(value: number): string`, igual ao `toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })` que `ExpenseView.tsx:233` faz inline hoje, sem o `R$`. A tela de edição passa a chamá-la: a saída é a mesma, então o teste `ExpenseView.test.tsx:580` (`1.234,56`) não muda.
- **Por quê.** O defeito do §2.2 nasce do par "o que a tela preenche" e "o que o salvar lê". Com a formatação numa função só, o teste de ida e volta usa exatamente a função da tela, e não uma cópia que pode divergir.
- **Prova (R4).** `parseMoney(formatMoneyInput(n)) === n` para valores com 2 casas até 99.999.999,99, em especial 1.000.000,00 e 12.345.678,90. A ida e volta vale também acima do teto do diálogo, porque o grupo não tem teto.

## 3. Mensagem do valor (D4-A)

- **Onde.** `money.ts` exporta `INVALID_MONEY_MESSAGE = 'Informe um valor maior que zero. Use vírgula para os centavos, como em 1.234,56.'`: uma frase só, que serve para texto ilegível, zero, negativo e ambíguo (`1.234`).
- **Uso.** Cadastro, edição e Meus gastos. Nenhum teste atual fixa as mensagens que ela troca (conferido em `frontend/src`), então a troca não quebra nada.
- **Ordem dos avisos no grupo.** Campo vazio, descrição ou pagador faltando continuam com a mensagem genérica de hoje; só quando esses estão preenchidos e o valor não é lido aparece a do valor. Assim quem esqueceu a descrição não é mandado corrigir um valor certo.

## 4. Cadastro do grupo (R1, R2, R3, D4-A)

- **Onde.** `frontend/src/pages/ExpenseForm.tsx:136` (conversão) e `:139` (aviso).
- **Mudança.** `const valueNumber = parseFloat(...)` vira `parseMoney(value)`. Descrição vazia, pagador vazio ou campo de valor vazio seguem com `'Preencha descrição, valor e pagador corretamente.'`; valor preenchido que o `parseMoney` não lê dá `INVALID_MONEY_MESSAGE`. O resto de `handleSave` não muda.
- **Efeito visível a conferir na validação.** O valor `0`, que hoje passa no cliente e o servidor aceita (`min:0`), passa a ser recusado: está no Specify R3.

## 5. Edição do grupo (D2-A, R4)

- **Onde.** `frontend/src/pages/ExpenseView.tsx:233` (preenchimento), `:257` (conversão) e `:260` (aviso).
- **Mudança.** O preenchimento usa `formatMoneyInput`; a conversão, `parseMoney`; os avisos seguem a ordem do §3 (a genérica `'Preencha descrição, valor, credor e ao menos um pagador.'` para o que falta, `INVALID_MONEY_MESSAGE` para o valor que não é lido). O comentário de `:226-232`, que diz que a conta supõe o formato pt-BR com ponto de milhar, é reescrito para apontar para `parseMoney`.
- **Garantia.** Abrir uma despesa e salvar sem tocar no valor reenvia o mesmo `total_value`, para qualquer valor (inclui R$ 1.000.000,00 ou mais).

## 6. Meus gastos (R1, R3)

- **Onde.** `frontend/src/components/SpendingExpenseDialog.tsx:57-62` (`parseAmount`), `:90` (aviso) e `:171` (dica de parcelas).
- **Mudança.** `parseAmount(raw)` passa a chamar `parseMoney(raw)` e mantém o que é do diálogo: devolve `null` se o valor passar de `AMOUNT_MAX` (99.999.999,99). A assinatura e o nome seguem, então `SpendingExpenseDialog.test.ts` e `SpendingExpenseDialog.types.test.tsx` continuam importando o mesmo.
- **Efeito.** `1.200,00` e `1.234,56` passam a valer, e a dica de parcelas (`:171`, "12 parcelas de R$ …") aparece para eles. O aviso `:90` usa `INVALID_MONEY_MESSAGE`. `'12,345'` segue `null`; `'100000000'` segue `null` pelo teto.
- **Fica como está.** O aviso só aparece depois de Salvar (`shown = submitted ? errors : {}`, `:161`): está fora de escopo.

## 7. Data local (R5)

- **Onde.** `frontend/src/utils/dates.ts` ganha `today(): string` (`AAAA-MM-DD`, com `getFullYear/getMonth/getDate`), movida do `today()` privado de `SpendingExpenseDialog.tsx:44-46`. O diálogo apaga a cópia e importa de `../utils/dates`; `ExpenseForm.tsx:46` passa de `new Date().toISOString().slice(0, 10)` para `today()`.
- **Por quê.** É o único `toISOString` fora de testes no `frontend/src`; mover a função existente (e testada pelo uso) evita uma terceira implementação, e `dates.ts` já é o lugar das datas curtas da interface.
- **Teste.** O fuso da suíte já está fixado (`vite.config.js:46`, guarda em `suiteTimezone.test.ts`), então basta fixar o relógio com `vi.useFakeTimers({ toFake: ['Date'] })` e `vi.setSystemTime(...)`, como o diálogo já faz. Só `Date` é falsificado, para `waitFor` e `userEvent` continuarem com timers reais.

## 8. Testes (R6) e controle negativo

| Arquivo | O que prova |
|---|---|
| `frontend/src/utils/money.test.ts` (novo) | Os 19 aceitos e os 27 recusados do protótipo (a tabela do Specify R2 inclusa); ida e volta com `formatMoneyInput` para 12 valores fixos (1.000.000,00 e 12.345.678,90 entre eles) e uma varredura de 20.000 valores; `INVALID_MONEY_MESSAGE` exportada |
| `frontend/src/utils/dates.test.ts` | `today()` às 20h59 e às 22h00 de 17/12 (`2026-12-17` nos dois) e às 22h30 de 31/12 (`2026-12-31`, não `2027-01-01`) |
| `frontend/src/pages/ExpenseForm.test.tsx` | Digitar `100.50` envia `total_value: 100.5`; `1.200,00` envia 1200; `1.234` não envia e mostra `INVALID_MONEY_MESSAGE`; zero é recusado; às 22h locais o campo "Data" abre com o dia local e o POST leva esse `date_payment` |
| `frontend/src/pages/ExpenseView.test.tsx` | Despesa de `1000000.00` abre com `1.000.000,00` e, salva só com a descrição trocada, envia `total_value: 1000000`; digitar `100.50` envia 100,5; valor ilegível mostra a mensagem e não envia |
| `frontend/src/components/SpendingExpenseDialog.test.ts` | Atualiza a lista de recusados (`'1.234,56'` sai; `'12,345'` fica); acrescenta `'1.200,00'` → 1200 e `'1.234'` → `null` |
| `frontend/src/components/SpendingExpenseDialog.types.test.tsx` | A dica de parcelas aparece ao digitar `1.200,00` |

- **Controle negativo, em cada task de código.** Restaurar a expressão antiga (`parseFloat(value.replace('.', '')...)`) e o `toISOString().slice(0, 10)` num teste de cada tela e ver o teste novo **falhar** antes de seguir, com o resultado registrado em `implementation.md`. Um teste de data que passa com o defeito é o risco que o item 198 já apontava.

## 9. Validação local e gates

- **Antes do PR.** Suíte completa do frontend (`--maxWorkers=1`, sem outro vitest rodando) e `tsc --noEmit`; o agent `pr-readiness-checker` antes de abrir o PR. Não há mudança de backend, rota, auth ou dado sensível, então o `security-reviewer` não se aplica.
- **Validação local dele**, na interface e em stack isolada: no cadastro, digitar `100.50`, `1.200,00`, `1.234` (mensagem) e `0`; abrir a edição de uma despesa de R$ 1.000.000,00 e salvar sem tocar no valor; em Meus gastos, digitar `1.200,00` (a dica aparece); e, por volta das 21h às 23h59, ver o cadastro abrir com a data de hoje. Só depois dela eu peço o aval para empurrar a branch e abrir o PR.
- **Gates humanos:** merge em `dev`, promoção para `main`, deploy e tag.

## 10. Ordem de execução

Há dependência técnica: `today()` (§7) vem antes do diálogo, porque o diálogo deixa de ter a cópia dele, e `parseMoney`, `formatMoneyInput` e a mensagem (§1 a §3) vêm antes de qualquer tela. Ordem proposta, uma task por etapa e parando após cada uma: `today()` em `dates.ts` com seus testes; `parseMoney`, `formatMoneyInput` e a mensagem em `money.ts` com seus testes; Meus gastos (§6, o menor consumidor, com o teste que já existe); cadastro do grupo (§4, valor e data); edição do grupo (§5, a mais delicada, por último); e a verificação final (§9). Backend: nenhuma mudança, em nenhuma etapa.
