# Tasks — Slogan e Meus gastos no site

> Formato igual ao usado no SDD geral — ver `docs/sdd/03-tasks.md` para a definição completa do formato e a regra de atomicidade ("se a descrição tem 'e' ligando duas entregas independentes, é duas tasks").

Versão: 1.0 · Criado em: 20261214 · Status: aprovado pelo usuário em 2026-12-14

Numeração: começa em 842 porque a pasta `20261214-painel-unificado-meus-grupos` (ainda não versionada) já usa até a TASK-841.

Branch única `feature/20261214-slogan-e-meus-gastos-no-site`, um PR contra `dev`. Site (PHP) e login (React) são domínios distintos: o site segue as convenções de `docs/backlog/contexto-sdd-para-o-site-php.md`, o login a skill `expense-frontend`.

| ID | Título | Tipo | Plan ref | Gate humano | Status |
|---|---|---|---|---|---|
| TASK-842 | Trocar `tagline` e `description` do site e exibir o slogan como eyebrow da home | infra | plan.md §1 | nenhum | Concluída |
| TASK-843 | Acrescentar o subtítulo "Sozinho ou em grupo" e a seção `#meus-gastos` à home | infra | plan.md §2 | nenhum | Concluída |
| TASK-844 | Acrescentar o Meus gastos a Recursos, Manual e plano Gratuito | infra | plan.md §3 | nenhum | Concluída |
| TASK-845 | Trocar os textos padrão do painel de marca do login e o teste | frontend | plan.md §1 | nenhum | Concluída |
| TASK-846 | Registrar a fase 2 do site no backlog | doc | plan.md §5 | nenhum | Concluída |
| TASK-847 | Acrescentar "Gastos pessoais" à Política de Privacidade | doc | plan.md §4 | antes do merge | Concluída |
| TASK-848 | Validar, rodar o `pr-readiness-checker` e abrir o PR | infra | plan.md §6 | antes do merge | Concluída |

## Critérios de aceite

- **TASK-842**: `php -l` limpo em `config.php`, `index.php` e no que mais mudar. `grep` mostra `Controle e divisão de despesas` só em `config.php` (fonte) e lido pela home por `$config['tagline']`, sem cópia solta. Com `php -S`, `curl /` devolve 200 e o HTML contém `class="hero-eyebrow"` com o slogan antes do `<h1>`. `.hero-eyebrow` está em `style.css` sem `style` inline.
- **TASK-843**: `curl /` traz `id="meus-gastos"` entre o hero e `id="beneficios"`, com 3 cartões e um link para `app_signup_url`. O `<h1>` e o `<title>` não mudaram; a `hero-lede` termina com `Sozinho ou em grupo.` Todos os ícones usados existem em `helpers.php`. A 375px e a 1280px não há rolagem horizontal (CA-06), conferido no navegador do painel.
- **TASK-844**: `/recursos.php` mostra o bloco `Seus gastos, só seus` entre "Fechar o mês e acertar as contas" e "Cobrar sem constrangimento"; `/manual.php` tem o item `Acompanhar os seus gastos` no índice, a seção `10` com âncora `acompanhar-gastos` e a pergunta do FAQ; `/precos.php` lista a linha nova só no plano Gratuito. O Pro não muda. Nenhuma frase cita o app de celular, metas, orçamento ou exportação. O log registra se `MANUAL.md` divergiu.
- **TASK-845**: `LoginPage.test.tsx` espera `Controle e divisão` e `de despesas.` e passa (`npx vitest run src/pages/LoginPage.test.tsx`); `npx tsc --noEmit` limpo. Cadastro e recuperação de senha continuam com os textos próprios (os testes deles continuam verdes). A `description` padrão do painel é idêntica à de `config.php` (conferida por `grep` e registrada).
- **TASK-846**: arquivo novo em `docs/backlog/` com o próximo ID livre, no formato do `docs/backlog/README.md` (ID, Origem, Criado em, Prioridade BAIXA, Status Aberto), listando cada lacuna da fase 2 com a feature arquivada de origem e a página do site que deve citá-la; linha correspondente no índice do README. O ID não colide com numeração reservada na branch `feature/20261116-exclusao-de-conta` nem na do painel unificado.
- **TASK-847**: `site/src/legal/privacidade.php` ganha só o `<li>` "Gastos pessoais" do plan, em commit que não toca outro arquivo. `bash site/tools/gerar-datas-legais.sh` datou o documento no dia do commit. O usuário leu e aprovou o texto antes do merge.
- **TASK-848**: `php -l` em todo `.php` alterado; as 5 páginas devolvem 200 no `php -S`, que é parado ao fim; suíte do login verde e a suíte completa do frontend rodada sem outra sessão rodando vitest; `pr-readiness-checker` sem pendência crítica; `implementation.md` registra cada comando e resultado; PR único contra `dev` aberto, sem merge (gate humano).
