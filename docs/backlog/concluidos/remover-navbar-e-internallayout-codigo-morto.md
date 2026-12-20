# Remover o `Navbar` e o `InternalLayout`, código morto do front

ID: 202
Origem: TASK-914 da feature `docs/feature/concluidas/202612/20261218-home-e-despesas-numa-pagina/` (ao trocar o link "Resumo" do `Navbar`)
Criado em: 2026-12-18
Prioridade: BAIXA
Status: Concluído

## Descrição
`frontend/src/components/Navbar.tsx` só é importado por `frontend/src/layouts/InternalLayout.tsx`, e nenhum arquivo do `src/` (nem teste) importa o `InternalLayout`: as rotas de `App.tsx` usam `GroupShellLayout` e `SimpleShellLayout`. Os dois são, portanto, código morto, de antes do menu lateral. O `Navbar` ainda aponta para `/dashboard` e `/groups`, rotas que hoje só existem como redirecionamento ou nem existem.

A feature `home-e-despesas-numa-pagina` só tirou dele o link "Resumo" (a rota `/summary` deixou de existir) e criou o `Navbar.test.tsx` para travar isso; não o removeu para não ampliar o escopo.

Proposta: apagar `Navbar.tsx`, `Navbar.test.tsx` e `InternalLayout.tsx` (conferir antes, de novo, com `grep`, que ninguém os importa).

## Por que importa
Código morto confunde quem procura "onde fica o menu" e continua entrando em buscas e em refatorações de rotas, como foi o caso aqui.

Tipo sugerido: frontend

## Resolução

Concluído em: 2026-12-20
Feature: docs/feature/20261220-remover-navbar-e-internallayout/   (migra para `docs/feature/concluidas/202612/` quando o PR mergear em `dev`, ADR-009)
Tasks: TASK-921, TASK-922, TASK-923
PRs: PR único da feature contra `dev` (número a preencher ao abrir, na TASK-923)

Nota: apagados `Navbar.tsx`, `Navbar.test.tsx` e `InternalLayout.tsx`; o `grep` voltou vazio, `tsc` e `build` limpos, suíte em 135 arquivos e 1933 testes. Os pontos 2 e 3 do item 089 eram os mesmos dois arquivos.
