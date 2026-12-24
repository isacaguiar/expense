# Agentes editoriais para os guias do site — Plano de implementação (PR 1)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Entregar a infraestrutura editorial do BL-062: três agentes, o comando `/novo-artigo`, as regras e o checklist em `docs/editorial/`, o conferidor de exemplos numéricos e a área de guias do site (índice, modelo de página, estilos), pronta para receber o primeiro artigo no PR 2.

**Architecture:** Agentes e skill nativos do Claude Code em `.claude/`, regras e pacotes de artigo em `docs/editorial/`, página pública em PHP puro no `site/`. Um verificador PHP sem dependência (`site/tools/check-editorial.php`) valida os contratos dos agentes; o `conferir-rateio.php` recalcula os exemplos; o `check-landing.php` existente cobre as páginas.

**Tech Stack:** PHP 8.1 (CLI, sem Composer no site), Markdown, CSS puro, Claude Code agents/skills. Testes do site são scripts PHP com `exit 1` na falha (não há PHPUnit em `site/`).

**Spec:** `docs/superpowers/specs/2026-12-23-agentes-editoriais-guias-design.md` (ler antes de começar; ADR-013, `docs/sdd/00-constitution.md` §5.2 e `site/README.md` também valem).

## Global Constraints

- Repositório público: nenhum segredo, e nenhum texto que dependa de dado privado.
- Fonte única do site: marca, `site_url`, `app_signup_url`, `free_groups_limit` e `plans` vêm de `site/src/config.php`; nenhuma página repete esses valores à mão.
- Domínio canônico: `https://expense.novemax.com.br` (`site_url`). `novemax.expense.com.br` está errado e não pode aparecer.
- Autoria dos guias: "Equipe Expense"; nenhuma menção a IA; nenhuma revisão profissional atribuída.
- URLs planas: `guias.php` e `guia-<slug>.php` (`asset()` é relativo; `check-landing.php` só aceita `^[a-z0-9-]+\.php$`).
- Sem JSON-LD nos guias (o item J0 de `check-landing.php` exige que só a home tenha).
- O agente nunca faz merge, deploy, tag, nem comenta/fecha/edita a issue #394 sem aprovação explícita; commit, push e PR só com aprovação. `git push` sempre com refspec explícito; `git branch -d`, nunca `-D`.
- Exemplos numéricos usam divisão exata em reais (a regra do app é `round(valor / participantes, 2)` em `CycleSummaryService`); o conferidor reprova exemplo com divisão inexata.
- Pro é "em breve": nenhum guia o apresenta como contratável.
- Commits em português, no estilo do histórico (`feat(site): …`, `docs(editorial): …`), terminando com a linha `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`.

## Review Focus

1. Exemplo com divisão que não fecha em centavos (R$ 100 entre 3): o conferidor deve reprovar, não arredondar em silêncio.
2. Despesa cujos participantes são só parte do grupo: o saldo de quem não participou não pode receber parte dela.
3. Lista de guias vazia: `guias.php` renderiza sem aviso, com `noindex`, e não aparece em menu nem sitemap.
4. Slug com maiúscula, acento ou barra em `site/src/guias.php`: a lista é rejeitada antes de gerar link para arquivo inexistente.
5. Agente `revisor` com ferramenta de escrita: o `check-editorial.php` reprova (a independência é um contrato verificável).

---

## File Structure

| Arquivo | Responsabilidade |
|---|---|
| `docs/feature/20261223-guias-educativos-agentes-editoriais/` | Pasta SDD da feature (specify, plan, tasks, implementation). |
| `docs/sdd/decisions/ADR-014-agentes-editoriais.md` | Decisão de criar a camada editorial. |
| `docs/editorial/README.md`, `checklist-revisao.md`, `templates/plano-artigo.md`, `artigos/.gitkeep` | Regras, checklist do revisor, modelo do plano e pasta dos pacotes. |
| `site/tools/conferir-rateio.php` + `site/tools/tests/conferir-rateio-test.php` + `site/tools/tests/fixtures/*.json` | Conferência de exemplos numéricos. |
| `.claude/agents/editor-chefe.md`, `redator.md`, `revisor.md` | Contratos dos agentes. |
| `.claude/skills/novo-artigo/SKILL.md` | Comando que conduz o ciclo e os portões. |
| `site/tools/check-editorial.php` | Valida contratos dos agentes e da estrutura `docs/editorial/`. |
| `site/src/guias.php`, `site/public/guias.php`, `site/src/templates/guia-cta.php`, `site/public/assets/style.css` | Lista, índice, CTA e estilos dos guias. |
| `site/src/templates/header.php` | Aceita `$pageRobots` opcional. |
| `site/tools/check-landing.php`, `site/README.md` | Cobertura da nova página e documentação do mapa. |

---

### Task 1: Pasta SDD da feature e ADR

**Files:**
- Create: `docs/feature/20261223-guias-educativos-agentes-editoriais/{specify,plan,tasks,implementation}.md` (de `docs/sdd/templates/*.template.md`)
- Create: `docs/sdd/decisions/ADR-014-agentes-editoriais.md`
- Modify: `docs/sdd/decisions/README.md` (linha no índice), `docs/sdd/agents-roadmap.md` (três agentes em "Construídos"), `CLAUDE.md` (um ponteiro para `/novo-artigo` no item 4 do "Padrão de trabalho")

**Interfaces:**
- Produces: IDs `TASK-1026` em diante (reconferir o maior `TASK-` em `docs/sdd/03-tasks.md` e em todo `docs/feature/**/tasks.md` antes de numerar; em 2026-12-23 o maior era `TASK-1025`); uma TASK por Task deste plano; branch `feature/20261223-guias-educativos-agentes-editoriais`.

- [ ] **Step 1:** `git checkout dev && git pull origin dev`, depois `git checkout -b feature/20261223-guias-educativos-agentes-editoriais`. Conferir `git status` limpo (o desenho e este plano em `docs/superpowers/` entram no primeiro commit).
- [ ] **Step 2:** Copiar os 4 templates para a pasta da feature e preencher `specify.md` a partir do desenho §1–§3 (problema, requisitos, fora de escopo: itens 061, 063, 066, JSON-LD, distribuição). **Parar e pedir aprovação explícita do usuário** (`/promover-backlog` §2).
- [ ] **Step 3:** Preencher `plan.md` (uma decisão técnica por seção do desenho §5) e **pedir aprovação**.
- [ ] **Step 4:** Preencher `tasks.md` com uma TASK por Task deste plano (tabela e critérios de aceite do template; critério de cada task = o comando de verificação do último passo dela) e **pedir aprovação**.
- [ ] **Step 5:** Escrever `ADR-014-agentes-editoriais.md` no formato de `docs/sdd/decisions/README.md` (Status Aceita, Data 2026-12-23; alternativas: skill única e cópia do Disfagia, com o motivo de cada descarte), a linha do índice, e mover os três agentes para "Construídos" no `agents-roadmap.md` com o gatilho "BL-062".
- [ ] **Step 6:** Verificar: `git diff --stat` mostra só `docs/` e `CLAUDE.md`; `grep -rn "novemax\.expense\.com" docs/feature/20261223-guias-educativos-agentes-editoriais docs/sdd` não devolve nada.
- [ ] **Step 7:** Commit: `docs(sdd): abre a feature guias-educativos-agentes-editoriais e a ADR-014`.

### Task 2: Regras editoriais e modelo do plano

**Files:**
- Create: `docs/editorial/README.md`, `docs/editorial/checklist-revisao.md`, `docs/editorial/templates/plano-artigo.md`, `docs/editorial/artigos/.gitkeep`

**Interfaces:**
- Produces: seções fixas que `check-editorial.php` (Task 5) procura:
  - `README.md` contém os títulos `## Ciclo e portões`, `## Autoria`, `## Exemplos numéricos`, `## Limpeza depois do merge`.
  - `checklist-revisao.md` contém os 7 itens do desenho §5.4, numerados `1.` a `7.`, cada um com a frase "evidência: comando e resultado".
  - `templates/plano-artigo.md` contém os campos `Decisão`, `Valor exclusivo`, `Vizinhos considerados`, `Estrutura`, `Fatos do produto a conferir`, `Exemplo numérico`, `Ligação com home e cadastro`, `Slug e metadados`.

- [ ] **Step 1:** Escrever `README.md`: o ciclo de oito passos e os três portões do desenho §5.2; autoria "Equipe Expense", sem menção a IA e sem atribuir revisão profissional; regra de exemplos (divisão exata, nomes fictícios, saldos somam zero); a sequência de limpeza (`gh pr view <n> --json state` deve dizer `MERGED`, depois `git branch -d` local e `git push origin --delete <branch>` remota, só da branch daquele artigo; se `-d` recusar, parar e avisar).
- [ ] **Step 2:** Escrever `checklist-revisao.md` com os 7 itens do desenho §5.4; cada item termina com "evidência: comando e resultado".
- [ ] **Step 3:** Escrever `templates/plano-artigo.md` com os 8 campos acima, cada um com uma linha de instrução.
- [ ] **Step 4:** Verificar: `grep -c "^## " docs/editorial/README.md` ≥ 4 e `grep -c "^[1-7]\. " docs/editorial/checklist-revisao.md` = 7.
- [ ] **Step 5:** Commit: `docs(editorial): regras, checklist de revisão e modelo de plano`.

### Task 3: Conferidor de exemplos numéricos (TDD)

**Files:**
- Create: `site/tools/conferir-rateio.php`, `site/tools/tests/conferir-rateio-test.php`, `site/tools/tests/fixtures/rateio-viagem-ok.json`, `rateio-viagem-erro.json`, `rateio-divisao-inexata.json`, `rateio-parcial-ok.json`

**Interfaces:**
- Produces: CLI `php site/tools/conferir-rateio.php <arquivo.json>`; exit `0` ok, `1` reprovado (mensagens por linha em stdout), `2` uso errado. Entrada: `{"pessoas":["Ana",…],"despesas":[{"descricao":str,"pagou":str,"valor":number,"participantes":[str,…]}],"transferencias":[{"de":str,"para":str,"valor":number}]}`. Funções (no próprio arquivo, em namespace global): `rateio_saldos(array $dados): array` (nome → saldo em reais, 2 casas, positivo = recebe) e `rateio_conferir(array $dados): list<string>` (lista de erros; vazia = ok).
- Regras de `rateio_conferir`: todo nome citado está em `pessoas`; `valor/participantes` tem de ser exato em centavos (senão erro "divisão inexata"); a soma dos saldos é 0; as transferências quitam exatamente os saldos (cada pessoa: recebido − enviado = saldo).

- [ ] **Step 1: Escrever o teste que falha.** `conferir-rateio-test.php` carrega as funções com `require` e afirma, com um `assert_igual(mixed $esperado, mixed $obtido, string $nome)` local que dá `exit(1)` na primeira falha:
  - viagem OK (Ana paga 700, Bruno 500, Carla 240, Diego 160, todos dividem; transferências Carla→Ana 160, Diego→Ana 140, Diego→Bruno 100): `rateio_saldos` = `['Ana'=>300.0,'Bruno'=>100.0,'Carla'=>-160.0,'Diego'=>-240.0]` e `rateio_conferir` = `[]`.
  - viagem com erro (Carla→Ana 150): `rateio_conferir` contém uma mensagem com "não quita".
  - divisão inexata (R$ 100,00 entre 3): contém "divisão inexata".
  - parcial: passeio de R$ 300 pago por Ana com participantes Ana e Bruno só; Carla com saldo 0 daquele gasto.
  - nome fora de `pessoas`: contém "pessoa desconhecida".
- [ ] **Step 2:** Rodar `php site/tools/tests/conferir-rateio-test.php`. Esperado: falha (arquivo/funções inexistentes), exit ≠ 0.
- [ ] **Step 3:** Implementar `conferir-rateio.php` com as assinaturas acima; trabalhar em centavos inteiros (`(int) round($valor * 100)`) para não acumular erro de ponto flutuante; o modo CLI só roda quando `PHP_SAPI === 'cli'` e o arquivo é o script principal (`realpath($argv[0]) === __FILE__`), para o teste poder dar `require` sem executar a CLI.
- [ ] **Step 4:** Rodar o teste de novo. Esperado: `OK n/n`, exit 0. Rodar a CLI nas fixtures: `…-ok.json` exit 0; `…-erro.json` e `…-inexata.json` exit 1.
- [ ] **Step 5:** Commit: `feat(site): conferir-rateio recalcula e confere exemplos numéricos dos guias`.

### Task 4: Agentes `editor-chefe`, `redator`, `revisor` e verificador de contratos (TDD)

**Files:**
- Create: `site/tools/check-editorial.php`, `.claude/agents/editor-chefe.md`, `.claude/agents/redator.md`, `.claude/agents/revisor.md`

**Interfaces:**
- Produces: `php site/tools/check-editorial.php` (exit 0/1). Contratos que verifica:
  - Cada agente tem frontmatter com `name` igual ao nome do arquivo, `description` e `tools`.
  - Cada corpo contém os títulos `## Decisão`, `## Entradas`, `## Saídas`, `## Autonomia` (com `Autônomo`, `Exige aprovação`, `Proibido`) e `## Quando parar`.
  - `revisor`: `tools` é exatamente `Read, Grep, Glob, Bash` (sem `Write` nem `Edit`).
  - `editor-chefe`: `tools` sem `Write` e `Edit` (o plano é escrito pelo `/novo-artigo`, que grava o que ele devolve).
  - `redator`: `tools` contém `Read, Grep, Glob, Write, Edit` e não contém `Bash`.
  - Os três agentes citam `docs/editorial/README.md` e `docs/editorial/checklist-revisao.md` (o `revisor`) ou `docs/editorial/templates/plano-artigo.md` (o `editor-chefe`).
  - Existem os arquivos de `docs/editorial/` da Task 2 com os títulos e campos exigidos.

- [ ] **Step 1: Escrever o verificador (o teste).** `check-editorial.php` com as regras acima, uma linha `OK`/`FALHA` por regra e `exit(1)` se alguma falhar.
- [ ] **Step 2:** Rodar `php site/tools/check-editorial.php`. Esperado: falhas dos três agentes ausentes; as regras de `docs/editorial/` (Task 2) passam.
- [ ] **Step 3:** Escrever `editor-chefe.md`: decide `CRIAR`/`ATUALIZAR`/`CONSOLIDAR`/`REJEITAR`; responde por escrito "o que deixa de existir no site se este guia não for publicado?"; confere canibalização lendo `site/src/guias.php`, `site/public/*.php` e `manual.php`; devolve o plano no formato de `docs/editorial/templates/plano-artigo.md`; proibido escrever o texto final e aprovar o próprio plano; para quando o fato do produto não puder ser localizado no código ou na config.
- [ ] **Step 4:** Escrever `redator.md`: escreve só dentro do plano aprovado; entrega o texto, as tabelas de exemplo em JSON do formato do `conferir-rateio.php` e a lista dos fatos do produto usados; proibido alterar o plano, tocar arquivos fora de `docs/editorial/artigos/<pacote>/`, declarar o texto revisado, prometer resultado ou preço fora da config; para quando o plano não cobre o que o texto precisa dizer.
- [ ] **Step 5:** Escrever `revisor.md`: percorre os 7 itens de `docs/editorial/checklist-revisao.md`, rodando `php site/tools/conferir-rateio.php`, `php site/tools/check-landing.php --page <página>` (quando a página existe) e `grep` das fontes (`site/src/config.php`, `backend/.../GroupController.php`, `manual.php`); devolve PASS/FAIL por item com comando e resultado literais; proibido corrigir o texto ou usar "parece certo" como evidência; para quando uma fonte não pode ser lida.
- [ ] **Step 6:** Rodar `php site/tools/check-editorial.php`. Esperado: tudo `OK`, exit 0. Teste negativo: acrescentar `Write` ao `tools` do `revisor`, rodar de novo, esperar `FALHA` e exit 1, e reverter.
- [ ] **Step 7:** Commit: `feat(editorial): agentes editor-chefe, redator e revisor com verificador de contratos`.

### Task 5: Comando `/novo-artigo`

**Files:**
- Create: `.claude/skills/novo-artigo/SKILL.md`
- Modify: `site/tools/check-editorial.php` (checar a skill)

**Interfaces:**
- Consumes: os três agentes (Task 4) e `docs/editorial/` (Task 2).
- Produces: skill `novo-artigo` (argumento: slug em kebab-case); pacote em `docs/editorial/artigos/<AAAAMMDD>-<slug>/` com `plano.md`, `artigo.md`, `exemplo.json`, `revisao.md` e `aprovacoes.md`; branch `conteudo/<AAAAMMDD>-<slug>` a partir de `dev` atualizada.

- [ ] **Step 1: Teste que falha.** Em `check-editorial.php`, exigir que `.claude/skills/novo-artigo/SKILL.md` exista, com frontmatter `name: novo-artigo`, e cite os oito passos (procurar `PORTÃO 1`, `PORTÃO 2`, `PORTÃO 3`, `gh pr view`, `git branch -d`, `git push origin --delete`). Rodar: falha.
- [ ] **Step 2:** Escrever `SKILL.md` com o ciclo do desenho §5.2: 1) cria a branch e o pacote; chama `editor-chefe` e grava o plano; **PORTÃO 1** (parar, esperar aprovação explícita; ajuste volta ao passo e repete o portão); 2) chama `redator`; 3) chama `revisor` (agente diferente do redator) e grava `revisao.md`; falha volta ao redator; **PORTÃO 2**; 4) integra: cria `site/public/guia-<slug>.php` pelo modelo, acrescenta a entrada em `site/src/guias.php`; se for o primeiro guia, liga "Guias" em `nav`, `footer_nav` e `sitemap.xml`; 5) roda `php site/tools/conferir-rateio.php`, `php site/tools/check-landing.php --page guias.php --page guia-<slug>.php` e o `pr-readiness-checker`; **PORTÃO 3** (pedir aprovação do commit e do PR, mostrando o diff resumido); 6) commit, `git push origin conteudo/<…>:conteudo/<…>` e PR contra `dev`; 7) parar até o usuário mergear; 8) quando ele disser que mergeou: `gh pr view <n> --repo isacaguiar/expense --json state` precisa dar `MERGED`, depois `git checkout dev && git pull origin dev`, `git branch -d`, `git push origin --delete`; mover o pacote para `docs/editorial/concluidos/<AAAAMM>/`; registrar em `aprovacoes.md` cada portão com data e a frase do usuário.
- [ ] **Step 3:** Rodar `php site/tools/check-editorial.php`. Esperado: tudo `OK`.
- [ ] **Step 4:** Commit: `feat(editorial): comando /novo-artigo com os três portões`.

### Task 6: Área de guias no site (TDD)

**Files:**
- Create: `site/src/guias.php`, `site/public/guias.php`, `site/src/templates/guia-cta.php`, `site/tools/tests/guias-test.php`
- Modify: `site/src/templates/header.php`, `site/public/assets/style.css`

**Interfaces:**
- Produces:
  - `site/src/guias.php` devolve `list<array{slug: string, title: string, description: string, published: string, updated: string}>`; vazia no PR 1.
  - Em `site/src/helpers.php`: `guias_validar(array $guias): list<string>` (erros: slug fora de `^[a-z0-9]+(-[a-z0-9]+)*$`, slug repetido, data fora de `Y-m-d`, título/descrição vazios) e `guia_url(string $slug): string` devolvendo `'/guia-' . $slug . '.php'`.
  - `header.php` lê `$pageRobots` (string|null); com valor, emite `<meta name="robots" content="…" />`; sem ele, nada muda.
  - `guia-cta.php`: bloco de chamada com botão para `$config['app_signup_url']`; recebe `$config`.

- [ ] **Step 1: Teste que falha.** `guias-test.php` (exit 1 na falha): `guias_validar` devolve `[]` para um guia válido; devolve erro para slug `Viagem`, `viagem/x`, `viagem--x`, slug repetido, data `23/12/2026`; `guia_url('viagem-em-grupo')` = `/guia-viagem-em-grupo.php`; renderizar `guias.php` em processo filho com a lista vazia (usar `php -r` com `chdir('site/public')` e `ob_start`, como o modo `--render` do `check-landing.php`) contém `<meta name="robots" content="noindex,follow"` e nenhum `<a class="guide-card"`; com um guia na lista (via `$guias` injetado por variável antes do `require`, ver Step 3) não contém `noindex`.
- [ ] **Step 2:** Rodar `php site/tools/tests/guias-test.php`. Esperado: falha.
- [ ] **Step 3:** Implementar. `guias.php` público: `$guias = $guias ?? require __DIR__ . '/../src/guias.php';` (a variável pré-definida permite o teste), valida com `guias_validar` (lista inválida → `error_log` e trata como vazia), `$pageRobots = $guias === [] ? 'noindex,follow' : null`, `$pagePath = '/guias.php'`, título "Guias — " + `brand_name`, descrição própria; lista os guias em cartões `a.guide-card` (título, descrição, data) com `e()`; vazia, mostra uma frase curta e o link para `manual.php`. Estilos `.guide-card`, `.guide-list`, `.guide-article` (largura de leitura ~70ch, tabelas com rolagem horizontal em `overflow-x: auto`) e `.guide-cta` em `style.css`, reaproveitando as variáveis e a escala de espaçamento existentes.
- [ ] **Step 4:** Rodar `php site/tools/tests/guias-test.php`. Esperado: `OK n/n`. Rodar `php site/tools/check-landing.php --page guias.php --quiet`; se algum item genérico reprovar por motivo legítimo da página (por exemplo `T4` título repetido ou `W0` do README), corrigir a página; se o item for de conteúdo exclusivo da home, não tocar.
- [ ] **Step 5:** Commit: `feat(site): área de guias com índice, lista única e CTA de cadastro`.

### Task 7: Documentação do site e cobertura do verificador

**Files:**
- Modify: `site/README.md` (mapa: `guias.php`, `guia-<slug>.php`, `site/src/guias.php`, `conferir-rateio.php`, `check-editorial.php`; tabela "Onde entra uma novidade": guia novo = `/novo-artigo`), `site/tools/check-landing.php` (lista `$padrao` e o laço de `conferirReadme` passam a incluir `guias.php`)

- [ ] **Step 1:** Rodar `php site/tools/check-landing.php`. Anotar o resultado atual (baseline) no `implementation.md`.
- [ ] **Step 2:** Atualizar o `README.md` do site; toda referência em crase tem de existir (o item `W` do verificador confere).
- [ ] **Step 3:** Acrescentar `guias.php` a `$padrao` e ao laço de ids de `conferirReadme`. Rodar `php site/tools/check-landing.php`. Esperado: tudo OK, comparando com o baseline (nenhum item novo de falha).
- [ ] **Step 4:** Commit: `docs(site): mapa dos guias e cobertura do check-landing`.

### Task 8: Ensaio do revisor, checklist de integração e PR

**Files:**
- Modify: `docs/feature/20261223-guias-educativos-agentes-editoriais/implementation.md` (uma linha por task com comando e resultado reais)

- [ ] **Step 1: Ensaio do revisor com erro plantado.** No diretório de rascunho da sessão (fora do repositório), criar um `artigo.md` curto com o exemplo da viagem e um número errado (Carla transfere R$ 150) e o `exemplo.json` correspondente. Invocar o agente `revisor` sobre esse pacote. Esperado: o item 2 (exemplos numéricos) volta **FAIL** citando a saída do `conferir-rateio.php`. Registrar a saída no `implementation.md`. Se o `revisor` aprovar, corrigir o prompt dele (Task 4) e repetir.
- [ ] **Step 2:** Rodar tudo: `php site/tools/tests/conferir-rateio-test.php`, `php site/tools/tests/guias-test.php`, `php site/tools/check-editorial.php`, `php site/tools/check-landing.php`; invocar o agente `pr-readiness-checker`. Esperado: tudo verde; `git diff dev --stat` só com os arquivos da File Structure.
- [ ] **Step 3:** Varrer o diff por segredo e pelo domínio errado: `git diff dev | grep -niE "novemax.expense.com.br|password|secret|token"` não devolve nada relevante.
- [ ] **Step 4:** Atualizar o `implementation.md` e o status das tasks em `tasks.md`.
- [ ] **Step 5: Parar e pedir aprovação** do usuário para o push da branch (`git push origin feature/20261223-guias-educativos-agentes-editoriais:feature/20261223-guias-educativos-agentes-editoriais`) e para abrir o PR contra `dev`. Depois do merge dele: `git checkout dev && git pull origin dev`, apagar a branch local (`git branch -d`) e a remota (`git push origin --delete`), e mover a pasta da feature para `docs/feature/concluidas/202612/` (ADR-009) em PR próprio de arquivamento, também com aprovação.

---

## Auto-revisão (feita ao escrever)

- **Cobertura do desenho:** §5.1 → Tasks 4; §5.2 → Task 5; §5.3 → Tasks 1, 2, 4, 5, 6; §5.4 → Tasks 2 e 4; §5.5 → Tasks 3, 6, 7; §7 (erro plantado, limpeza) → Tasks 5 e 8; ADR e roadmap → Task 1. A pauta (§6) e os artigos ficam para o PR 2 e seguintes, fora deste plano de propósito.
- **Consistência de nomes:** `rateio_saldos`, `rateio_conferir`, `guias_validar`, `guia_url`, `$pageRobots` e os caminhos `site/tools/…`, `docs/editorial/…` são os mesmos em todas as tasks.
- **Fora deste plano:** menu, rodapé e sitemap só no PR do guia piloto; ligação da home aos guias; JSON-LD; distribuição e medição.
