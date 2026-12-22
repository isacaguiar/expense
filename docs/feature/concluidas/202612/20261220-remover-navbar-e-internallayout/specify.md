# Specify — Remover Navbar e InternalLayout (código morto)

> Feature: apagar o `Navbar` e o `InternalLayout`, que nenhuma tela usa mais, junto com o teste do `Navbar`. Origem: item 202 do backlog (achado na TASK-914 da feature `home-e-despesas-numa-pagina`); absorve os pontos 2 e 3 do item 089.

Versão: 1.0 · Criado em: 20261220

---

## 1. Problema

O front tem dois arquivos de antes do menu lateral que ninguém renderiza: `Navbar` (barra superior com links "Dashboard", "Grupos", "Despesas" e "Sair") e `InternalLayout` (o layout que a monta). Hoje os shells em uso são `GroupShellLayout` e `SimpleShellLayout`.

Custos de deixar como está:

- Confundem quem lê o código à procura da navegação real. O `Navbar` ainda aponta para `/dashboard` e `/groups`, que hoje só existem como redirecionamento ou nem existem como tela.
- Já geraram trabalho sem retorno: a feature `home-e-despesas-numa-pagina` precisou editar o `Navbar` (tirar o link "Resumo") e criar `Navbar.test.tsx` só para travar um componente que não aparece em nenhuma rota.
- O item 089 do backlog já registrava os dois como código morto desde 2026-10-22 (pontos 2 e 3), e a decisão D1 dele recomenda apagar. Nunca foi executado porque vinha junto com a rota de backend (ponto 1), que é outra natureza de risco.

## 2. Achados confirmados

Conferidos no código atual (`dev` em `3259ab7d30`), com `grep -rnE "Navbar|InternalLayout" frontend/src`.

### 2.1 `Navbar.tsx` só é importado pelo `InternalLayout`

`frontend/src/components/Navbar.tsx` (30 linhas) é importado em um único lugar: `frontend/src/layouts/InternalLayout.tsx:3`. Os únicos arquivos de `frontend/src` que mencionam o nome são ele, o `InternalLayout.tsx` e `Navbar.test.tsx`.

### 2.2 Nenhum arquivo importa o `InternalLayout`

`frontend/src/layouts/InternalLayout.tsx` (16 linhas) não é importado por nenhum arquivo de `src/`, nem por teste, nem por `App.tsx`, que monta as rotas com `GroupShellLayout` e `SimpleShellLayout`.

### 2.3 `Navbar.test.tsx` só exercita o `Navbar`

`frontend/src/components/Navbar.test.tsx` (26 linhas, 2 testes) foi criado na TASK-914. Ele renderiza só o `Navbar`, então sai junto com ele. Remover o teste não afrouxa cobertura de nada em uso: o comportamento real ("sem link Resumo", `/summary` redirecionando) já é coberto pelos testes de `Sidebar`, `MobileNavDrawer`, `GroupShellLayout`, `SimpleShellLayout` e `App.test.tsx`.

### 2.4 Menções fora do código são só texto de documentação

Os docs que citam os dois nomes são histórico ou backlog: `docs/sdd/01-specify.md:126` e `docs/sdd/02-plan.md:50` (baselines, descrevem o app como era e o plano de migração superado pelo ADR-010), os itens 089 e 202 do backlog, e features já arquivadas. Nenhum é regra viva.

## 2.5 Requisitos

| # | Requisito |
|---|---|
| R1 | Apagar `frontend/src/components/Navbar.tsx`, `frontend/src/components/Navbar.test.tsx` e `frontend/src/layouts/InternalLayout.tsx`, depois de repetir o `grep` na hora da task e confirmar que ninguém os importa. |
| R2 | Nenhuma mudança de comportamento: nenhuma rota, tela ou menu em uso é tocado. A remoção não edita nenhum teste existente além de apagar o `Navbar.test.tsx`. |
| R3 | O redirecionamento `/dashboard` → `/painel` (`App.tsx:70`) e o teste dele ficam (regra R1 do item 089: links antigos e favoritos). |
| R4 | `tsc --noEmit` limpo e suíte do front verde. A contagem esperada cai em 1 arquivo e 2 testes (de 136/1935 para 135/1933), e a feature confirma isso em vez de assumir. |
| R5 | Fechar o item 202 (seção "Resolução" e movê-lo para `docs/backlog/concluidos/`) e registrar no item 089 que os pontos 2 e 3 dele foram resolvidos aqui. Ver a decisão D1. |

## 2.6 Decisão em aberto

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | O que fazer com o item 089, que contém estes mesmos dois pontos mais a rota `GET /api/dashboard` | A) Manter o 089 aberto, só com uma nota de que os pontos 2 e 3 foram resolvidos por esta feature (resta o ponto 1, backend)<br>B) Agrupar o 089 inteiro nesta feature<br>C) Não mexer no 089 | **A** | A é o caminho curto e deixa o 089 fiel ao que sobra. B traz remover uma rota autenticada, que é quebra de contrato (Constitution §4.1) e pede conferir logs de acesso antes: outro risco, outra revisão de segurança, e viraria uma feature de backend. C deixaria o 089 afirmando um código morto que já não existe. |

## 3. Fora de escopo desta feature

- O ponto 1 do item 089, a rota `GET /api/dashboard` e `AuthController::dashboard()` (backend). Segue no 089.
- O redirecionamento web `/dashboard` → `/painel` e o teste dele (R3).
- Corrigir o texto do item 089, que ainda cita `/meus-grupos` como destino do redirecionamento (hoje é `/painel`). É erro de documentação do backlog, sem efeito no código.
- Editar os baselines `docs/sdd/01-specify.md` e `docs/sdd/02-plan.md` (ADR-002) e as features arquivadas: são histórico.
- Qualquer refatoração dos shells em uso (`GroupShellLayout`, `SimpleShellLayout`).
