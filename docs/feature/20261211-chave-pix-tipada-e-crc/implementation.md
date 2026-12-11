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
| TASK-750 | Concluída | 2026-12-11 | Claude | RED: `backend/tests/Unit/PixPayloadTest.php` (2 testes) contra o `crc16` antigo → os 2 falharam: esperado `630405FB`, obtido `263035FB`, e 130 dos 2.000 códigos fora de `6304` + 4 hexadecimais. `txid` fixo `NOVEMAXC4CA42` (índice 1 de `md5((string) $i)`), chave `chave-pix@example.com`, valor `10.00`; o CRC certo `05FB` foi conferido à parte com um CRC-16/CCITT-FALSE em Node (poly `0x1021`, init `0xFFFF`), sem usar o código testado. Correção: `str_pad(strtoupper(dechex($result)), 4, '0', STR_PAD_LEFT)` em `PixPayload.php`. GREEN: `php artisan test` com `--filter` de `PixPayloadTest` e `PixControllerTest` → 6 passaram (10 asserções), 3,45 s. `./vendor/bin/pint --test` nos 2 arquivos tocados → PASS. | **Mutante** (specify §2.1, plan §1): o código antigo, sem o `str_pad`, é o mutante, e as 2 falhas acima o registram. Medição anterior à task, com `uniqid` e chave UUID: 1.223 inválidos em 20.000 (6,1%). |
| TASK-751 | Concluída | 2026-12-11 | Claude | Branch `feature/20261211-chave-pix-tipada-e-crc-TASK-751` (ADR-003, 2ª task). RED: 7 testes novos em `PixPayloadTest.php` (verificador de estrutura EMV TLV `parseTlv`, que percorre `id`+`tamanho`+`valor` até o fim e exige o `63` de 4 caracteres) → falharam os 4 que deviam: chave de 57, 70 e 77 caracteres (tamanho do campo 26 estourava para `bc`, `cb`, `b.`) e a de 78 (não lançava exceção); passaram desde já os de 36 e 56 caracteres e o código de chave curta, como o plan previa. Correção em `PixPayload::getPayload`: se `strlen($gui.$key.$desc) > 99` a descrição é omitida; se `strlen($gui.$key) > 99` lança `\InvalidArgumentException` (mensagem sem a chave, que é dado pessoal); constante `MAX_MERCHANT_ACCOUNT_INFO_LENGTH = 99`. GREEN: `php artisan test --filter='PixPayloadTest\|PixControllerTest'` → 13 passaram (317 asserções). `./vendor/bin/pint --test` nos 2 arquivos → PASS. **Mutante:** trocar `$desc = ''` por um comentário derrubou os 3 casos sem descrição (57, 70, 77 caracteres), 3 falhas e 6 passes; arquivo restaurado e conferido (nenhuma marca de mutante sobrou). | Chave de 36 e 56 caracteres seguem com a descrição `Pagamento via Pix`; a de 57 a 77 sai sem ela; a de 78 não gera código. O código de uma chave curta continua idêntico (teste com valor fixo). Erro do meu teste no meio do caminho, corrigido antes da correção: o PHP converte a chave `'63'` do array em inteiro e o `array_key_last` exigiu cast. |
