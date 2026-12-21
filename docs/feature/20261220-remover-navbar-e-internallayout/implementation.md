# Implementation — Remover Navbar e InternalLayout (código morto)

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261220

---

## 1. Desvios do fluxo padrão (se houver)

A feature segue `04-implementation.md`. Desvio:

- **TASK-921:** sem teste primeiro, sem RED e sem mutação (aprovado por ele em 2026-12-20, plan §1). A task só remove código sem consumidor, e não há comportamento novo para travar. A proteção é o `grep` vazio, o `tsc`, o `vite build` e a suíte cheia com a contagem exata.

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-921 | Concluída | 2026-12-20 | Claude | `git grep -nE "Navbar|InternalLayout" -- src` antes: só `Navbar.test.tsx`, `Navbar.tsx` e `InternalLayout.tsx`; `npx tsc --noEmit` antes: exit 0; `git rm` dos 3 arquivos (72 remoções, 3 arquivos); o mesmo `grep` depois: sem resultado (exit 1); `npx tsc --noEmit`: exit 0; `npm run build`: `built in 17.09s`, exit 0; `npx vitest run --maxWorkers=1`: **135 arquivos, 1933 testes passando** (712 s), a contagem prevista (136/1935 menos o `Navbar.test.tsx` e seus 2 testes). `App.tsx` e `App.test.tsx` fora do diff, então os testes do redirecionamento `/dashboard` rodaram sem edição. | Sem RED/mutação, ver §1. Os `Not implemented: navigation to another Document` do log são do jsdom e já existiam. |
| TASK-922 | Concluída (critério 5 pendente) | 2026-12-20 | Claude | `git mv` do item 202 para `docs/backlog/concluidos/` com a seção "Resolução"; README: linha 202 saiu do Índice e entrou em "Itens concluídos", linha 089 passou a descrever só a rota; nota de atualização no topo do 089 (`Status` segue `Aberto`); `git diff --cached --stat`: 3 arquivos, 14 inserções e 3 remoções; `Test-Path` do arquivo novo True e do antigo False; nenhum link relativo `.md` nos dois arquivos. **`node scripts/sync-backlog-board.mjs` (simulação) não rodou: `error connecting to api.github.com`, também com `gh api rate_limit`, ou seja, a máquina estava sem acesso ao GitHub.** | Critério 5 não verificado. Plan §4 já manda rodar a simulação depois do merge em `dev`; repetir lá. A linha "PRs" da Resolução do 202 diz que o número é preenchido na TASK-923. O 089 teve o título da linha do README alterado, então a simulação pode listá-lo como "a atualizar" (só o título da issue), e isso deve ser conferido. |
| TASK-923 | Concluída (PR pendente do OK dele) | 2026-12-20 | Claude | `pr-readiness-checker` na branch: "pronto para abrir PR", 0 bloqueios, 7 verificações ok (rastreabilidade, `implementation.md`, `tasks.md`, backlog, nenhuma menção restante em `frontend/src`, `App.tsx` e `backend/` fora do diff contra `origin/dev`, sem segredos); varredura de credenciais nas linhas adicionadas de `git diff origin/dev...HEAD` (10 arquivos, 179 inserções, 75 remoções): nada. Validação local no Chrome dele (stack isolada: MySQL 3307, backend 8001, Vite 3001): fora do grupo o menu tem Painel, Meus gastos, Despesas, Pagamentos, Participantes e Relatórios; dentro do grupo 1 os mesmos 6 itens apontando para `/groups/1/...`; drawer móvel igual, mais Configurações e Sair; sem "Home" em nenhum; `/app/dashboard` cai em `/app/painel`; `/app/groups/1/summary` cai em Despesas; Despesas, Pagamentos, Participantes e Relatórios abrem com 0 alertas; console sem erros. **Aprovada por ele ("aprovo", 2026-12-20).** | Desktop largo não medido (viewport do Chrome fixo em ~639 px); a remoção só apaga arquivos sem consumidor, sem layout novo. Ambiente de teste desmontado depois do aval. Critério 5 da TASK-922 (simulação do board) segue para depois do merge em `dev`. PR: número a preencher na "Resolução" do item 202 ao abrir. |
