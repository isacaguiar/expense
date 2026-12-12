# Plan — Chave Pix com tipo e máscara e CRC do código Pix

> Traduz `specify.md` em decisão técnica, item por item. Toda task em `tasks.md` aponta para uma seção daqui.

Versão: 1.1 · Criado em: 20261211 · v1.1 em 20261211 (aprovado pelo dono com a D2-A mantida; justificativa da D2 corrigida em §10; faixa de TASK vai a 764 porque o `tasks.md` dividiu o perfil, o aviso e a documentação)

---

## 0. Precisões do plan ao specify

Seis pontos que o plan fecha e que mexem no texto do specify (que sobe para v1.1). Nenhum muda uma decisão dele (D1 a D5); refinam como cada uma se cumpre.

| # | Precisão | Por quê |
|---|---|---|
| P1 | O servidor também **normaliza** e-mail e chave aleatória (minúsculas, sem espaços nas pontas). Só a forma limpa dos tipos numéricos é exigida como chega. | Não cria ambiguidade (o problema da D2 era CPF × celular em 11 dígitos), e o cliente que esquecer de baixar a caixa não leva `422`. |
| P2 | `PUT /api/user/profile` só valida a chave **quando o valor mudou** em relação ao gravado. `POST /api/user/pix` sempre valida. | Sem isso, quem tem chave antiga inválida não consegue nem trocar o nome: o perfil reenvia a chave inteira e levaria `422`. O aviso do specify §2.6 é quem pressiona a correção. |
| P3 | A chave de e-mail tem teto de **77 caracteres**. | É o que cabe no campo `26` do BR Code sem a descrição (99 − 18 − 4 = 77); com a descrição, o teto é 56 (specify §1, D4-A). Conferido com o gerador real: 56 válido, 57 inválido. |
| P4 | O cliente **não repete** os dígitos verificadores de CPF e CNPJ: só máscara, comprimento completo e a forma limpa. O erro de dígito verificador vem do servidor (`errors.pix`). | Convenção do frontend: "o cliente só consome a API, não duplica regra". |
| P5 | O gerador e o `pix_status` usam a **mesma normalização**: um e-mail antigo gravado com maiúsculas conta como válido e vai minúsculo para o código. | O aviso do topo não pode acusar quem está certo. |
| P6 | `pix_status` também vem na resposta de `PUT /api/user/profile`. | O aviso do topo some ao salvar o perfil, sem recarregar (§8). |

## 1. CRC com 4 caracteres e o limite do campo 26 (specify §2.1, §1 "Limite", D4-A)

Só `backend/app/Helpers/PixPayload.php`.

- `crc16` devolve `str_pad(strtoupper(dechex($result)), 4, '0', STR_PAD_LEFT)` ([PixPayload.php:110](../../../../../backend/app/Helpers/PixPayload.php)). O `strtoupper` que envolve a chamada em `getPayload` (linha 89) fica, inofensivo.
- **D4-A:** em `getPayload`, depois de montar `$gui`, `$key` e `$desc`, se `strlen($gui.$key.$desc) > 99` a descrição é omitida (`$desc = ''`). Se mesmo assim passar de 99 (chave acima de 77 caracteres), lança `\InvalidArgumentException`: a validação de §2 impede que isso chegue ao gerador, e a exceção protege contra um código malformado em silêncio.
- Para chave de até 56 caracteres o código **não muda**, byte a byte, a não ser nos que hoje saem com CRC curto, que passam a sair com 4 caracteres.

**Testes** (`backend/tests/Unit/PixPayloadTest.php`, ao lado de `AvatarStorageTest.php` e `BillingCycleTest.php`):
- Regressão do CRC: um `txid` fixo que, com o código antigo, dava CRC curto (o implementador o acha com a mesma sonda de 20.000 códigos, e o registra no `implementation.md`) agora termina em `6304` + 4 caracteres hexadecimais; e uma amostra de 2.000 `txid` variáveis nunca termina de outra forma.
- Um verificador de estrutura (percorre os campos `id`+`tamanho`+`valor` do começo ao fim e exige que o último seja o `63` de 4 caracteres) usado nos testes de chave de 36, 56, 57, 70 e 77 caracteres: todos válidos; a de 36 e a de 56 **com** descrição, a de 57 em diante **sem**; a de 78 lança a exceção.
- Mutantes: tirar o `str_pad` derruba o teste do `txid` fixo; tirar a omissão da descrição derruba o de 57 caracteres.

## 2. `PixKey`: a regra de tipo, validade e normalização (specify §2.2, P1, P3, P5)

Classe nova `backend/app/Support/PixKey.php` (o projeto guarda esse tipo de regra em `App\Support`, ao lado de `AvatarStorage` e `WhatsApp\PhoneNumber`; não há `App\Rules`). Estática, sem estado, sem dependência de banco.

- `normalize(?string $raw): ?string`: `trim`; vazio vira `null`; se tem `@` ou tem a forma de UUID (sem diferenciar caixa), `strtolower`. O resto passa como veio.
- `type(?string $key): ?string`: recebe a chave já normalizada e devolve `cpf`, `cnpj`, `phone`, `email`, `random` ou `null`:
  - `cpf`: 11 dígitos, não todos iguais, dígitos verificadores certos (D1-A);
  - `cnpj`: 14 dígitos, não todos iguais, dígitos verificadores certos (D1-A);
  - `phone`: `/^\+55[1-9][0-9]9[0-9]{8}$/` (DDD de 11 a 99, nono dígito 9, mais 8 dígitos; celular, como a regra de WhatsApp de hoje);
  - `email`: `filter_var(..., FILTER_VALIDATE_EMAIL)` e no máximo 77 caracteres (P3);
  - `random`: `/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/`.
- `isValid(?string $key): bool` e `status(?string $key): string`: `status` é `none` para chave vazia, `ok` quando `type()` reconhece, `invalid` nos demais casos. Ambos normalizam antes (P5).
- **Por que não usar uma biblioteca de validação de CPF/CNPJ:** são duas contas curtas e determinísticas, e uma dependência nova pesa mais do que o código.

**Testes** (`backend/tests/Unit/PixKeyTest.php`): para cada tipo, casos válidos e inválidos. CPF `52998224725` (válido) e `52998224726` (dígito errado) e `11111111111` (repetido); CNPJ `11222333000181` (válido) e `11222333000182`; celular `+5571999999999` válido, `+557199999999` curto, `+5571899999999` (sem o 9) e `71999999999` (sem `+55`) inválidos; e-mail com maiúsculas e espaços normaliza e é válido, e-mail de 78 caracteres é inválido; UUID em maiúsculas normaliza; `status` para `null`, `''`, `'   '`, uma chave válida e uma inválida. Mutante: tirar a conferência dos dígitos verificadores derruba o caso do CPF com dígito errado.

## 3. Escrita validada nas duas rotas (specify §2.3, P1, P2)

`backend/app/Http/Controllers/UserController.php`.

- **`updateProfile`** (`PUT /api/user/profile`, [UserController.php:39](../../../../../backend/app/Http/Controllers/UserController.php)): antes do `Validator::make`, `$request->merge(['pix' => PixKey::normalize($request->input('pix'))])`. A regra `pix` fica `['nullable', 'string', 'max:100', <closure>]`, e a closure só chama `$fail` quando o valor **difere** da chave gravada normalizada (`PixKey::normalize($user->pix)`) **e** `! PixKey::isValid($value)` (P2). Mensagem: "A chave Pix não é válida. Informe um CPF, CNPJ, celular (+55…), e-mail ou chave aleatória." O formato do `422` é o de hoje (`{ errors: { pix: [...] } }`).
- **`atualizarPix`** (`POST /api/user/pix`, [UserController.php:15](../../../../../backend/app/Http/Controllers/UserController.php)): mesma normalização; `required|string|max:100` e a closure **sempre** valida (P2: é gravação explícita da chave).
- Em ambas, o que vai para `$user->pix` é o valor normalizado.
- **Por que closure e não uma classe `Rule`:** duas rotas, uma regra, três linhas; uma classe de regra nova só se justificaria com um terceiro uso.

**Testes** (`backend/tests/Feature/UserControllerTest.php`, ao lado dos de perfil): cada tipo gravado na forma limpa (`200`, e o banco guarda a forma limpa); e-mail com maiúsculas e espaços grava minúsculo e sem espaços; CPF com pontos, celular com parênteses, CPF com dígito errado e texto livre voltam `422` com `errors.pix` e **não** alteram a chave gravada; campo vazio apaga; **P2:** usuário com chave antiga inválida troca só o nome (`200`, chave intacta) e, enviando outra chave inválida, leva `422`; `POST /api/user/pix` valida sempre, inclusive repetindo o valor antigo inválido. Mutante: tirar o `merge` da normalização derruba o teste do e-mail com maiúsculas.

## 4. O gerador recusa chave inválida (specify §2.5, P5)

`backend/app/Http/Controllers/PixController.php`, método `gerarPix` ([PixController.php:15](../../../../../backend/app/Http/Controllers/PixController.php)).

- A ordem das checagens não muda: `403` (sem grupo em comum) e `400` (sem chave). Depois do `403`: `$key = PixKey::normalize($user->pix)`; `null` (chave vazia ou só espaços) mantém o `400` de hoje; se `! PixKey::isValid($key)`, responde `422` com `message`: "Sua chave Pix parece inválida. Atualize no seu perfil." quando quem gera é o próprio dono, ou "A chave Pix de {nome} parece inválida. Peça para revisar a chave no perfil." nos demais casos. O formato `{ message }` é o das respostas `403` e `400` da mesma rota.
- `setPixKey($key)` recebe a chave normalizada (P5).
- O nome que a mensagem mostra é o de alguém que o pagador já enxerga, porque compartilham grupo (a checagem `403` já passou); não vaza dado novo.
- O `PixPaymentDialog` já exibe `err.response.data.message` ([PixPaymentDialog.tsx:81](../../../../../frontend/src/components/PixPaymentDialog.tsx)): **nenhuma mudança de front** para esta parte. É o único chamador de `GET /api/pix/generate`.

**Testes** (`backend/tests/Feature/PixControllerTest.php`): as fixtures atuais usam `chave-pix@example.com`, que é um e-mail válido, então os três testes existentes seguem verdes sem alteração. Novos: chave inválida de outro membro, `422` com o nome e sem `qrcode`; a própria chave inválida, `422` com "Sua chave"; sem chave, `400` como hoje; e-mail legado em maiúsculas, `200` e o código leva a chave em minúsculas; chave de e-mail de 70 caracteres, `200` e estrutura válida (D4-A). Mutante: remover a checagem derruba o teste do `422`.

## 5. `pix_status` em `/me` e no perfil (specify §2.6, P6)

- `AuthController::me` ([AuthController.php:53](../../../../../backend/app/Http/Controllers/AuthController.php)) acrescenta `'pix_status' => PixKey::status($user->pix)` ao array que já devolve. `UserController::updateProfile` devolve o mesmo campo na resposta. Os dois são **aditivos** (Constitution §4.1).
- O valor é calculado a cada chamada; não é coluna, não é cache e não exige migration.

**Testes:** `AuthControllerMeExposesGroupLimitTest` ganha um caso, ou um arquivo novo `AuthControllerMePixStatusTest`, com `none`, `ok` e `invalid`, e confirma que `id`, `email` e `max_groups_per_user` seguem presentes (aditivo). Em `UserControllerTest`, a resposta do perfil traz `pix_status` coerente com a chave salva.

## 6. Utilitário de chave Pix no frontend (specify §2.2, §2.4, P4)

Arquivo novo `frontend/src/utils/pixKey.ts`, ao lado de `phone.ts` (que fica como está e é reaproveitado).

- `PixKeyType` (`'cpf' | 'cnpj' | 'phone' | 'email' | 'random'`) e a lista de opções com os rótulos do seletor: "CPF", "CNPJ", "Celular", "E-mail", "Chave aleatória".
- `inferPixKeyType(stored)`: pela **forma**, sem conferir dígito verificador: começa com `+` é celular, tem `@` é e-mail, 11 dígitos é CPF, 14 é CNPJ, forma de UUID (sem diferenciar caixa) é aleatória; qualquer outra coisa devolve `null`. Só é chamada para chave que o servidor já declarou válida (§7).
- `maskPixKey(type, typed)`: máscara a cada tecla. CPF `000.000.000-00` e CNPJ `00.000.000/0000-00` (com corte no máximo de dígitos); celular reaproveita `formatWhatsapp` de `phone.ts`; e-mail e aleatória não têm máscara (só `trim` na saída, não na digitação).
- `toStoredPixKey(type, display)`: a forma limpa que vai à API: dígitos para CPF e CNPJ, `+55` + dígitos para celular, minúsculas para e-mail e aleatória.
- `displayStoredPixKey(type, stored)`: o inverso, para abrir o perfil com a máscara certa (celular tira o `+55` antes da máscara).
- `isCompletePixKey(type, display)`: só **comprimento** (11, 14, 11 dígitos; e-mail com `@`; aleatória com 36 caracteres). Os dígitos verificadores ficam com o servidor (P4).

**Testes** (`frontend/src/utils/pixKey.test.ts`): ida e volta de cada tipo (`display → stored → display`); inferência para cada forma limpa (inclusive UUID em maiúsculas) e `null` para o que não tem forma de nenhum tipo (`123.456.789-09`, `minha chave`); 11 dígitos puros dão `cpf` pela forma, e é o `pix_status` que decide se aquilo é válido (§7); máscara parcial a cada tecla; entrada colada com pontuação.

## 7. Perfil: seletor de tipo, máscara e tipo não reconhecido (specify §2.4)

`frontend/src/pages/Profile.tsx`: o `TextField` de [Profile.tsx:244-250](../../../../../frontend/src/pages/Profile.tsx) vira um seletor "Tipo da chave" (MUI `TextField select`) mais o campo da chave.

- **Estado:** `pixType: PixKeyType | ''`, `pixText` (o que aparece na tela) e `pixLegacy: string | null` (valor gravado que não bate com nenhum tipo).
- **Ao abrir, quem decide se a chave é válida é o servidor, pelo `pix_status` de `GET /api/me`** (que o perfil já chama), e não a forma da chave: um celular antigo digitado só com os 11 dígitos **tem a forma de um CPF** e só o servidor sabe que os dígitos verificadores não fecham (P4). Então: chave vazia (`none`) → tipo vazio e campo vazio, sem aviso. `ok` → `inferPixKeyType` seleciona o tipo e o campo mostra `displayStoredPixKey`. `invalid` → **não pré-seleciona tipo nenhum**: `pixType = ''`, `pixLegacy = valor`, um `Alert` de aviso junto do campo ("Sua chave Pix não está em um formato válido. Escolha o tipo e digite de novo.") com "Chave atual: …" e o campo desabilitado até escolher o tipo.
- **Ao escolher o tipo com legado:** o texto do legado passa pela máscara do tipo (11 dígitos mais "Celular" vira `(71) 99999-9999`; mais "CPF" vira `529.982.247-25`), então corrigir é um clique. Trocar de tipo depois mantém os dígitos entre CPF, CNPJ e Celular e limpa o campo quando um dos dois lados é e-mail ou aleatória.
- **Ao enviar:** `pix = toStoredPixKey(pixType, pixText)` (ou `null` com campo vazio, como hoje); com legado **intocado** envia o valor legado como está (o servidor aceita, P2). Tipo escolhido com campo incompleto (`isCompletePixKey`) bloqueia o envio com o texto de ajuda do campo, sem chamar a API. O `422` do servidor aparece pelo mecanismo que o perfil já usa (`errors` achatados na mensagem de erro, [Profile.tsx:178-181](../../../../../frontend/src/pages/Profile.tsx)).
- Depois de salvar, avisa o shell com `pix_status` da resposta (§8).

**Testes** (`frontend/src/pages/Profile.test.tsx`): os dois existentes que citam a chave (`getByDisplayValue('ana@pix.com')` e o corpo do `PUT`) seguem verdes (e-mail válido). Novos: abre com tipo e máscara certos para cada forma limpa; legado vira aviso, campo desabilitado e, ao escolher "Celular", sai mascarado; digitar CPF mostra a máscara e envia só dígitos; celular envia `+55…`; campo incompleto não chama a API; legado intocado envia o valor antigo; `422` do servidor aparece; campo vazio envia `null`.

## 8. O aviso do topo (specify §2.6, D3-B, D5-A)

- **Componente novo** `frontend/src/components/PixKeyAlert.tsx`, props `{ status }`. Renderiza um `Alert` de aviso ("Sua chave Pix precisa de revisão: do jeito que está, o pagamento por QR Code pode falhar.") com o botão "Atualizar chave" (navega para `/profile`) e o fechar. Não renderiza quando `status !== 'invalid'`, quando a rota é `/profile` (lá vale o aviso do §7) ou quando foi dispensado. **D3-B:** a dispensa fica em `sessionStorage` (chave `pixKeyAlertDismissed`); um novo login (nova sessão do navegador) o traz de volta enquanto a chave estiver inválida.
- **Nos dois shells** (`SimpleShellLayout.tsx`, `GroupShellLayout.tsx`): o tipo da resposta de `/me` ganha `pix_status`, um estado `pixStatus` e `<PixKeyAlert status={pixStatus} />` entre o `GroupHeader` e o `<Outlet />`. Sem requisição nova: as duas telas já chamam `/me`.
- **Atualizar sem recarregar:** o `SimpleShellLayout` (onde o perfil mora) passa `context={{ onPixStatusChange: setPixStatus }}` ao `<Outlet />`, e o `Profile` o lê com `useOutletContext` (opcional: fora de um `Outlet`, nos testes do perfil, vem `undefined` e nada acontece). É a API do react-router que o projeto ainda não usa; a alternativa, um evento global na janela, é menos tipada.
- **D5-A:** nenhum aviso por WhatsApp ou e-mail.

**Testes:** `PixKeyAlert.test.tsx` (aparece só em `invalid`; some em `/profile`; fechar grava em `sessionStorage` e some; o botão leva a `/profile`; não reaparece na mesma sessão). `SimpleShellLayout.test.tsx` e `GroupShellLayout.test.tsx`: com `/me` devolvendo `pix_status: 'invalid'` aparece o aviso, e com `ok` ou `none` não. Perfil dentro do shell: salvar com `pix_status: 'ok'` na resposta faz o aviso sumir sem nova chamada a `/me`.

## 9. Documentação e backlog

- `docs/sdd/01-specify.md`: §2 (o `User.pix` guarda a forma limpa) e §3.6 (Pix: o gerador devolve `422` para chave inválida; `/me` e o perfil trazem `pix_status`). Versão sobe.
- `docs/sdd/06-context-backend.md`: convenção "chave Pix só passa por `PixKey`; o BR Code tem o teto do campo `26` (56 com descrição, 77 sem)". `docs/sdd/05-context-frontend.md`: convenção "tipo e máscara da chave em `utils/pixKey.ts`; o aviso do topo é o `PixKeyAlert`". Versões sobem.
- **Backlog** (um arquivo por ideia, ID livre conferido em `origin/dev` na hora de criar, porque a outra sessão também cria itens): (1) o "NOVEMAX" como destinatário que o banco mostra; (2) o modal do avatar (frente 2); (3) a opção de privacidade de Pix e WhatsApp (frente 3).

## 10. Compatibilidade (Constitution §4.1) e riscos

- **Aditivo:** `pix_status` em `GET /api/me` e na resposta de `PUT /api/user/profile`. Sem migration, sem coluna nova (Constitution §4.2).
- **A única restrição de contrato é de entrada (D2-A, mantida por ele em 2026-12-11):** `PUT /api/user/profile` e `POST /api/user/pix` passam a recusar chave com pontuação (`422`). O formato das respostas existentes não muda. O único cliente hoje é o web, publicado junto com o backend na promoção; o app Flutter ainda não existe. **Risco, pequeno:** uma aba aberta desde antes do deploy (com o front antigo, que manda a chave como foi digitada) que salve CPF, CNPJ ou celular leva `422` com a mensagem de chave inválida; nada é gravado, os pagamentos não são afetados e recarregar a página resolve. A alternativa B (o servidor também limpar a pontuação) evitaria esse erro, ao custo de mais código e de duas formas aceitas para o mesmo dado. Para 11 dígitos puros, A e B se comportam igual: CPF se fechar os dígitos verificadores, senão rejeita.
- **Novo `422` em `GET /api/pix/generate`** para chave inválida, onde antes saía um código que o banco recusava. O único chamador trata erro e mostra a mensagem.
- **Segurança:** toca Pix e rotas de usuário. `security-reviewer` antes do PR. O `422` do gerador só nomeia quem o pagador já enxerga (checagem de grupo anterior).
- **Residual aceito (specify §2.7):** um celular de 11 dígitos que também fecha os dígitos de CPF passa como CPF.

## 11. Ordem de execução

Há dependência: o §1 (CRC e limite) não depende de nada e abre a feature, o que deixa o conserto mais urgente pronto primeiro; o §2 (`PixKey`) vem antes de §3, §4 e §5, que o usam; o §6 (util do front) antes do §7 e do §8; o §8 precisa de `pix_status` pronto no backend (§5). Documentação (§9) e o fechamento por último. As tasks de backend vêm todas antes das de frontend, para o front nascer contra a API final.

- **Faixa de TASK:** 750 a 764. A faixa 728 a 746 é do item 172 (outra sessão, branch `feature/20261211-meus-gastos-extrato-e-por-categoria`, ainda não mergeada); conferir `origin/dev` antes de abrir o PR e renumerar se colidir.
- **Branch:** o ADR-003: a primeira task direto na `feature/20261211-chave-pix-tipada-e-crc`; da segunda em diante, uma branch por task, mergeada `--no-ff` na da feature. Um único PR contra `dev` no fim, depois de `security-reviewer` e `pr-readiness-checker`. Push sempre com refspec (a branch não tem upstream de propósito).
- **Ambiente:** o worktree nasce sem `vendor/` e sem `node_modules/`: `composer install` em `backend/` e `npm ci` em `frontend/` antes da TASK-750. O `.env.testing` não é versionado e é removido no fim. O container `mysql-expense-test` (porta 3307) é compartilhado com a outra sessão: suítes cheias só com a outra sessão sem rodar teste, por causa das falhas intermitentes já conhecidas (backlog 130 e 145). Para a validação local dele: backend e Vite em portas que a outra sessão não ocupe (8002 e 3002 se 8001 e 3001 estiverem em uso).
- **Execução:** modo nativo, parando depois de cada task para ele conferir (como nas features anteriores; ele pode mudar).
- **Validação local dele** (gate "antes do merge"): abrir o perfil com chave antiga inválida (aviso e correção em um clique), cadastrar um CPF, um celular e um e-mail, e gerar o Pix de uma chave válida e de uma inválida.
