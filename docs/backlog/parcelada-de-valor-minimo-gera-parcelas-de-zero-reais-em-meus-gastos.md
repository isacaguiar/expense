# Parcelada de valor mínimo gera parcelas de R$ 0,00 em Meus gastos

ID: 184
Origem: revisão de segurança (`security-reviewer`) da TASK-815 da feature `docs/feature/concluidas/202612/20261213-meus-gastos-tipo-de-despesa/` (achado 3, informativo); `backend/app/Http/Requests/PersonalExpenseRequest.php` (`amount`) e `backend/app/Support/InstallmentSchedule.php` (`build`).
Criado em: 2026-12-14
Prioridade: BAIXA
Status: Aberto

## Descrição
No lançamento individual Parcelada, o `amount` é o **total** e só exige `gt:0` (mínimo R$ 0,01). Com um total menor que o número de parcelas em centavos (por exemplo R$ 0,01 em 3 parcelas), o rateio de `InstallmentSchedule::build` dá `intdiv` = 0 e o resto vai na última: as parcelas 1 e 2 saem de R$ 0,00 e a 3 de R$ 0,01. A lista mostra "Parcelada 1/3 · R$ 0,00". Não há erro nem dado de outro usuário em jogo; é só um lançamento sem sentido que o formulário aceita.

## Por que importa
Lançamento com parcela zerada polui o extrato do mês e o total por categoria sem avisar quem digitou.

## Decisões em aberto
A fechar no specify, se o item for promovido.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Como barrar | A) na Parcelada, exigir total em centavos >= nº de parcelas (cada parcela >= R$ 0,01), com a mensagem no campo `amount`<br>B) deixar como está | **A** | Uma regra só no `PersonalExpenseRequest` (`withValidator`, junto de `InstallmentSchedule::fits`), sem tocar no grupo. |
| D2 | Mesmo ajuste no diálogo | A) validar no `validateSpendingForm` com a mesma mensagem<br>B) só o servidor | **A** | O diálogo já mostra "n parcelas de R$ X"; avisar antes do envio evita o 422. |

## Riscos a vigiar
- Não mudar `InstallmentSchedule` nem `ExpenseController`: a regra dos grupos tem de seguir intacta (pedido do usuário na feature).
- Teste do limite: total = nº de parcelas em centavos passa; um centavo a menos recusa. Lançamentos antigos com parcela zerada continuam abrindo (a regra vale só para criar).

Tipo sugerido: backend (com ajuste de validação no frontend)
