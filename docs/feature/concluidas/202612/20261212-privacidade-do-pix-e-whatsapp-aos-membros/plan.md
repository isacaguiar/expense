# Plan — Privacidade do Pix e do WhatsApp aos membros do grupo

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.0 · Criado em: 20261212

---

## 1. A opção como dado (specify R1, R3, R7)

- **Migration aditiva** `backend/database/migrations/2026_12_12_000000_add_share_contact_to_ex_users_table.php`, no estilo da `add_whatsapp_to_users_table`: `$table->boolean('share_contact')->default(true)->after('notify_whatsapp')`, `down()` com `dropColumn`. **Padrão no banco**, não só no modelo: quem já tem conta passa a ter **Sim** sem backfill e sem tela de consentimento (R1), e a migration continua aditiva (Constitution §4.2).
- **Nome positivo** (`share_contact`: verdadeiro = mostra), igual ao rótulo da tela. Evita a negação dupla de um `hide_contact` desligado.
- **`User`**: cast `'share_contact' => 'boolean'` e `'share_contact' => true` em `$attributes` (ao lado de `role`), para um `User` criado em memória (fábrica, cadastro, login Google) já nascer com Sim. **Fora do `$fillable`**: a opção só muda pelo `updateProfile`, que atribui direto, como `pix` e `whatsapp`.
- **`share_contact` entra em `User::$hidden`** (D3-B: a lista de membros não expõe a escolha dos outros). O `User` é serializado inteiro nas rotas 1 e 2, então sem isso o campo iria junto. O dono continua vendo a própria opção porque `GET /me` e a resposta do `PUT` a devolvem **explicitamente** (§5).

## 2. `ContactPrivacy`, a regra num lugar só (specify R2, R6, R8)

Novo `backend/app/Support/ContactPrivacy.php`, classe estática como a `PixKey` (sem estado, sem consulta):

- `CONTACT = ['pix', 'whatsapp']`: as colunas que a opção governa.
- `visibleTo(User $owner, ?int $viewerId): bool` → `$owner->share_contact || $owner->id === $viewerId` (R6: a própria pessoa sempre vê).
- `hideFrom(User $owner, ?int $viewerId): void` → se não é visível, `$owner->makeHidden(CONTACT)`. Para as rotas que serializam o modelo.
- `pix(User $owner, ?int $viewerId): ?string` → a chave ou `null`. Para as rotas que montam array à mão.

**Por que um helper e não código em cada rota:** a regra aparece em quatro pontos (§3 e §4) e uma versão esquecida num deles vaza o dado. O `hideFormerMemberFields` (item 086) já mostrou o risco do inverso: contato fora de uma regra central.

**R8 (coluna nova não vaza por esquecimento).** Nas rotas 1 e 2 o `User` sai inteiro e **não vou trocar isso por lista de permitidos**: tirar `role`, `invited_by`, `email_verified_at` e outros da lista de membros reduziria o contrato (§4.1) sem que nenhuma tela leia esses campos, e a feature não é sobre isso. Em vez disso, o guarda é um **teste que classifica toda coluna de `ex_users`** (`Schema::getColumnListing`) em uma de três listas: `$hidden` (nunca sai), `ContactPrivacy::CONTACT` (governada pela opção) ou `ContactPrivacy::VISIBLE_TO_MEMBERS` (os membros já veem hoje, listada aqui: `id`, `name`, `email`, `email_verified_at`, `role`, `invited_by`, `notify_whatsapp`, `avatar_url`, `created_at`, `updated_at`). Coluna nova sem classificação **derruba o teste**, e quem a cria é obrigado a decidir. A lista `VISIBLE_TO_MEMBERS` também deixa à vista o que hoje sai sem ninguém ler (candidato a um item de backlog, fora desta feature).

## 3. Rotas que serializam o modelo: membros e participantes (specify 2.3, rotas 1 e 2)

- **`GroupMemberController::index`** (`:26-32`): depois de montar os `responsibles`, para cada membro `setAttribute('has_pix', filled($member->pix))` e `ContactPrivacy::hideFrom($member, auth()->id())`. As chaves `pix` e `whatsapp` **somem do JSON** (como o R12 faz com `setVisible`), e `has_pix` diz se há chave. `has_pix` é calculado do `pix` real, antes de qualquer ocultação.
- **`ExpenseController::hideFormerMemberFields`** (`:190`, usado em `show` e `update`): o laço já trata quem saiu (`setVisible(['id','name'])`); passa a tratar também os membros que escolheram Não (`ContactPrivacy::hideFrom`). Quem saiu segue só com `id` e `name`: a opção só restringe mais, nunca libera. Sem `has_pix` aqui, porque nenhuma tela de despesa o lê (`ExpenseView` usa `id` e `name`). O nome do método e a docblock são ajustados para dizer que cobre as duas regras.

## 4. Rotas que montam array: saldos e Painel (specify 2.3 e 2.4, rotas 3 e 4)

- **`ExpenseController::grossDebts`** (`:1394-1395`): `'pix' => $isMember ? ContactPrivacy::pix($creditor, auth()->id()) : null` e `'has_pix' => $isMember && filled($creditor->pix)`. O `null` mantém o formato que o front já trata (`pix: string | null`), como já faz para quem saiu.
- **`PersonalOverviewService::person`** (`:182-193`): novo parâmetro `?int $viewerId` (o `forGroup` já tem `$user->id` à mão) e, com `withContact`, `'pix' => ContactPrivacy::pix($member, $viewerId)` (nulo se `$member` é nulo) e `'has_pix' => filled($member?->pix)`. O `from_user` (devedor) segue sem contato.
- **Semântica de `has_pix`:** "há chave cadastrada" (`filled`), **sem olhar se é válida**: é o que o front já usa hoje (`creditor.pix` verdadeiro) e preserva o comportamento atual; chave inválida continua caindo no `422` do gerador, com a mensagem da feature anterior.
- **Sem cache** nos três pontos (conferido), então a escolha vale na próxima chamada.

## 5. Perfil: ler e gravar a opção (specify R3, R4, R5)

- **`UserController::updateProfile`**: regra `'share_contact' => 'sometimes|boolean'`; `if ($request->has('share_contact')) { $user->share_contact = $request->boolean('share_contact'); }`. **Campo ausente mantém a escolha (R4)**: é o contrário do `notify_whatsapp`, que vira falso quando falta, e a razão para não copiar aquele padrão é o bundle web em cache religando o compartilhamento sem querer. Valor não booleano dá `422` (a regra `boolean`).
- A resposta do `PUT` ganha `'share_contact' => $user->share_contact`.
- **`AuthController::me`**: acrescenta `'share_contact' => $user->share_contact` ao `array_merge` (explícito, porque o campo está em `$hidden`).
- **R5:** nada em `notify_whatsapp`, em `WhatsAppNotifier` nem nas notificações muda; elas leem `$user->whatsapp` direto do modelo, não pela serialização.
- **`GET /pix/generate` (D2-A) não muda**: nenhuma linha em `PixController`. Um teste novo trava isso (§8): quem escolheu Não ainda tem o código gerado por quem divide grupo com ele.

## 6. Frontend: o botão "Pagar via Pix" pela existência da chave (specify 2.4)

- **Helper** `hasPixKey(p: { has_pix?: boolean; pix?: string | null }): boolean` → `p.has_pix ?? Boolean(p.pix)`, em `frontend/src/utils/pixKey.ts` (o util de Pix que já existe). **Cai para `pix` quando `has_pix` não vem**, por duas razões: a API anterior e os muitos testes e fixtures que só têm `pix` continuam valendo sem edição, e uma resposta de cache antigo não quebra.
- **Aplicado nos cinco pontos que hoje leem a chave:** `GroupGrossDebtsPanel.tsx:98` e `:102`, `GroupPositionCard.tsx:137`, `Payments.tsx:183`, `:297` e `:565`.
- **Tipos:** `has_pix?: boolean` em `GrossCreditor.creditor` (`useGroupGrossDebts.ts:10`), em `OverviewCreditor` (`overview.ts`) e em `GroupMemberPix` (`Payments.tsx:70-78`); nesse último, e só nele, `pix` vira opcional (`pix?: string | null`) porque a rota 1 **omite** a chave. Opcional e não obrigatório (a API sempre manda) porque o recuo para `pix` precisa tipar.
- Mensagens e comportamento para quem **não tem** chave continuam iguais ("ainda não cadastrou uma chave Pix").

## 7. Frontend: o controle no perfil (specify 2.5)

- **`Profile.tsx`**: estado `shareContact` (padrão `true`); lido de `GET /me` com `res.data.share_contact ?? true` (API sem o campo = Sim); enviado em `share_contact` no mesmo `PUT` do botão "Salvar". Um `FormControlLabel` com `Checkbox`, **igual ao de `notify_whatsapp`** que já está ali, logo abaixo dele e acima dos botões: "Mostrar meu Pix e WhatsApp aos membros dos meus grupos".
- **Texto de apoio** (uma `Typography variant="caption"` sob o controle): "Se você desligar, só você vê o seu Pix e o seu WhatsApp. Seu e-mail e sua foto continuam visíveis. Quem for te pagar ainda recebe a chave no momento do pagamento." (D2-A dito sem ambiguidade.)
- **Sem confundir com a seção "Privacidade"** que já existe no fim da página (consentimento do Google Analytics, fora do `<form>`): o controle novo fica **dentro do formulário**, com um subtítulo próprio, "Contato nos grupos", e o texto do rótulo não usa a palavra "privacidade".
- **`types/auth.ts`**: o tipo do usuário do `/me`, se houver, ganha `share_contact?: boolean`.

## 8. Testes (specify 2.6) — um por mudança, escritos antes (TDD)

- **Backend, cada rota com a opção ligada e desligada, olhando o JSON de quem pede (membro) e do dono:** membros (`GroupMemberControllerTest` ou arquivo novo ao lado), `show` e `update` de despesa (ao lado de `ExpenseControllerFormerMemberPayloadTest`, que é o precedente), `gross-debts` (ao lado de `ExpenseControllerGrossDebtsTest`), overview (ao lado de `PersonalOverviewServiceTest`/`OverviewControllerTest`).
- **Guarda de R8:** `ContactPrivacyColumnsTest` (Feature, com `DatabaseTransactions`, como os outros): toda coluna de `ex_users` está em `$hidden`, em `CONTACT` ou em `VISIBLE_TO_MEMBERS`, e **as três listas não se sobrepõem**. Mutante esperado: acrescentar uma coluna fantasma derruba o teste.
- **D3-B:** a lista de membros **não** traz `share_contact`.
- **R4:** `PUT /user/profile` com `true`, com `false`, **sem o campo (mantém)** e com valor inválido (`422`); `GET /me` e a resposta do `PUT` trazem `share_contact`.
- **D2-A:** `GET /pix/generate` de quem escolheu Não continua `200` para quem divide grupo com ele.
- **Migration/padrão:** conta criada sem informar a opção nasce com `true` (fábrica e cadastro).
- **Frontend:** `hasPixKey` (unitário: `has_pix` verdadeiro sem `pix`; falso com `pix` presente é impossível mas o recuo cobre ausência); `GroupGrossDebtsPanel`, `GroupPositionCard` e `Payments` com credor `has_pix: true` e `pix` nulo/ausente → botão **habilitado**, e `has_pix: false` → aviso; `Profile` carrega `share_contact: false`, envia `share_contact` no `PUT`, e usa `true` quando o campo falta.
- Cada teste de comportamento novo passa por **mutante** (desfazer a mudança e ver o teste falhar), como na feature anterior.

## 9. Documentação (fecha a feature)

- `docs/sdd/01-specify.md` (v1.17; **reconferir a versão contra `origin/dev` antes de fechar**, porque a feature do item 171 também mexe no arquivo): o campo `share_contact` em `GET /me` e no `PUT /user/profile`, a regra de omissão e o `has_pix`.
- `docs/sdd/06-context-backend.md` (v1.6): todo `User` de outra pessoa que sai numa resposta passa por `ContactPrivacy`; coluna nova de `ex_users` entra numa das três listas.
- `docs/sdd/05-context-frontend.md` (v1.10): a chave Pix de outra pessoa nunca é lida direto, sempre por `hasPixKey`.
- `docs/sdd/07-context-mobile.md`: o app Flutter trata `pix` e `whatsapp` como podendo faltar por escolha da pessoa e usa `has_pix`.
- `docs/backlog`: o item 175 vira "Promovido para TASK-…" ao aprovar as tasks e vai para `concluidos/` com a Resolução ao abrir o PR (a regra do README do backlog; no #343 eu esqueci). O 174, que depende desta feature, ganha uma nota apontando para ela.
- **Constitution: não é editada.** Nenhuma regra normativa muda.

## 10. Ordem de execução

Dependências técnicas:

1. **§1 antes de tudo** (a coluna e o cast): sem ela nenhuma rota lê a opção.
2. **§2 antes de §3 e §4**: as rotas usam o `ContactPrivacy`. §3 e §4 são independentes entre si.
3. **§5 depois de §1**, e pode andar junto de §2; **§6 e §7 só depois do backend completo (§1 a §5)**, para o front nascer contra a API final, como na feature anterior.
4. **§6 e §7 são independentes**. **§9 por último.**

Critério de ordenação em `tasks.md`: backend de dentro para fora (dado, regra, rotas, perfil), depois frontend, depois documentação. Numeração a partir da **TASK-790**: a feature do item 171 usa 766 a 780 (branch ainda local) e eu deixo folga para ela crescer.

## 11. Riscos e gates

- **Deploy:** web e API vão juntos. Mesmo que um bundle antigo em cache converse com a API nova, só quem escolheu Não é afetado (o botão desse credor mostraria "ainda não cadastrou uma chave" até recarregar), e o padrão é Sim para todos. Sem migration destrutiva, então **sem gate de deploy/migration** além do merge.
- **Gate humano:** só o do merge do PR (`00-constitution.md` §5.2), mais a validação local dele antes (rodar com duas contas: uma com a opção desligada, vendo-se do lado de outra).
- **Revisão de segurança:** a feature mexe em rota que expõe dado pessoal (membros, saldos, Painel), então o `security-reviewer` roda ao fechar o backend.
- **Fora do plano, para o backlog:** a lista de membros devolve campos que nenhuma tela lê (`role`, `invited_by`, `email_verified_at`, `notify_whatsapp`); minimizar pede uma decisão de contrato à parte (§2).
