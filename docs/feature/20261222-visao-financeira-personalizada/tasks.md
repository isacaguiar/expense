# Tasks — Visão financeira personalizada

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks").

Versão: 1.1 · Criado em: 20261222

Numeração: `TASK-990` a `TASK-997` (a faixa `977`–`982` está em uso pela feature de quitação antecipada, ainda não mergeada; plan §8).

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-990 | Criar as funções puras do meu conjunto (escopo, recorte, total e detalhe em centavos) | frontend | plan.md §1, §2 | nenhum | Pendente |
| TASK-991 | Ler o vínculo em Despesas e adicionar o seletor Minha visão / Visão do grupo no painel lateral | frontend | plan.md §1, §3 | nenhum | Pendente |
| TASK-992 | Mostrar "Meu total a pagar" com detalhe por pessoa na Minha visão | frontend | plan.md §4 | nenhum | Pendente |
| TASK-993 | Rotular o primeiro cartão como "Total de despesas do grupo" | frontend | plan.md §4 | nenhum | Pendente |
| TASK-994 | Filtrar a lista a partir de "Meu total a pagar" (opcional) | frontend | plan.md §5 | nenhum | Pendente |
| TASK-996 | Recortar o painel de acertos de Pagamentos pelo meu conjunto, com as contagens das abas | frontend | plan.md §5.1 | nenhum | Pendente |
| TASK-997 | Ligar o seletor de visão e o vínculo na tela de Pagamentos, com a preferência compartilhada | frontend | plan.md §5.1 | nenhum | Pendente |
| TASK-995 | Fechar a feature: suítes, checklist pré-PR, validação local e documentação | doc | plan.md §6, §7 | antes do merge | Pendente |

## Critérios de aceite

- **TASK-990**: `personalScope.test.ts` cobre CA-1, CA-2 (210 + 90 + 50 = 350), CA-3, CA-7, CA-8, CA-12, o caso de centavos (0,10 + 0,20 = 0,30) e `awaiting_acceptance` pendente; nenhuma função altera o argumento; `npx tsc --noEmit` e `vitest` do arquivo passam. Sem tela alterada.
- **TASK-991**: o estado e o seletor saem como `usePersonalView` e `PersonalViewToggle` reutilizáveis (plan §5.1); Despesas abre em Minha visão quando o vínculo carregou e em Visão do grupo enquanto não (CA-10); o seletor é operável por teclado e diz o estado em texto (CA-14); a escolha persiste por grupo (CA-9), e valor inválido no `localStorage` não quebra a tela; a Visão do grupo é idêntica à de hoje (CA-4); `Payments.test.tsx` segue verde sem edição.
- **TASK-992**: na Minha visão aparece "Meu total a pagar" com o valor da soma de TASK-990; o detalhe expande por teclado (`aria-expanded`) e a soma das linhas é igual ao total (R10); a legenda "Inclui quem paga por você" só aparece com vínculo; o estado vazio de R12 aparece sem valores; em 375 px não há rolagem horizontal (CA-13); um acerto quitado muda o total após `reload` (CA-11).
- **TASK-993**: o cartão diz "Total de despesas do grupo" na Despesas e no Relatório de Fechamento; nenhum valor dos três cartões muda (CA-5); testes que citavam o texto antigo atualizados.
- **TASK-994**: tocar em "Meu total a pagar" aplica Devedores = meu conjunto e Status = Pendentes e mostra o chip; o chip desfaz; totais e painel não mudam (CA-6); a lista mostra só despesas em que alguém do conjunto é devedor e que estão pendentes.
- **TASK-996**: sem `scope`, `PaymentSettlementsPanel` se comporta como hoje e os testes `PaymentSettlementsPanel.*` atuais passam sem edição; com `scope`, só ficam os acertos com devedor no meu conjunto ou credor igual ao usuário (CA-15 a CA-17); "Valores a pagar (N)" e "Valores pagos (N)" contam só o visível; o recorte vem antes da repartição por `confirmedAt`; `PayableSettlementList` não é alterado.
- **TASK-997**: `Payments.tsx` monta o `scope` com o `members` que já lê e mostra o `PersonalViewToggle` acima das abas; o padrão é Minha visão; a escolha é a mesma de Despesas e persiste por grupo (CA-18); sem vínculo carregado, Visão do grupo e seletor desabilitado; a lista "Despesas do ciclo" e os filtros não mudam (R13); `Payments.test.tsx` atual passa sem edição.
- **TASK-995**: `tsc`, `vitest` da pasta tocada e a suíte cheia do front passam (sem outra sessão rodando vitest); `pr-readiness-checker` sem pendência; o usuário valida local (desktop e 375 px, grupo com vínculo) antes do PR; `implementation.md` com o log; manual atualizado, se existir; arquivamento em `docs/feature/concluidas/202612/` (ADR-009) só depois do merge. Gate: merge em `dev` é dele.
