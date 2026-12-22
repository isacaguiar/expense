# Bugfix — Percentual de pago mostra 100% com valor pendente

Versão: 1.0 · Criado em: 20261222 · Branch: `fix/20261222-percentual-pago-arredonda-para-100`

> Fluxo BFF — ver `docs/bugfix/README.md`. Se qualquer caixa da Triagem for marcada, este trabalho **não** é BFF: crie `docs/feature/20261222-percentual-pago-arredonda-para-100/` com `/nova-feature` e deixe aqui só um ponteiro.

## Triagem

Marque todas que se aplicam. **Qualquer marca = vai para o fluxo SDD completo, não BFF.**
Critério completo de cada caixa: `docs/bugfix/README.md`, "Quando usar o BFF".

- [ ] **Auth / autorização / dado sensível**
- [ ] **Migration ou contrato de API**
- [ ] **Causa raiz obscura / correção ampla**
- [ ] **Decisão de produto/arquitetura**

Nenhuma marcada → segue no BFF.

## 1. Problema

- **Sintoma:** os cartões "Pago" e "A pagar" mostram o percentual do total com `Math.round`. Com R$ 8,00 pendentes em R$ 13.976,62, o Pago mostra "100% do total" e o A pagar "0% do total", como se nada faltasse.
- **Reprodução:** (1) abrir Despesas de um grupo cujo ciclo tenha total R$ 13.976,62 e pendente R$ 8,00; (2) ler os dois cartões. O mesmo componente aparece no Relatório de Fechamento. Por leitura do código; falta reproduzir em tela.
- **Esperado vs. atual:** esperado: nunca "100%" no Pago enquanto houver pendência, e nunca "0%" no A pagar enquanto houver pendência. Atual: arredonda ao inteiro mais próximo.
- **Causa raiz:** `frontend/src/components/CycleTotalsCards.tsx:16-17`, `percentOf` faz `Math.round((part / total) * 100)`; usado em `:58` (Pago) e `:73` (A pagar). Consumidores: Despesas (`ExpenseManager.tsx:648`) e Relatório de Fechamento (`ClosingReportPanel.tsx:144`).

## 2. Correção

- **O que muda e por quê:** uma função nova, `utils/paymentShare.ts` (`paidPercent`, `pendingPercent`), mantém o arredondamento de hoje e só impõe o limite: o Pago nunca passa de 99% enquanto houver pendência, e o A pagar nunca mostra 0% enquanto houver pendência (mostra 1%). Comparação em centavos inteiros. Total zero continua em 0%. Sem casas decimais, para não mudar o layout. Em vez de truncar (proposta inicial), manter o `Math.round` evita alterar os testes e os valores que já estavam certos. A mesma causa estava na barra de `PendingCyclesList` (`Pago: 100% do total` com pendência), então ela usa a mesma função.
- **Arquivos tocados:** `utils/paymentShare.ts` (novo), `CycleTotalsCards.tsx`, `PendingCyclesList.tsx` e os testes `paymentShare.test.ts`, `CycleTotalsCards.test.tsx`, `PendingCyclesList.test.tsx`. Uma só causa (percentual arredondado), sem rota, API nem migration: a Triagem segue sem caixa marcada.
- **Teste de regressão:** total 13.976,62, pago 13.968,62, pendente 8,00 → Pago "99% do total", A pagar "1% do total" e barra `aria-valuenow` 99; sem pendência 100% e 0%; total zero 0%.
- **Riscos / efeitos colaterais:** muda o texto também no Relatório de Fechamento (mesmo componente). A feature `20261222-visao-financeira-personalizada` (TASK-993) toca o rótulo do primeiro cartão do mesmo arquivo, sem conflito de linha; conferir no merge.

## 3. Implementação (log)

Uma linha por verificação. Comando real + resultado obtido — não "testado" em prosa.

| Data | Comando | Resultado |
|---|---|---|
| 2026-12-22 | `cd frontend && npx tsc --noEmit` | sem erros |
| 2026-12-22 | `npx vitest run` em `paymentShare`, `CycleTotalsCards`, `PendingCyclesList`, `ClosingReportPanel` e `ExpenseManager` | 5 arquivos, 223 testes, todos passam |

## Resolução
Concluído em: 2026-12-22
Branch: fix/20261222-percentual-pago-arredonda-para-100
PR: https://github.com/isacaguiar/expense/pull/535
