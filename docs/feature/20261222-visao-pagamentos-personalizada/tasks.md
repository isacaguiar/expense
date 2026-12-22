# Tasks — Visão personalizada na tela de Pagamentos

> Formato igual ao do SDD geral — ver `docs/sdd/03-tasks.md`.

Versão: 1.0 · Criado em: 20261222

Numeração: `TASK-996` a `TASK-998` (a faixa `977`–`982` é da quitação antecipada, ainda não mergeada; conferir antes do merge).

**Pré-requisito:** TASK-990 e TASK-991 de `20261222-visao-financeira-personalizada` em `dev`.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-996 | Recortar o painel de acertos de Pagamentos pelo meu conjunto, com as contagens das abas | frontend | plan.md §1, §3 | nenhum | Concluída |
| TASK-997 | Ligar o seletor de visão e o vínculo na tela de Pagamentos, com a preferência compartilhada | frontend | plan.md §2 | nenhum | Concluída |
| TASK-998 | Fechar a feature: suítes, checklist pré-PR, validação local e documentação | doc | plan.md §4 | antes do merge | Concluída |

## Critérios de aceite

- **TASK-996**: sem `scope`, `PaymentSettlementsPanel` se comporta como hoje e os testes `PaymentSettlementsPanel.*` atuais passam sem edição; com `scope` só ficam os acertos com devedor no meu conjunto ou credor igual ao usuário (CA-1 a CA-3); as contagens contam só o visível (CA-4); o recorte vem antes da repartição por `confirmedAt`; `PayableSettlementList` não é alterado.
- **TASK-997**: `Payments.tsx` monta o `scope` com o `members` que já lê e mostra o `PersonalViewToggle` acima das abas; padrão Minha visão; a escolha é a mesma da Despesas e persiste por grupo (CA-5); sem vínculo carregado, Visão do grupo e seletor desabilitado; a lista "Despesas do ciclo" e os filtros não mudam; os testes de `Payments` passam; o padrão novo é a Minha visão, então partem da Visão do grupo por um `beforeEach` (CA-6); 375 px e teclado (CA-7).
- **TASK-998**: `tsc`, `vitest` da pasta tocada e a suíte cheia do front passam (sem outra sessão rodando vitest); `pr-readiness-checker` sem pendência; o usuário valida local (desktop e 375 px, grupo com vínculo) antes do PR; `implementation.md` com o log; arquivamento em `docs/feature/concluidas/202612/` (ADR-009) só depois do merge. Gate: merge em `dev` é dele.
