# Plan — Remover Navbar e InternalLayout (código morto)

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261220

---

## 1. Apagar os três arquivos (specify §2.1, §2.2, §2.3 · R1, R2, R4)

- **O que muda:** `git rm` de `frontend/src/components/Navbar.tsx`, `frontend/src/components/Navbar.test.tsx` e `frontend/src/layouts/InternalLayout.tsx`, numa única task e num único commit. Os três só fazem sentido juntos: o `InternalLayout` é o único importador do `Navbar`, e o teste só existe para o `Navbar`. Apagar em partes deixaria um commit intermediário que não compila (`Navbar` removido com o `InternalLayout` ainda importando-o) ou um teste órfão.
- **Conferência antes de apagar:** repetir `grep -rnE "Navbar|InternalLayout" frontend/src` e exigir que só os três arquivos apareçam. É a garantia do R1 e fica registrada no `implementation.md`.
- **Por que não há "teste primeiro" nem checagem por mutação:** esta task remove código sem consumidor, e não há comportamento novo para travar com um teste vermelho. A rede de proteção é outra: o `tsc --noEmit` falha se algum import escapou ao `grep` (por exemplo um `import()` dinâmico ou um alias), e o `vite build` falha se o bundle ainda procurar os arquivos. Para provar que essa rede enxerga o problema, a task faz o inverso da mutação antes de apagar: mostra que o `tsc` hoje passa e que, depois de apagar, continua passando; e como controle, o `grep` por `Navbar|InternalLayout` em `frontend/src` volta vazio. Esta é uma adaptação consciente da regra "RED executado" do projeto, e fica explícita no `implementation.md`.
- **Validação:** `npx tsc --noEmit` limpo; `npm run build` (vite) concluindo; suíte completa `npx vitest run --maxWorkers=1` (em 1 worker por falta de memória, cerca de 770 s) com a contagem esperada de 135 arquivos e 1933 testes, ou seja, só os 2 testes do `Navbar` a menos. Se a contagem divergir disso, a task para e investiga em vez de aceitar.
- **Por que não manter o `Navbar.test.tsx`:** ele importa `./Navbar`, que deixa de existir. O que ele travava ("Despesas" para `/expenses`, sem link "Resumo") já é coberto pelos menus em uso (`Sidebar`, `MobileNavDrawer`, `GroupShellLayout`, `SimpleShellLayout`) e pelo `App.test.tsx`.

## 2. O redirecionamento `/dashboard` fica intocado (specify R3)

- **Decisão:** nenhuma mudança em `App.tsx`. O `<Route path="/dashboard" element={<Navigate to="/painel" replace />} />` (`App.tsx:70`) e os testes que o cobrem (`App.test.tsx:55`, `:69` e `:84`, via `it.each(['/meus-grupos', '/dashboard'])`) continuam como estão.
- **Como o plano garante:** esses testes rodam na suíte completa da tarefa 1 e precisam passar sem edição. O `git diff` da feature não pode listar `App.tsx` nem `App.test.tsx`. Isso entra como critério de aceite.

## 3. Documentação do backlog (specify R5 e D1, opção A)

- **Item 202:** acrescentar a seção "Resolução" (data, feature, task, PR) e mover o arquivo de `docs/backlog/` para `docs/backlog/concluidos/`, como pede o passo de fechamento do `/promover-backlog`. Na tabela de `docs/backlog/README.md`, tirar a linha 202 do "Índice" e pô-la em "Itens concluídos". Isso vai no PR da feature, não no PR de arquivamento (lição de features anteriores: o item fica aberto por um PR inteiro se for deixado para o arquivamento).
- **Item 089 (opção A):** manter `Status: Aberto` e acrescentar, no arquivo e na linha do README, uma nota curta de que os pontos 2 e 3 (`Navbar` e `InternalLayout`) foram resolvidos pela feature `20261220-remover-navbar-e-internallayout` e que resta só o ponto 1 (rota `GET /api/dashboard`, decisão D2). A linha do README deixa de dizer "`Navbar.tsx` e `InternalLayout.tsx` são código morto" e passa a descrever só a rota. A decisão D1 do 089 fica registrada como cumprida. O texto antigo do ponto 2 e 3 permanece no corpo do arquivo como histórico, com a nota por cima, em vez de ser reescrito.
- **Fora disto:** não corrigir o `/meus-grupos` desatualizado no texto do 089 (specify §3), e não mexer em `docs/sdd/01-specify.md` nem `02-plan.md` (baselines, ADR-002).
- **Ordem do status:** na aprovação do `tasks.md`, o `Status` do 202 passa a `Promovido para TASK-xxx` (regra do skill). Ao fim da execução vira a seção "Resolução" e o arquivo é movido.

## 4. Board do GitHub (ADR-012, fora do código)

- A issue #512 (`[BL-202]`) deve fechar quando o 202 sair do índice. O sync é manual: depois que o PR da feature mergear em `dev`, rodar a simulação `node scripts/sync-backlog-board.mjs` num checkout atualizado de `dev` e mostrar o resultado. O `--apply` escreve em issue de repositório público e só roda com a sua aprovação. Antes de repetir um `--apply`, conferir com `gh issue list --search` para não duplicar.
- O 089 continua `Aberto`, então a issue dele não fecha. O sync deve mostrar apenas o 202 como "a fechar".

## N. Ordem de execução

Sem dependência técnica entre os itens: o §1 é o único com código e vem primeiro. O §3 (docs do backlog) vem depois dele, porque a "Resolução" cita a task concluída e os PRs. O §2 é só uma conferência dentro da validação do §1. O §4 só acontece depois do merge em `dev`.

Como é uma única mudança de código, deve caber em uma task de frontend e uma de documentação (a segunda pode ficar junto com o fechamento da feature). O `tasks.md` define essa divisão.
