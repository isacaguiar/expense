# Tasks — Correções de auth e despesas

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks"). Último ID usado no projeto: TASK-1008 (`docs/feature/concluidas/202612/20261222-update-despesa-confere-ciclo-fechado/`). Reconfirmar a numeração se outra feature em andamento reservar IDs antes do início.

Versão: 1.0 · Criado em: 20261223

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-1009 | Restringir `stopRecurrence` ao criador ou credor e recusar despesa excluída (BL-126), com os testes | backend | plan.md §1 | nenhum | Concluída |
| TASK-1010 | Esconder "Remover despesa fixa" de quem não é dono da despesa (BL-126), com o teste | frontend | plan.md §1 | nenhum | Concluída |
| TASK-1011 | Codificar o e-mail nos links de recuperação de senha e de convite com `http_build_query` (BL-121), com os testes | backend | plan.md §2 | nenhum | Concluída |
| TASK-1012 | Responder 401 no login de conta sem senha (BL-134), com os testes | backend | plan.md §3 | nenhum | Concluída |
| TASK-1013 | Recusar com 422 `payers` e `user_payer_id` malformados no `store()` (BL-125), com os testes | backend | plan.md §4 | nenhum | Concluída |
| TASK-1014 | Migrar o `LoginPage` para `setSession` e parar de gravar `refreshToken` (BL-046), com o teste | frontend | plan.md §5 | nenhum | Concluída |
| TASK-1015 | Registrar no `Notifier::expensePaid` que o devedor que saiu continua sendo avisado (BL-127) | backend | plan.md §6 | nenhum | Concluída |
| TASK-1016 | Revisar a segurança das mudanças de backend (`security-reviewer`) e corrigir os achados críticos e altos | backend | plan.md §7 | antes do merge (rotas de login, convite e despesa) | Concluída |
| TASK-1017 | Fechar as issues #447, #451, #452, #453, #458 e #381 com o motivo, depois do merge | doc | plan.md §6 e §7 | antes: aprovação humana (escreve em repositório público) | Concluída |

## Critérios de aceite

- **TASK-1009**: `ExpenseControllerStopRecurrenceTest` ganha: membro que não é criador nem credor recebe 403 e `fixed_recurrence_ends_at` não muda; despesa com `deleted = true` recebe 404; o credor que não é criador recebe 200 e a data é gravada. Os cinco testes atuais passam **sem edição**. `FormerMemberSecurityReviewTest` e `MemberExitBlockersTest` verdes. `./vendor/bin/pint --test` limpo.
- **TASK-1010**: o botão "Remover despesa fixa" só renderiza quando `exp.isFixed && cycleIsEditable && isOwner(exp)`; o teste do frontend cobre os dois casos (dono vê e remove, não dono não vê) e o teste atual de remoção segue verde com o usuário atual como dono. `npx tsc --noEmit` e `vite build` sem erro. Entra no mesmo PR da TASK-1009.
- **TASK-1011**: dois testes de backend, um por ponto (`InvitationController` e `UserInvitedMail`), com e-mail `nome+tag@exemplo.com`: o link gerado, lido com `parse_str`, devolve o e-mail original e o token intacto. Os testes de e-mail atuais seguem verdes. Antes da correção o teste falha (mostrado no `implementation.md`).
- **TASK-1012**: `AuthControllerLoginNullPasswordTest` (novo) cobre: conta com `password = null` e qualquer senha, 401 com corpo `{"error": "Não autorizado"}`; conta com senha e senha errada, 401 com **corpo idêntico**; conta com senha e senha certa, 200. `AuthControllerLogin*` existentes verdes. Antes da correção o primeiro caso dá 500 (mostrado no `implementation.md`).
- **TASK-1013**: testes de `store()` com `payers: [[<id>]]`, `payers` não numérico e `user_payer_id` como array: 422, não 500; payload válido segue 201. O `implementation.md` registra se `user_payer_id` como array realmente derrubava o `store()`. Antes da correção o caso de `payers` aninhado dá 500.
- **TASK-1014**: `LoginPage.tsx` chama `setSession(data)` e não chama mais `localStorage.setItem('refreshToken', …)`; `session.ts` com o comentário atualizado; o teste de `LoginPage.test.tsx` confere `accessToken` gravado e `refreshToken` igual a `null` depois do login. **Não** há limpeza de `refreshToken` já existente (decisão do usuário em 2026-12-23). `npx tsc --noEmit` e `vite build` sem erro.
- **TASK-1015**: `git diff` mostra só um comentário em `Notifier::expensePaid` (mais o registro no `implementation.md`); nenhum teste muda e `NotifierTriggersTest` segue verde.
- **TASK-1016**: relatório do `security-reviewer` sobre as TASK-1009, 1011, 1012 e 1013 com zero crítico e alto (ou corrigidos), e aprovação humana da revisão antes do merge.
- **TASK-1017**: depois do PR mergeado em `dev`, o usuário aprova a lista; cada issue fecha com um comentário que cita o PR (BL-127 cita a decisão D3-A, sem código). `gh issue list --label backlog --state open` não traz mais nenhuma das seis.

## Dependências

- **TASK-1010 junto da TASK-1009**: mesmo PR; o backend sozinho deixa o botão visível para quem leva 403 (`plan.md` §1).
- **TASK-1016 depois de 1009, 1011, 1012 e 1013**: revisa o código já pronto.
- **TASK-1017 por último**, depois do merge.
- As demais (1011 a 1015) são independentes entre si e podem sair em qualquer ordem; a ordem da tabela é severidade e depois esforço (`plan.md` §7).
