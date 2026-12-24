# Agentes editoriais para os guias do site (BL-062)

Data: 2026-12-23 · Origem: issue #394 `[BL-062] Conteúdo educativo para aquisição orgânica` · Referência: `E:\Projetos\Disfagia\source\docs` (fluxo editorial com agentes) · Status: **aprovado em 2026-12-23**

## 1. Intenção e porquê

O Expense precisa alcançar e conquistar novos clientes sem pagar mídia. O caminho escolhido é conteúdo educativo (guias sobre dividir despesas de viagem, de república, calcular quem deve a quem e acertar pelo Pix) que atraia quem já procura resolver esses problemas e sirva de material para divulgar em comunidades.

Escrever guias avulsos não escala nem garante qualidade. A decisão é criar um **time editorial de agentes** que produz cada artigo por um ciclo repetível, com revisão independente e com aprovação humana em cada ponto de impacto. O modelo é o fluxo do Disfagia, **adaptado** à realidade do Expense e aproveitando o material já existente.

## 2. Metas, não-metas e anti-metas

**Metas**
- Cada artigo passa por: plano → aprovação → texto → revisão independente → aprovação → pedido de aprovação do commit e do PR → merge feito pelo usuário → limpeza das branches.
- Todo número, preço, limite e fluxo citado num artigo é conferido contra a fonte real (config do site, backend, app), e toda conta de exemplo é recalculada.
- Área pública `/guias` navegável, indexável e no sitemap, sem expor páginas privadas do app.
- Reaproveitar o rascunho `docs/backlog/anexos/como-dividir-despesas-de-viagem-em-grupo.md` como primeiro artigo (piloto do fluxo).

**Não-metas**
- Não fazer CMS, banco de artigos nem mudança de stack (o site é PHP puro, sem build).
- Não distribuir os artigos em comunidades (item 063), não medir (item 066) e não criar páginas por público (item 061).
- Não copiar a estrutura inteira do Disfagia (`standards`, `manifests`, `workflows`, `policies`), nem as regras clínicas, o espelho em inglês e o AdSense, que não se aplicam aqui.
- Não criar agentes além dos três do desenho. Um quarto (SEO, distribuição) só entra quando o gatilho for concreto (`docs/sdd/agents-roadmap.md`).

**Anti-metas** (falha mesmo que "funcione")
- Artigo publicado com preço, limite ou fluxo do Pix diferente do produto real.
- Agente que aprova o próprio trabalho, faz commit, abre PR, faz merge ou apaga branch sem o aval previsto.
- Texto de volume, repetido entre guias ou sem valor próprio (canibalização).

## 3. Restrições do projeto

- SDD: a promoção do BL-062 passa por `docs/feature/<AAAAMMDD>-<slug>/` (specify → plan → tasks), com aprovação humana entre as etapas (`/promover-backlog`). Mudança de arquitetura vira ADR em `docs/sdd/decisions/` e nunca contradiz `00-constitution.md`.
- Merge em `dev`/`main`, deploy e tag são do usuário. O agente nunca faz merge.
- Repositório público: nenhum segredo, e nenhum texto de artigo que dependa de dado privado.
- Commit, push e abertura de PR só com aprovação explícita por artigo. Comentar, fechar ou editar a issue #394 escreve em repositório público e também só com aprovação.
- Fonte única do site: marca, URLs, limite de grupos grátis, planos e cadastro vêm de `site/src/config.php`. O texto de um guia não os repete à mão.
- O site público usa `https://expense.novemax.com.br` (ver `sitemap.xml` e `site_url`). O rascunho existente aponta para `novemax.expense.com.br`, que está errado.

## 4. Abordagens consideradas

| | Descrição | Resultado |
|---|---|---|
| **A. Três agentes + comando** | `editor-chefe`, `redator`, `revisor` em `.claude/agents/`; comando `/novo-artigo` conduz o ciclo; regras e pacotes em `docs/editorial/`. | **Escolhida pelo usuário.** Segue o Disfagia de forma enxuta; quem revisa não é quem escreveu. |
| B. Uma skill só | Um agente planeja, escreve e se revisa. | Descartada: revisão vira autoaprovação, contra "todo artigo deve ser revisado". |
| C. Cópia do Disfagia | `standards`, `manifests`, `workflows`, `policies` completos. | Descartada: pesada demais para um site com dois guias iniciais. |

**Sequência de PRs (decidida):** o PR 1 entrega a infraestrutura (agentes, regras, ADR, área `/guias` com índice, modelo de página, sitemap e link "Guias" no menu). Cada artigo depois é um ciclo e um PR próprios. O guia de viagem é o piloto.

## 5. Desenho

### 5.1 Os três agentes (`.claude/agents/`)

Cada arquivo declara papel de decisão, entradas, saídas, o que faz sozinho, o que exige aprovação e quando para, como os agentes existentes e o contrato do Disfagia.

| Agente | Decide | Entrega | Nunca faz |
|---|---|---|---|
| `editor-chefe` | `CRIAR`, `ATUALIZAR`, `CONSOLIDAR` ou `REJEITAR`. Responde por escrito "o que deixa de existir no site se este guia não for publicado?" e confere canibalização com os guias e páginas existentes. | **Plano do artigo**: intenção, público, valor exclusivo, estrutura, fatos do produto a conferir, exemplo numérico, ligação com home/cadastro, slug e metadados. | Escrever o texto final; aprovar o próprio plano. |
| `redator` | Estrutura, linguagem e exemplos **dentro do plano aprovado**. | Texto do artigo, tabelas de exemplo e lista dos fatos do produto que usou. | Alterar o plano; declarar o texto revisado; mexer em arquivos fora do pacote do artigo. |
| `revisor` | Aprovado, ajustes ou bloqueado. É independente: não escreveu o texto. | **Relatório de revisão** com PASS/FAIL por item (seção 5.4), citando comando e resultado reais. | Corrigir o texto (devolve ao redator); tratar "parece certo" como evidência. |

Ferramentas: `editor-chefe` e `revisor` com leitura e execução de conferências (`Read`, `Grep`, `Glob`, `Bash`); `redator` com `Read`, `Grep`, `Glob`, `Write`/`Edit` restritos ao pacote.

### 5.2 O ciclo por artigo (`/novo-artigo <slug>`)

```text
1. editor-chefe  -> plano.md                      [PORTÃO 1: você aprova o plano]
2. redator       -> artigo.md (rascunho)
3. revisor       -> revisao.md (independente)     [PORTÃO 2: você aprova o texto]
4. integração    -> página PHP em /guias, índice, sitemap, links, CTA, na branch do artigo
5. pr-readiness-checker + verificação do site     [PORTÃO 3: você aprova commit + PR]
6. commit, push e PR (só após o seu OK)
7. você faz o merge
8. confere PR = MERGED, apaga branch local e remota, arquiva o pacote
```

- Pedido de ajuste em qualquer portão volta ao agente do passo e **repete o portão**. Silêncio não é aprovação.
- A branch do artigo sai de `dev` atualizada. Pacote e página vão no mesmo PR.
- A limpeza (passo 8) só roda depois de `gh pr view` confirmar `MERGED`. Usa `git branch -d` (nunca `-D`) e `git push origin --delete <branch>`, só da branch daquele artigo. Se `-d` recusar, o agente para e avisa.

### 5.3 Onde cada coisa mora

| O quê | Onde |
|---|---|
| Regras editoriais (tom, o que é proibido prometer, política de exemplos numéricos, autoria) e checklist de revisão | `docs/editorial/README.md` e `docs/editorial/checklist-revisao.md` |
| Pacote de cada artigo (plano, rascunho, relatório de revisão, registro das aprovações) | `docs/editorial/artigos/<AAAAMMDD>-<slug>/`, arquivado como as features (ADR-009) depois do merge |
| Modelo do plano | `docs/editorial/templates/plano-artigo.md` |
| Agentes e comando | `.claude/agents/{editor-chefe,redator,revisor}.md`, `.claude/skills/novo-artigo/` |
| Decisão de arquitetura | ADR novo em `docs/sdd/decisions/` + linhas no `agents-roadmap.md` (movendo de "candidatos" para "construídos") |
| Página pública | `site/public/guias.php` (índice) e `site/public/guia-<slug>.php`; lista dos guias em `site/src/guias.php` |

### 5.4 O que o `revisor` confere (checklist)

1. **Fatos do produto** contra a fonte: limite de grupos grátis (`free_groups_limit`), planos (`plans`; Pro é "em breve", nunca contratável), nomes de telas e termos do app, fluxo do Pix (a transferência ocorre entre os participantes, pelo banco de quem paga; o Expense não move dinheiro).
2. **Exemplos numéricos**: recalcula tudo com um script (total, parte por pessoa, saldo, transferências). Os saldos somam zero e as transferências quitam os saldos.
3. **Coerência com o produto**: o método do guia bate com o que o app calcula (ex.: rateio parcial e parcelas).
4. **Valor incremental**: a resposta do plano sobre o que falta sem o guia existe e não repete outro guia.
5. **SEO e página**: título, descrição, canonical com `site_url`, entrada no `sitemap.xml`, uma única `h1`, links internos sem 404, CTA via `app_signup_url`, nada de página privada do app indexável.
6. **Leitura no celular**: tabelas legíveis em 320, 360 e 390 px (a matriz de `site/tools/check-browser.mjs` e `check-landing.php` valem).
7. **Promessas**: sem garantia de resultado, sem afirmar o que o produto não faz, sem preço fora da config.

### 5.5 Área de guias (PR 1)

PR 1 entrega: `site/src/guias.php` (lista única dos guias publicados), `site/public/guias.php` (índice), o modelo de página de artigo (cabeçalho, CTA de cadastro via `app_signup_url`, estilos), `site/tools/conferir-rateio.php` (recalcula e confere os exemplos numéricos) e a cobertura do `check-landing.php`. Em PHP puro, sem dependência nova.

**Ajustes feitos ao ler o código do site (decisões minhas, que revisam o §8):**
- **URLs planas:** `guias.php` e `guia-<slug>.php`, não `/guias/<slug>.php`. O `asset()` devolve caminho relativo (`assets/style.css`), então uma página em subpasta perderia o CSS; o `check-landing.php` também só aceita nomes planos.
- **Sem JSON-LD nos guias:** o contrato do site (`check-landing.php`, item J0) diz que só a home tem dados estruturados. Adicionar `Article` fica para uma decisão própria.
- **Menu, rodapé e sitemap só com o primeiro guia:** um índice vazio e indexável seria conteúdo fraco. O PR 1 deixa o índice fora do menu e do sitemap e com `noindex` enquanto a lista estiver vazia; o PR do guia piloto liga "Guias" em `nav`, `footer_nav` e `sitemap.xml`. O passo de integração do `/novo-artigo` faz isso no primeiro guia.
- **Ligação dos casos da home aos guias** (item 153) entra no PR de cada guia, não no PR 1.

## 6. Pauta inicial (do BL-062)

1. **Como dividir despesas de viagem em grupo** (piloto; rascunho já existe e é revisado pelo ciclo, com o CTA e o domínio corrigidos).
2. **Como dividir aluguel e contas da casa em uma república** (fechamento mensal com aluguel, internet, mercado e compra parcelada).
3 e 4 (cálculo de quem deve a quem; acerto pelo Pix) ficam para depois de observar busca e conversão, como a issue pede.

## 7. Critérios de sucesso

- O `/novo-artigo` leva um artigo do plano ao PR parando nos três portões, e o `revisor` reprova de verdade um texto com um número errado (teste do fluxo com um erro plantado).
- O guia de viagem publicado passa na revisão, nas verificações do site e no teste em 320 a 1440 px.
- Depois do merge, nenhuma branch local nem remota do artigo sobra.

## 8. Decisões minhas (marcadas, para você corrigir)

- Nomes dos três agentes e do comando `/novo-artigo`.
- URLs planas `guias.php` e `guia-<slug>.php`, seguindo o padrão de arquivos `.php` visíveis do site (`precos.php`, `manual.php`); motivo no §5.5.
- Pacote do artigo em `docs/editorial/artigos/` e não em `docs/feature/`: guia é conteúdo recorrente, não uma feature de produto. A feature do BL-062 em `docs/feature/` cobre só a infraestrutura.
- Autoria dos guias: "Equipe Expense", sem nome de pessoa e sem atribuir revisão profissional.
- Sugestão de nome da feature SDD: `docs/feature/20261223-guias-educativos-agentes-editoriais/` (aprovado).

## 9. Respondido pelo usuário (2026-12-23)

- **Aviso de assistência de IA nos guias:** nenhum. Autoria "Equipe Expense", sem menção a IA.
- **Quem aprova:** só o usuário, nos três portões. Não há aprovador externo.
- **Nome da feature SDD:** `20261223-guias-educativos-agentes-editoriais` (aprovado junto com o desenho).

Status: **desenho aprovado**. Próximo passo: plano de implementação.

## 10. Deixado ao construtor

Texto exato dos prompts dos agentes, formato do relatório de revisão, script de conferência dos exemplos, JSON-LD e organização interna das pastas de `docs/editorial/`, desde que respeitem as seções 5 a 7.
