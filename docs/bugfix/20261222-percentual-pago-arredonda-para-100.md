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

- **O que muda e por quê:** `percentOf` passa a truncar em vez de arredondar quando sobra pendência: o Pago nunca passa de 99% enquanto `pending > 0`, e o A pagar mostra "menos de 1%" quando há pendência abaixo de 1%. Total zero continua em 0%. Sem casas decimais novas, para não mudar o layout (proposta; se preferir uma casa decimal, é o único ponto a decidir).
- **Arquivos tocados:** `CycleTotalsCards.tsx` e `CycleTotalsCards.test.tsx` (e os testes que citarem o texto, se houver).
- **Teste de regressão:** total 13.976,62, pago 13.968,62, pendente 8,00 → Pago "99%" e A pagar "menos de 1%"; sem pendência → 100% e 0%; total zero → 0%.
- **Riscos / efeitos colaterais:** muda o texto também no Relatório de Fechamento. Não é a feature `20261222-visao-financeira-personalizada` (esta só rotula o cartão do total; a TASK-993 toca o mesmo arquivo, sem conflito de linha, mas conferir no merge).

## 3. Implementação (log)

Uma linha por verificação. Comando real + resultado obtido — não "testado" em prosa.

| Data | Comando | Resultado |
|---|---|---|
| <AAAA-MM-DD> | <ex.: `cd frontend && npx tsc --noEmit`> | <ex.: sem erros> |
