# Plan — Guias educativos com agentes editoriais

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui. Plano de execução passo a passo: `docs/superpowers/plans/2026-12-23-agentes-editoriais-guias.md`.

Versão: 1.0 · Criado em: 20261223

---

## 1. Ciclo e portões (specify §2.1)

- O ciclo vive na skill `/novo-artigo` (`.claude/skills/novo-artigo/SKILL.md`) e em `docs/editorial/README.md`. Três portões (plano, texto, commit+PR) e a limpeza só depois de `gh pr view` dizer `MERGED`, com `git branch -d` e `git push origin --delete` da branch daquele artigo. Pacote por artigo em `docs/editorial/artigos/<AAAAMMDD>-<slug>/`. Skill e não script: o ciclo é conversa com pausas, não automação.

## 2. Agentes (specify §2.2)

- Três arquivos em `.claude/agents/`, no formato dos dois já existentes, com Decisão, Entradas, Saídas, Autonomia (Autônomo / Exige aprovação / Proibido) e Quando parar. `revisor` com `Read, Grep, Glob, Bash`; `editor-chefe` sem `Write`/`Edit`; `redator` sem `Bash`. Independência vira contrato verificável por `site/tools/check-editorial.php`. Descartado: agente único (autoaprovação) e cópia do Disfagia (peso).

## 3. Regras e checklist (specify §2.3)

- `docs/editorial/{README,checklist-revisao}.md` e `templates/plano-artigo.md`. Pacote do artigo fora de `docs/feature/` porque guia é conteúdo recorrente, não feature de produto. ADR-014 registra a decisão; `agents-roadmap.md` move os agentes para "Construídos".

## 4. Conferidor de exemplos (specify §2.4)

- PHP CLI sem dependência (o site é PHP puro), em centavos inteiros, com teste próprio em `site/tools/tests/` e fixtures JSON. A regra de divisão exata espelha `round(valor / participantes, 2)` de `CycleSummaryService`.

## 5. Área de guias (specify §2.5)

- `site/src/guias.php` devolve a lista; `guias_validar()` e `guia_url()` em `helpers.php`; `header.php` ganha `$pageRobots` opcional; `guias.php` público lista os cartões e usa `noindex,follow` com lista vazia. `check-landing.php` passa a cobrir `guias.php`. Descartado: subpasta `/guias/` (CSS relativo quebra) e JSON-LD (contrato do verificador).

## 6. Ordem de execução

- Task 1 antes das demais (abre a feature e a ADR). Task 2 antes da 4 (o verificador exige os títulos de `docs/editorial/`). Task 3 antes da 4 (o `revisor` a executa). Task 4 antes da 5. Task 6 independe das anteriores; Task 7 depende da 6. Task 8 por último.
