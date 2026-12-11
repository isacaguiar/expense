# Implementation — Chave Pix com tipo e máscara e CRC do código Pix

> Como as tasks de `tasks.md` viram código. O fluxo (branch, checklist pré-PR, gates) é o de `docs/sdd/04-implementation.md` — só documente aqui um desvio específico desta feature, se houver.

Versão: 1.0 · Criado em: 20261211

---

## 1. Desvios do fluxo padrão (se houver)

- **Worktree em vez do diretório principal.** Outra sessão trabalha no diretório principal, na branch do item 172, com commits a cada poucos minutos. Para não trocar a branch debaixo dela, esta feature roda num worktree em `.claude/worktrees/chave-pix-tipada-e-crc` (branch `feature/20261211-chave-pix-tipada-e-crc`, criada de `origin/dev` em 2026-12-11, sem upstream de propósito: push sempre com refspec).
- **`vendor/` copiado, não instalado.** A máquina não tem `composer`. O `vendor/` do diretório principal (mesmo `composer.lock`, conferido com `cmp`) foi copiado com `robocopy /E /XD .git` (os pacotes foram instalados do fonte e levam o `.git` de cada um, que inflava 3,9 GB para 530 MB). É cópia real, não link, para o autoload apontar para o worktree. `backend/.env.testing` também foi copiado (ignorado pelo git) e é removido no fechamento.
- **Linha de base antes de mexer em código** (2026-12-11): `php artisan test --filter='PixControllerTest|UserControllerTest|AuthControllerMeExposesGroupLimitTest'` → 14 passaram (34 asserções), 11,38 s, contra o MySQL de teste 3307 (compartilhado com a outra sessão).

## 2. Log de implementação

Preenchido conforme as tasks de `tasks.md` são executadas. Uma linha por task. Cite o comando real executado e o resultado obtido — não basta escrever "testado"/"validado" em prosa.

| Task ID | Status | Data | Responsável | Comandos executados / resultado | Observações |
|---|---|---|---|---|---|
| — | — | — | — | — | (nenhuma task executada ainda) |
