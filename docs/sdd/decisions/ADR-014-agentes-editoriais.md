# ADR-014: Agentes editoriais para os guias do site

Status: Aceita
Data: 2026-12-23

## Contexto

O item BL-062 pede conteúdo educativo para atrair novos clientes sem mídia paga. Cada guia afirma coisas que o produto precisa sustentar (preço, limite de grupos grátis, fluxo do Pix, contas dos exemplos). Escrever guias avulsos não garante isso nem a revisão independente. O projeto Disfagia resolve o problema com agentes editoriais e portões humanos; o `agents-roadmap.md` manda construir agente só quando o gatilho é concreto, e o BL-062 é esse gatilho.

## Decisão

1. Três agentes nativos em `.claude/agents/`: `editor-chefe` (decide `CRIAR`, `ATUALIZAR`, `CONSOLIDAR` ou `REJEITAR` e escreve o plano), `redator` (escreve dentro do plano aprovado) e `revisor` (independente; só lê e confere). Um comando, `/novo-artigo`, conduz o ciclo.
2. Cada artigo tem três portões humanos (plano, texto, commit e PR). Só o usuário aprova e faz o merge. Depois do merge confirmado por `gh pr view`, o agente apaga a branch local (`git branch -d`) e a remota daquele artigo.
3. Regras e pacotes em `docs/editorial/`; autoria "Equipe Expense", sem menção a IA e sem revisão profissional atribuída.
4. Exemplos numéricos são recalculados por `site/tools/conferir-rateio.php`; a independência do `revisor` é contrato verificável por `site/tools/check-editorial.php`.
5. Guias são páginas PHP planas (`guias.php`, `guia-<slug>.php`), sem JSON-LD.

## Consequências

- Cada guia custa um ciclo com revisão; em troca, preço, limite e contas são conferidos contra a fonte.
- O contrato dos agentes vive em arquivos versionados e é checado por script, não só por convenção.
- A área de guias fica fora do menu e do sitemap até o primeiro guia ser publicado.

## Alternativas consideradas

- **Uma skill só** (um agente planeja, escreve e se revisa): descartada, a revisão viraria autoaprovação.
- **Cópia da estrutura do Disfagia** (`standards`, `manifests`, `workflows`, `policies`): descartada, pesada demais para o volume de guias.
- **Subpasta `/guias/`**: descartada, `asset()` é relativo e quebraria o CSS.

## Referências

- Desenho: `docs/superpowers/specs/2026-12-23-agentes-editoriais-guias-design.md`
- Feature: `docs/feature/concluidas/202612/20261223-guias-educativos-agentes-editoriais/`
- Issue `[BL-062]` (#394); `docs/sdd/agents-roadmap.md`; `ADR-013`
