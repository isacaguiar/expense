# Implementation — Privacidade do Pix e do WhatsApp aos membros do grupo

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261212

---

## 1. Desvios do fluxo padrão (se houver)

- **Worktree em vez do diretório principal.** O diretório principal é de outra sessão (item 171, branch `feature/20261211-categoria-sugerida-da-despesa`). Esta feature roda no worktree `.claude/worktrees/chave-pix-tipada-e-crc`, na branch `feature/20261212-privacidade-do-pix-e-whatsapp-aos-membros`, criada de `origin/dev` e **rebaseada em `origin/dev` `87aa49906b`** (2026-12-12, depois do merge do #344) antes de qualquer código. Eram só commits de docs locais e nada tinha sido empurrado, então o rebase foi seguro.
- **`vendor/` copiado, não instalado.** A máquina não tem `composer`; o `vendor/` do worktree é a cópia feita na feature anterior (mesmo `composer.lock`).
- **Banco de teste próprio na 3307.** O `backend/.env.testing` do diretório principal aponta para a 3309, que é o container `mysql-categoria-test` da outra sessão: **não foi usado nem tocado**. Subi o container `mysql-privacidade-test` (`mysql:8.0.17`, `127.0.0.1:3307`, `--innodb-buffer-pool-size=64M --performance_schema=OFF` por causa da pouca RAM) e um `backend/.env.testing` novo no worktree, ambos por script, sem imprimir a senha (o arquivo é ignorado pelo git, `backend/.gitignore:13`). **Limpeza ao fim da feature:** `docker rm -f mysql-privacidade-test` e apagar esse `.env.testing`. As portas 8001 e 3001 estavam com processos de outras sessões; a stack de validação desta feature, quando chegar a hora, usa 8002/3002 depois de conferir que estão livres.
- **Numeração das tasks:** 790 a 809. A feature do item 171 usa 766 a 780 (branch local); 781 a 789 ficaram de folga para ela.
- **Promoção do item 175 no backlog** (2026-12-12, commit `c031941049`): `Status` virou "Promovido para TASK-790" no índice e no arquivo do item. O item só vai para `concluidos/` na TASK-809, com o PR aberto.

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| TASK-790 | Concluída | 2026-12-12 | Claude | **RED:** `php vendor/bin/phpunit --filter UserShareContactTest` (7 testes, sem a coluna) → 1 erro (`Unknown column share_contact`) e 4 falhas. **Só a migration:** 5 falhas (`share_contact` nulo em memória, `1` e `0` sem cast, e a escolha aparecendo em `toArray()`). **GREEN:** `OK (7 tests, 9 assertions)`. **Mutantes** (script no scratchpad, `User.php` restaurado idêntico): sem `$attributes` derruba 2, sem cast 3, sem `$hidden` 1, com `$fillable` 1. `migrate:rollback --step=1` → coluna some; `migrate` → volta `tinyint(1) NOT NULL DEFAULT 1`, logo depois de `notify_whatsapp` (`SHOW COLUMNS`). `migrate:fresh` limpo. `pint --test` → PASS, 328 arquivos. **Suíte cheia** `php vendor/bin/phpunit`: 2252 testes em 13 min, **2 falhas** (`GroupMemberInvitationMailTest::test_activation_link_points_to_the_frontend_domain` e `InvitationControllerForgotPasswordTest::test_reset_link_points_to_the_frontend_domain`). | Commit direto na branch da feature (primeira task, sem sub-branch). As 2 falhas são do **meu ambiente**, não do código: o `.env.testing` novo não tinha `APP_URL` nem `FRONTEND_URL`, então `app.url` caía em `http://localhost`, prefixo do link do front, e o `! str_starts_with(...)` quebrava. Com as duas variáveis (receita da memória), as 2 passam isoladas (`OK (2 tests, 3 assertions)`); **a suíte cheia não foi repetida** depois do ajuste. Coluna de `ex_users` hoje: 17 (10 visíveis, 5 ocultas com `share_contact`, 2 de contato), a base da TASK-792. |
