# Contexto de execução — Backend

> Documento **portátil** (markdown puro, sem nada específico de ferramenta): o que qualquer assistente de IA (ou dev) deve carregar antes de mexer na API. Contrato de portabilidade e relação com as skills: `README.md`, "Skills e portabilidade".

Versão: 1.7 · Última atualização: 2026-12-22

---

API REST stateless em Laravel 10 / PHP 8.1+, MySQL 8, autenticação JWT (`tymon/jwt-auth`). Consumida por `frontend/` (React web) e, no futuro, por `app/` (app móvel em Flutter, `decisions/ADR-010`).

## Antes de codar

Carregue o contexto abaixo se ele ainda não estiver na conversa (não releia o que já foi lido na mesma sessão):

- `00-constitution.md` §1 (Arquitetura), §2 (Qualidade) e §6 (Segurança, com o digest §6.0) — regras de camada, Pint/PHPUnit e as invariantes de segurança; achados já conhecidos que aguardam decisão humana em §5.3.
- `02-plan.md` §3-5 — convenção de camadas alvo (Controller fino → FormRequest → Service/Action → Model), débitos técnicos existentes, integrações (Pix, e-mail).
- O controller/model mais próximo do que será alterado (ex.: `app/Http/Controllers/GroupController.php` como referência para outro CRUD).
- `routes/api.php` — para registrar rota nova sem repetir o erro já conhecido de `apiResource` apontando para método inexistente no controller.

## Convenções fixas

- Controllers finos: validação (via `FormRequest` quando a regra crescer) + orquestração. Regra de negócio densa (cálculo de divisão, apuração de saldo) vai para Service/Action, não para o controller.
- Tabelas novas usam prefixo `ex_` (convenção já em uso).
- `./vendor/bin/pint` limpo antes de commit; teste PHPUnit para toda regra de negócio nova ou alterada.
- Arquivos enviados pelo usuário (comprovante em `ProofStorage`, foto de perfil em `AvatarStorage`) vão para o disco privado `local`, que tem `'throw' => false`: numa falha de gravação `storeAs` devolve `false`, então `store` precisa abortar com 500 em vez de devolver o `false` (ou um `''` convertido pelo tipo de retorno). `AvatarStorage::delete` só apaga dentro de `avatares/` e ignora caminho com segmento `..`; ao trocar um arquivo, grave o novo, salve o caminho e só então apague o antigo, para uma falha no meio não deixar o usuário sem arquivo (feature `docs/feature/concluidas/202611/20261123-avatar-delete-confinado-e-troca-de-foto-segura/`, item 159).
- Log de falha de notificação: `Notifier::guard` registra só o `type` do aviso e a classe da exceção (`$e::class`), nunca `getMessage()`: numa `QueryException` a mensagem traz o SQL com os bindings (nomes de usuário e do grupo). Ao registrar uma exceção capturada em log, prefira a classe e o contexto próprio a repassar a mensagem (feature `docs/feature/concluidas/202611/20261124-notifier-nao-loga-sql-com-bindings/`, item 155, ponto 2).
- Chave Pix só passa por `App\Support\PixKey` (`normalize`, `type`, `isValid`, `status`): `UserController` normaliza e valida a entrada (`PUT /user/profile` só quando a chave muda, `POST /user/pix` sempre), `PixController` recusa chave inválida com `422`, e `AuthController::me` e a resposta do perfil devolvem `pix_status`. Não decida nada lendo `$user->pix` cru: ele pode ser uma chave antiga fora do formato (não houve migração). O BR Code (`PixPayload`) tem o campo `26` limitado a 99 caracteres: a descrição fixa só cabe com chave de até 56 caracteres (sem ela vai até 77, o teto de um e-mail; acima disso `getPayload` lança `InvalidArgumentException`), e o CRC sai sempre com 4 caracteres hexadecimais (`str_pad`). Feature `docs/feature/concluidas/202612/20261211-chave-pix-tipada-e-crc/`.
- Contato de outra pessoa (`pix` e `whatsapp`) só sai numa resposta depois de passar por `App\Support\ContactPrivacy`: `hideFrom($user, auth()->id())` quando a rota serializa o modelo `User` inteiro, `pix($user, auth()->id())` quando monta o array à mão. Com `ex_users.share_contact` em Não, a chave e o número somem para quem não é a dona; ela sempre vê os seus. Para o botão "Pagar via Pix" a rota informa `has_pix` (`filled($user->pix)`, calculado do valor gravado antes de ocultar). Coluna nova em `ex_users` entra em uma de três listas (`ContactPrivacy::CONTACT`, `ContactPrivacy::VISIBLE_TO_MEMBERS` ou `User::$hidden`), senão `ContactPrivacyColumnsTest` falha: quem cria a coluna decide se ela vaza. Um `User` carregado sem `share_contact` (`select` parcial) conta como Não. `share_contact` não está em `$fillable`: o `UserController` o grava de modo explícito, e o campo ausente no `PUT /user/profile` mantém a escolha. `GET /pix/generate` não passa por essa regra de propósito: gera o código para quem divide grupo com a pessoa, com a chave dentro (D2-A). Feature `docs/feature/concluidas/202612/20261212-privacidade-do-pix-e-whatsapp-aos-membros/`.
- Dado pessoal de usuário e exclusão de conta: toda tabela ou coluna JSON nova que **copie** nome, e-mail, Pix ou WhatsApp de um usuário entra na lista do `App\Services\AccountLifecycleService` (`anonymize`: trocar pelo rótulo `Conta excluída #<id>`, ou apagar), e `AccountResidueScanTest` (varre todas as colunas de texto, JSON e enum) falha se sobrar resíduo. Todo aviso novo por e-mail ou WhatsApp passa por `User::receivesNotices()` (conta desativada ou anonimizada não recebe). Rota autenticada nova usa o middleware `account.active`. A linha de `ex_users` nunca é apagada: só anonimizada (`anonymized_at`), por causa das chaves estrangeiras e do histórico dos grupos. O hard delete da exclusão se limita ao que o plan §12 da feature aprovou. Feature `docs/feature/concluidas/202611/20261116-exclusao-de-conta/`, item 072 (R16, CA-38).
- Invariantes de segurança/arquitetura que nada pode contradizer (soft delete; rota que expõe dado financeiro/pessoal dentro do grupo `jwt.auth` + checagem de membership/ownership; integridade de rota `apiResource`): `00-constitution.md` §1, §2, §6 — digest em §6.0.
- Quitação antecipada de despesa parcelada (`QuotaPayoffService`, `QuotaPayoffController`, rotas `/expenses/{id}/payoff`): é um **lote** de linhas de `ex_quota_prepayments` com o mesmo `batch_id` (nulo no adiantamento avulso da 075), com um comprovante, um total e uma só decisão do credor. O total é a soma de `QuotaPrepaymentService::amountFor` por parcela (cada uma arredondada a 2 casas), nunca `total ÷ n`. Toda regra de estado roda sob trava (parcelas por `id`, depois as linhas), e o 403 vem antes de qualquer consulta de parcela ou gravação de arquivo. `decide` e `withdraw` do lote agem só no **lote mais recente** do devedor (`latestBatchRows`: maior `sent_at`, desempate por `id`), porque linhas de lotes antigos podem sobrar em parcelas que já não entram; e as rotas de linha da 075 recusam linha de lote (422). `canPayoff` em `decorate` é barato de propósito, e a lista real vem da cotação (`GET /payoff`). Avisos `payoff_submitted` e `payoff_decided` pelo `Notifier`, sem WhatsApp. Feature `docs/feature/concluidas/202612/20261222-quitacao-antecipada-despesa-parcelada/`.

## Gates human-in-the-loop

Fronteira de autonomia: `00-constitution.md` §5.2 (tabela normativa) e `agent-architecture.md` §5 (desenho). Nunca assuma aprovação como implícita.

## Não corrigir de passagem

Os achados de segurança e os endpoints quebrados já conhecidos (`00-constitution.md` §5.3) já são tasks próprias. Se a tarefa atual não é uma dessas, não misture a correção — abra/sinalize a task correspondente em vez de consertar como refactor de passagem.
