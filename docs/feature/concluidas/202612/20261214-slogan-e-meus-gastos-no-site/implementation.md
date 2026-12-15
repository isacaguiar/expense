# Implementation — Slogan e Meus gastos no site

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261214

---

## 1. Desvios do fluxo padrão (se houver)

- Execução no modo nativo, uma task por commit na branch `feature/20261214-slogan-e-meus-gastos-no-site`, nada empurrado.
- O site não tem suíte de testes: a verificação é `php -l`, `php -S` + `curl` e conferência visual no painel do navegador.
- A TASK-847 (texto legal) fica por último e sozinha no commit, para que só ela redate a Política de Privacidade.

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-842 | Concluída | 20261214 | Claude | `php -l` em `config.php` e `index.php`: sem erro; `grep -rn "Controle e divisão" site` só em `config.php:12`; commit `0d77e65aa4` | `tagline` e `description` trocados; eyebrow lê `$config['tagline']`; CSS `.hero-eyebrow` em `style.css` |
| TASK-843 | Concluída | 20261214 | Claude | `php -S 127.0.0.1:8090 -t site/public` + `curl /`: 200, `id="meus-gastos"` entre hero e `#beneficios`; viewport 375x812: `scrollWidth` 375 = `clientWidth` 375 (CA-06); commit `be7ed797b8` | A 1ª versão tinha o lede desalinhado; corrigido com `.section-head` |
| TASK-844 | Concluída | 20261214 | Claude | `php -l` em `recursos.php`, `manual.php`, `config.php`: sem erro; `curl` das 3 páginas: 200 com o texto novo; commit `a7ab7517d0` | Divergência confirmada: `MANUAL.md` e `docs/manual/` do app não descrevem o Meus gastos; registrada no item 192, não corrigida aqui (fora de escopo, ver specify §3) |
| TASK-845 | Concluída | 20261214 | Claude | `npx vitest run` de `LoginPage`, `RegisterPage` e `ForgotPasswordPage`: 3 arquivos, 44 testes passaram; `npx tsc --noEmit`: sem saída; `description` do painel idêntica à de `config.php` (conferida por `grep` e `php -r`); commit `edc362eed9` | Cadastro e recuperação de senha mantêm os textos próprios |
| TASK-846 | Concluída | 20261214 | Claude | Item 192 em `docs/backlog/` + linha no índice (8 colunas, como as vizinhas); maior ID em `dev` era 185 e na branch `feature/20261116-exclusao-de-conta` era 191; commit `715e2197c8` | Numeração 192 evita colisão com 186–191 |
| TASK-847 | Concluída, aguardando aprovação do texto | 20261214 | Claude | `php -l` sem erro; `bash site/tools/gerar-datas-legais.sh`: `privacidade -> 2026-12-14`, `termos -> 2026-08-24`; `curl /privacidade.php`: 200 e "Gastos pessoais" presente; commit `f415a460fa` | Gate humano: o usuário lê o texto antes do merge |
| TASK-848 | Concluída, aguardando merge | 20261214 | Claude | `pr-readiness-checker`: sem falha técnica (só pendência de docs, já corrigida); 1ª rodada de `npx vitest run`: 10 arquivos com timeout de worker com a máquina sobrecarregada (servidores e checker ao mesmo tempo), nenhuma falha de asserção; 2ª rodada limpa, `npx vitest run --maxWorkers=1`: **136 arquivos, 1841 testes passaram**; `npx tsc --noEmit`: sem saída; `php -l` nos 5 `.php` alterados: sem erro; `curl` das 5 páginas do site: 200; servidores locais parados | Validação local feita pelo usuário (site em `localhost:4173`, login em `localhost:3000/app/`) antes do PR; gate humano restante: texto "Gastos pessoais" da Política de Privacidade e o merge |

## 3. Encerramento

PR #356 mergeado em `dev` pelo usuário em 2026-12-15 (merge `60fe25fafb`). Pasta arquivada em `docs/feature/concluidas/202612/` (ADR-009). A fase 2 do site segue no backlog 192; o texto "Gastos pessoais" da Política de Privacidade foi para `dev` com o merge.
