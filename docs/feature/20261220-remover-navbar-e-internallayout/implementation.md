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
