# Implementation — Evolução da landing page do Shared Expense

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261218

---

## 1. Desvios do fluxo padrão (se houver)

Nenhum até aqui. Esta seção só ganha texto se a execução se afastar de `04-implementation.md` §1.

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-946 | Concluída | 20261222 | Claude Sonnet 5.5 | Só leitura, nenhum código alterado (sem pint, phpunit nem tsc aplicáveis). `git grep -nE "signup_click\|example_click\|example_view\|personal_spending_view\|feature_preview_select\|faq_open"` fora da pasta da feature: **0 ocorrências**. `git grep -nE "trackEvent\(\|gtag\('event'"` sem testes: 5 chamadores (`AcceptInvitePage.tsx:82`, `ExpenseForm.tsx:201`, `GroupForm.tsx:76`, `LoginPage.tsx:36`, `RegisterPage.tsx:182`) mais `pageView.ts:33` e `trackEvent.ts:48`. `git grep -niE "search console\|google-site-verification"` em `site`, `docs/analytics`, `docs/sdd` e `frontend/index.html`: 0. `git grep -niE "guia"` em `site/src` e `site/public/*.php`: só `manual.php:9`. `git grep new_user -- backend/app`: `GoogleAuthController.php:164`. Lidos `consent.js`, `consent.ts`, `pageView.ts`, `RouteTracker.tsx`, `trackEvent.ts`, `header.php`, `helpers.php`, `MySpending.analytics.test.tsx` e `docs/analytics/README.md`. | Mapa na §3. Sem acesso ao GA4 nem ao Search Console nesta sessão: **nenhum número de campo**. O plan §6.1 lista `signup_click` e outros cinco eventos na tabela da jornada; **nenhum existe hoje**, são da TASK-964. |

## 3. Mapa da jornada mensurável (TASK-946)

Base para a TASK-964 e para o indicador do plan §6.1. Registra o que o código **já mede**, o que o plan **propõe medir** e o que **não dá para saber**. Referências de linha de 22/12/2026, na `origin/dev` `59f7e862df`. Fonte de verdade do que existe: o código; o `docs/analytics/README.md` descreve, mas o registro de execução do GA4 (§7 dele) está vazio.

### 3.1 Como a medição chega ao GA4 (existente)

| Peça | Onde | O que faz |
|---|---|---|
| Propriedade e origem | `docs/analytics/README.md` §1 | Uma propriedade GA4 para o site (raiz do domínio) e para o app (`/app`), mesma origem: o cookie `scd_consent` e os `_ga*` valem para os dois. |
| Estado padrão do site | `site/src/templates/header.php:50-54` | Consent Mode v2 nasce **negado**; `window.SCD_GA_ID` sai por `json_encode` (`header.php:56`). |
| ID só em produção | `site/src/helpers.php:23-35` (`analytics_id`) | Fora do host de `site_url` (e do `www.`) o ID é `null`: localhost não mede nada. |
| Carga do gtag no site | `site/public/assets/consent.js:49-67`, `95-118` | Só carrega depois de "aceitar" (`scd_consent=granted`); `gtag('config', id)` em `consent.js:66` dispara o `page_view` **automático**, com a query (UTM) no `page_location`. |
| Cookie compartilhado | `consent.js:37` e `frontend/src/analytics/consent.ts:23,53-55` | O app lê o mesmo `scd_consent`; quem aceitou no site já chega ao app aceito. |
| `page_view` do app | `frontend/src/analytics/RouteTracker.tsx:21-29` → `pageView.ts:26-37` | Um por rota, com caminho sanitizado (`/app` + `sanitizePath`); `config` com `send_page_view: false` (`consent.ts:85`). |
| Eventos de ação do app | `frontend/src/analytics/trackEvent.ts:12-16,35-53` | Lista **fechada**: `sign_up{method}`, `group_created`, `expense_created`. Só envia com gtag carregado e consentimento atual `granted` (`consent.ts:95-97`); **não enfileira**. |

### 3.2 Etapa a etapa: o que existe, o que é proposto, o que falta

| Etapa | Sinal que **existe** | O que prova e o que não prova | Proposto (task) / lacuna |
|---|---|---|---|
| **Entrada** (home e páginas públicas) | `page_view` automático do site (`consent.js:66`). A home é `pagePath = '/'` (`site/public/index.php:10`). | Prova uma visita **consentida**. Não prova visitas de quem recusou ou ainda não decidiu. | Consultas orgânicas dependem do **Search Console**: nenhuma referência no repositório (sem verificação de propriedade em `site/`, nem menção em `docs/analytics` ou `docs/sdd`), então **não afirmo que esteja configurado**. **Guias não existem**: o único "guia" é o manual (`manual.php:9`, "Ajuda"); não há tráfego atribuível a guias. |
| **Clique no CTA de cadastro** | **Nenhum.** Os CTAs são links simples para `app_signup_url` (`site/src/config.php:38`): `index.php:51,97,162`, `precos.php:57`, `recursos.php:106`, `nav.php:52`. | Nada: o clique não é medido. A medição aprimorada do GA4 cobre cliques de saída só para **outros domínios**; `/app/cadastro` é a mesma origem (comportamento do GA4, **não conferido no console**). | `signup_click` por posição do CTA (**TASK-964**). Sem ele, a perda entre o clique e a chegada ao cadastro é invisível. |
| **Chegada ao cadastro** | `page_view` do app em `/app/cadastro` (rota em `frontend/src/App.tsx:48`; `BASENAME = '/app'` em `pageView.ts:11`). | Prova que a pessoa **chegou** à tela. **Não** prova preenchimento nem conclusão. | Atribuição só dentro da sessão e com consentimento; troca de dispositivo aparece como direto (`docs/analytics/README.md` §6.2). |
| **Conclusão do cadastro** | `sign_up` com `method`: `email` (`RegisterPage.tsx:182`, só depois do código confirmado), `google` (`LoginPage.tsx:36`, só se `data.new_user === true`; o backend devolve em `GoogleAuthController.php:164`), `invite` (`AcceptInvitePage.tsx:82`, só na ativação, não na redefinição). | Prova **conclusão**, depois do sucesso da API. É o que separa "chegou" de "cadastrou". | Quem recusa o banner não aparece (`docs/analytics/README.md` §6.1): o GA4 **subconta**. A linha de referência é o `SELECT` em `ex_users.email_verified_at` (§5 dele). |
| **Primeiro grupo** | `group_created` (`GroupForm.tsx:76`), só na criação (edição não conta), **sem parâmetros**. | Prova que **um** grupo foi criado, não que foi o **primeiro** da pessoa. Aceitar um convite **não** gera evento (`docs/analytics/README.md` §2, item 135). | Não inferir "primeiro grupo": exigiria evento ou parâmetro novo, fora do escopo (Specify §3, item #066). |
| **Primeira despesa** | `expense_created` (`ExpenseForm.tsx:201`), **sem parâmetros**, só despesa **de grupo**. | Prova uma despesa de grupo, não a primeira. | **Lançamento privado em Meus gastos não gera evento**: nenhum outro chamador de `trackEvent` existe, e `MySpending.analytics.test.tsx:87` fixa que a tela mede **só o `page_view`** (`/app/meus-gastos`, `App.tsx:67`). |
| **Ativação** | Definição de leitura, não evento (`docs/analytics/README.md` §4): `expense_created` em até 7 dias após o `sign_up`. | O funil `sign_up` → `expense_created` existe só como exploração do GA4. | **A ativação não enxerga o uso individual**, justamente o caminho que a nova home vai promover ("acompanhar gastos sem criar grupo"). Registrado como limite; alterar os eventos de ativação está fora do escopo. |
| **Exemplo, Meus gastos, demonstração e FAQ da home** | **Nenhum.** | Nada hoje. | `example_click`, `example_view`, `personal_spending_view`, `feature_preview_select` e `faq_open` (**TASK-964**). Os cinco, mais o `signup_click`, são os seis eventos do plan §6.1; **nenhum existe no código**. |

### 3.3 Lacunas de fonte e de configuração

- **GA4:** nenhum acesso nesta sessão e **nenhum dado de campo** neste documento. O checklist do GA4 (`docs/analytics/README.md` §7: `sign_up` e `expense_created` como eventos-chave, `method` como dimensão personalizada, filtro de tráfego interno, medição aprimorada, redação de dados, funil) tem o **registro de execução vazio** (linhas 112-114 dele): não é possível afirmar que esteja feito.
- **Search Console:** sem acesso e sem referência no repositório, como na tabela acima.
- **Guias:** não publicados; o plan manda omitir "Guias" na navegação enquanto não houver destino.
- **A validar (herdado):** se o GA4 deriva a campanha da sessão a partir do `page_location` (`docs/analytics/README.md` §3, "A validar"). Sem isso, a atribuição por UTM da home pode exigir os parâmetros `campaign_*`.
- **Convidados** entram como tráfego direto: o link do convite não leva UTM (`docs/analytics/README.md` §6.3).

### 3.4 Indicador de conversão e denominador (definição para a medição futura)

- **Indicador primário (plan §6.1):** visitantes distintos elegíveis da home que concluem o cadastro na mesma sessão ÷ visitantes distintos elegíveis da home no período.
- **Denominador:** usuários distintos do GA4 com ao menos um `page_view` cujo `page_location` seja a **home** do host de produção (caminho `/`, ignorando query e UTM), **com consentimento concedido** (sem consentimento não há evento), dentro do período e **sem tráfego interno** (filtro ainda não registrado, §7 do `docs/analytics/README.md`). Cada usuário conta **uma vez por período**.
- **Numerador:** desses usuários, os que têm `sign_up` com `method` `email` ou `google` **na mesma sessão** da visita à home. `invite` fica de fora do numerador e é reportado à parte, porque a entrada é o e-mail do convite.
- **O que ele não é:** não é a taxa de todos os visitantes, só dos que aceitaram o banner, então carrega esse viés de seleção, de tamanho desconhecido. Não mede quem cadastrou em outro dispositivo ou em outra sessão. **Não há valor de base nem meta**: a feature não presume ganho de conversão (Specify §2.6). Reportar sempre ao lado das contas reais do banco (`docs/analytics/README.md` §5).
- **Separações obrigatórias no relatório:** clique no CTA × chegada ao cadastro × conclusão (`sign_up`); e `group_created` × `expense_created` (existentes, de grupo) × lançamento privado (**não medido**).
