# Tasks — Remover Navbar e InternalLayout (código morto)

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks").

Versão: 1.0 · Criado em: 20261220

**Status: aprovado por ele em 2026-12-20; TASK-921, 922 e 923 concluídas (aguardando push e PR único, com o OK dele).** Estas tasks assumem o `specify.md` v1.0 e o `plan.md` v1.0, ambos aprovados por ele em 2026-12-20 (D1: opção A).

Escopo: só `frontend/` (remoção de 3 arquivos) e documentação do backlog. Nenhuma task toca `backend/`, migration, contrato da API, `App.tsx` ou `00-constitution.md`.

**Numeração.** TASK-921 em diante: a maior já usada em `docs/` da `origin/dev` é a TASK-920 (feature `home-e-despesas-numa-pagina`), e `git worktree list` mostra só o checkout principal e este.

**Regras de execução.**
- **Parar após cada task e perguntar ao usuário se segue** (último parágrafo da mensagem de fechamento da task).
- **Desvio aprovado por ele da regra "teste primeiro/RED/mutação" (plan §1):** a TASK-921 só remove código sem consumidor. A proteção é o `grep` vazio, o `tsc`, o `vite build` e a suíte cheia com a contagem exata. O `implementation.md` registra isso.
- Commits só na branch `feature/20261220-remover-navbar-e-internallayout`; **nada é empurrado e nenhum PR é aberto sem aprovação dele**; um PR único contra `dev` no fim, e o merge é dele.
- Ambiente: o worktree não tem `frontend/node_modules`; criar uma junção para o do checkout principal (git-ignorado) e removê-la com `[System.IO.Directory]::Delete` no fim, nunca `rm -rf`. Suíte cheia com `npx vitest run --maxWorkers=1` (cerca de 770 s).
- Arquivos `.tsx` e `.ts` em LF; docs em CRLF.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-921 | Apagar `Navbar.tsx`, `Navbar.test.tsx` e `InternalLayout.tsx` | frontend | plan.md §1, §2 | nenhum | Concluída |
| TASK-922 | Fechar o item 202 do backlog e anotar no item 089 que os pontos 2 e 3 foram resolvidos | doc | plan.md §3 | nenhum | Concluída (critério 5 pendente: ver implementation.md) |
| TASK-923 | Fechar a feature: `pr-readiness-checker`, validação local dele e PR único | frontend | plan.md §1, §4 | antes do merge (validação local dele; o merge é dele) | Concluída (PR a abrir com o OK dele) |

## Critérios de aceite

- **TASK-921**:
  1. Antes de apagar, `grep -rnE "Navbar|InternalLayout" frontend/src` lista só os 3 arquivos; depois de apagar, volta vazio.
  2. Os 3 arquivos não existem mais, e o `git diff --stat` da task lista só eles (3 remoções), sem `App.tsx` nem `App.test.tsx`.
  3. `npx tsc --noEmit` sai sem erro e `npm run build` (vite) conclui.
  4. A suíte cheia (`npx vitest run --maxWorkers=1`) passa com **135 arquivos e 1933 testes**; se a contagem divergir, a task para e investiga.
  5. Os testes do redirecionamento `/dashboard` em `App.test.tsx` passam sem edição.
- **TASK-922**:
  1. O item 202 tem a seção "Resolução" (data, feature, task, PR) e está em `docs/backlog/concluidos/`; não existe mais em `docs/backlog/`.
  2. No `docs/backlog/README.md`, a linha 202 sai do "Índice" e aparece em "Itens concluídos", apontando para `concluidos/`.
  3. O item 089 segue `Status: Aberto`, com uma nota no topo dizendo que os pontos 2 e 3 foram resolvidos por esta feature e que resta o ponto 1 (rota `GET /api/dashboard`); a linha dele no README descreve só a rota.
  4. Nenhum link relativo dos dois arquivos quebra (conferir com `grep` os caminhos citados).
  5. `node scripts/sync-backlog-board.mjs` (simulação, só lê) roda sem erro e mostra o 202 como "a fechar" e nenhuma mudança para o 089.
- **TASK-923**:
  1. `pr-readiness-checker` sem bloqueios sobre a branch completa.
  2. Varredura do diff por credenciais, sem achados (repositório público).
  3. Ele valida localmente no Chrome: entra no app, navega pelos menus (dentro e fora de um grupo), abre `/dashboard` e cai no Painel, sem erro no console. Um "siga" solto não conta como validação.
  4. Ambiente de teste desmontado (junções removidas, portas livres) e PR único aberto contra `dev` **só depois da aprovação dele**; o merge é dele.
