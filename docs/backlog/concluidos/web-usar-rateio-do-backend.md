# Web passa a usar o contrato novo e remove o rateio de parcelas do cliente

ID: 071
Origem: item 070 (`concluidos/rateio-parcelas-no-backend.md`); `frontend/src/utils/installments.ts`
Criado em: 2026-10-06
Prioridade: ALTA
Status: Promovido para TASK-857

## Descrição
Depois que o item 070 estiver em produção, `ExpenseForm.tsx` e `ExpenseView.tsx` deixam de montar e enviar `quotas`: passam a mandar só `expense_type`, `installments`, `total_value` e `date_payment`, e o backend gera as parcelas. Remover `frontend/src/utils/installments.ts` (`buildInstallmentQuotas`, `addMonthsClamped`) e o `perPersonValue()` de `ExpenseView.tsx:116`, passando a exibir o `value_per_person` que o `show()` devolve por parcela. Ajustar `ExpenseForm.test.tsx` e `ExpenseView.test.tsx`, que hoje cobrem o rateio por teste de componente; a cobertura da regra passa a ser a do PHPUnit do item 070.

**Efeito visível a antecipar (achado na promoção do 070):** o `perPersonValue()` do web arredonda com `Math.round((v / n) * 100) / 100` sobre ponto flutuante, e o `round()` do PHP trata o meio centavo como o decimal exige. Em 11.687 de 1.600.008 combinações (0,73%) de valor de R$ 0,00 a R$ 2.000,00 com 1 a 8 pagadores, o PHP dá 1 centavo a mais (ex.: R$ 0,29 ÷ 2 → web 0,14, PHP 0,15). Ao trocar para o `value_per_person` da API, alguns valores por pessoa na tela de detalhe da despesa mudam 1 centavo e passam a bater com o `valuePerPerson` do resumo, que já usa o PHP. É a correção esperada, e os testes de `ExpenseView` que fixam valores de meio centavo precisam ser ajustados. Detalhe em `docs/feature/concluidas/202610/20261008-rateio-parcelas-no-backend/plan.md` §5.

Ordem: depende do 070 **em produção** (merge e deploy do backend primeiro, gates humanos). É a segunda etapa da trilha do app na Google Play (**070 → 071 → 074**). Abas antigas do navegador, com o bundle anterior em cache, continuam mandando `quotas` e seguem funcionando, porque o backend mantém o comportamento atual quando elas vêm.

## Por que importa
Simplifica o web e tira a regra de parcelas de dois lugares. E, principalmente, prova o contrato novo em produção com um cliente já maduro antes de o app Flutter (item 074) depender dele: se algo diverge, o problema aparece no web, que se corrige com um deploy, e não numa versão do app já distribuída pela loja.

Tipo sugerido: frontend

## Resolução
Concluído em: 2026-12-17
Feature: docs/feature/concluidas/202612/20261215-web-usa-rateio-do-backend/   (hoje a pasta está em `docs/feature/20261215-web-usa-rateio-do-backend/`; ela migra para lá quando o PR da feature mergear em `dev`, ADR-009)
Tasks: TASK-857 a TASK-871
PRs: a preencher na TASK-871, quando o PR único contra `dev` for aberto

Entregue como descrito: o web não monta nem envia mais `quotas`, no cadastro (TASK-859) nem na edição (TASK-860). `frontend/src/utils/installments.ts` (`buildInstallmentQuotas`, `addMonthsClamped`) foi removido (TASK-864) e o `perPersonValue()` do `ExpenseView.tsx` também (TASK-862). O valor por pessoa vem do `value_per_person` da API, por parcela e, o que o item não previa, também no nível da despesa (`show()`, TASK-858, decisão D4-B). O web guarda só um fallback em centavos inteiros (`valuePerPerson.ts`, TASK-861), usado quando a resposta não traz o campo (a janela entre o deploy do web e o do backend); ele foi conferido contra o `round()` do PHP em 1.600.008 combinações, com 0 divergências. A dica de parcelas de Meus gastos passou a usar `installmentPreview.ts` (TASK-863).

Mudança de comportamento que o item não listava (D8 do specify): na edição o web manda `expense_type` e `installments` só quando mudaram. Editar só a descrição não regenera mais as quotas, e o 422 que o web antigo recebia ao editar uma À Vista (reproduzido na TASK-857) deixa de acontecer. O efeito visível antecipado no item apareceu na validação local: R$ 0,29 com 2 pagadores mostra R$ 0,15 (a conta antiga do web dava 0,14; ela divergia do PHP em 11.687 das 1.600.008 combinações, 0,73%) e passa a bater com o resumo.

Documentos: o ADR-010 ganhou a seção `## Atualizações` e os 19 documentos concluídos que citavam o rateio do cliente ganharam uma nota datada de 2026-12-17, sem reescrever o histórico (TASK-866 e TASK-867). Verificação: suítes completas (backend 2.391 testes, frontend 1.890) e validação local pela tela, aprovada pelo usuário em 2026-12-17 (TASK-868 e TASK-869); os comandos e resultados estão em `implementation.md` da feature.

Desdobramentos: no item 074 o pré-requisito 071 deixa de estar aberto (nota na linha 35 do item), mas só conta como cumprido "em produção" depois do merge em `dev`, da promoção para `main` e do deploy, que são gates do usuário. Os itens 077, 078, 079 e 184, que também tocam parcelas, são de backend e ficaram fora (D2).
