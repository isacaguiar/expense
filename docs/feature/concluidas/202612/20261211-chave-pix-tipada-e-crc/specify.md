# Specify — Chave Pix com tipo e máscara e CRC do código Pix

> Feature: o código Pix gerado pelo app deixa de ser recusado pelo banco. Duas causas verificadas: o CRC do código sai sem zeros à esquerda em cerca de 1 de cada 16 códigos, e a chave Pix é texto livre, então CPF com pontos ou celular com parênteses entram no código como foram digitados. Origem: relato do dono (2026-12-11), que pagou manualmente depois que o código do app falhou; surgiu no brainstorm do modal do avatar e virou feature própria, a primeira de três frentes (1. esta; 2. modal do avatar; 3. opção de privacidade do Pix e do WhatsApp).

Versão: 1.2 · Criado em: 20261211 · v1.2 em 20261211 (TASK-765, pedida por ele depois da revisão de segurança: o e-mail deixa de aceitar aspas, colchetes e caractere de controle, que o `filter_var` aceitava) · v1.1 em 20261211 (aprovado pelo dono, com D1 a D5 como recomendado; precisões P1 a P6 vindas do plan, ver `plan.md` §0; justificativa da D2 corrigida e D2-A mantida por ele)

---

## 1. Problema

Ao pagar um Pix pelo QR Code ou pelo "copia e cola" gerado no app (`GET /api/pix/generate`, `PixPaymentDialog`), o banco recusou o código e o pagamento teve de ser feito à mão. Há duas causas, ambas conferidas no código, e uma terceira leitura vem dos dados de produção.

**Causa A: CRC sem zeros à esquerda.** `PixPayload::crc16` devolve `strtoupper(dechex($result))` ([PixPayload.php:110](../../../../../backend/app/Helpers/PixPayload.php)), e o campo `63` é montado com o tamanho real desse texto ([PixPayload.php:89](../../../../../backend/app/Helpers/PixPayload.php)). Quando o CRC vale menos de `0x1000`, o campo sai com 3 caracteres ou menos (`6303A42` em vez de `63040A42`), e todo banco recusa o código. Medido com o gerador real (20.000 códigos, chave e valor fixos, `txid` como em `PixController`): **1.223 inválidos (6,1%, cerca de 1 em 16)**. Como o `txid` muda a cada geração, fechar e reabrir o diálogo costuma dar um código bom, o que explica um erro intermitente.

**Causa B: a chave Pix é texto livre.** O campo da tela é um `TextField` sem máscara, tipo ou validação ([Profile.tsx:244-250](../../../../../frontend/src/pages/Profile.tsx)). As duas rotas que gravam a chave só exigem `string|max:100` (`UserController::atualizarPix`, [UserController.php:18](../../../../../backend/app/Http/Controllers/UserController.php); `UserController::updateProfile`, [UserController.php:46](../../../../../backend/app/Http/Controllers/UserController.php)) e gravam como veio. O gerador entrega `$user->pix` ao `PixPayload` sem limpeza ([PixController.php:29](../../../../../backend/app/Http/Controllers/PixController.php), [PixPayload.php:71](../../../../../backend/app/Helpers/PixPayload.php)). O BR Code só aceita a forma canônica: CPF e CNPJ só com dígitos, celular como `+55…`, e-mail, ou chave aleatória com hífens.

**Dados de produção (2026-12-11).** Uma contagem por formato, sem ler nenhuma chave, mostrou que a maior parte das chaves cadastradas é de 11 dígitos puros (ambíguos: CPF ou celular sem `+55`) e que uma parte delas tem a forma de celular (DDD + 9 + 8 dígitos). Há também um celular com pontuação, e só uma minoria é e-mail. A estimativa é de que **mais da metade das chaves cadastradas hoje quebra o código no banco**. Nenhuma chave tem espaço sobrando nas pontas.

**Limite não visto antes.** O campo `26` do BR Code leva um comprimento de 2 dígitos, ou seja, no máximo 99 caracteres. Com a descrição fixa `Pagamento via Pix` (21 caracteres com o cabeçalho) e o identificador `br.gov.bcb.pix` (18), sobram **56 caracteres para a chave**. Uma chave de e-mail maior que isso estoura o campo e gera um código inválido, hoje e depois desta feature, a menos que se trate (D4).

## 2. Requisitos

Decisões do dono (2026-12-11): uma feature só, com o CRC como primeira task (D1 do brainstorm, opção A); sem migração dos dados atuais, com aviso ao usuário (D2, opção B); o gerador recusa chave inválida com mensagem clara; alerta para quem tem chave inválida.

### 2.1 O CRC sai sempre com 4 caracteres

`PixPayload::crc16` devolve sempre 4 caracteres hexadecimais maiúsculos, completando com zeros à esquerda. Teste de regressão: um código cujo CRC calculado tem zero à esquerda termina em `6304` + 4 caracteres, e uma amostra grande de códigos gerados com `txid` variável nunca termina de outra forma. Primeira task da feature, independente do resto.

### 2.2 Tipos de chave e forma guardada

| Tipo | Máscara na tela | Forma guardada | Validação no servidor |
|---|---|---|---|
| CPF | `000.000.000-00` | 11 dígitos | 11 dígitos e dígitos verificadores (D1) |
| CNPJ | `00.000.000/0000-00` | 14 dígitos | 14 dígitos e dígitos verificadores (D1) |
| Celular | `(00) 00000-0000` | `+55` + DDD + 9 dígitos, ex.: `+5571999999999` | DDD + 9 + 8 dígitos (celular, igual à regra do WhatsApp) |
| E-mail | sem máscara | minúsculas, sem espaços nas pontas | formato de e-mail, sem aspas, sem colchetes e sem caractere de controle, até 77 caracteres (o que cabe no campo `26` sem a descrição, D4) |
| Aleatória | sem máscara | minúsculas, com os hífens (fazem parte da chave) | UUID, 36 caracteres |

O tipo **não é guardado**: a forma guardada já o identifica (`+` no começo é celular, `@` é e-mail, 11 dígitos é CPF, 14 é CNPJ, UUID é aleatória). Sem coluna nova e sem migration.

### 2.3 O servidor valida e só aceita a forma canônica

Os dois pontos de escrita (`PUT /api/user/profile` e `POST /api/user/pix`, este sem tela hoje mas de pé no servidor) passam a validar a chave contra a tabela de 2.2. Chave fora de qualquer tipo volta com `422` e mensagem em português. Campo vazio continua gravando `null` (a chave é opcional no perfil, como hoje). A máscara é só da tela, e o front envia a forma limpa (D2). Duas precisões do plan: o servidor também normaliza e-mail e chave aleatória (minúsculas, sem espaços nas pontas), porque isso não cria ambiguidade (P1); e `PUT /api/user/profile` só valida a chave quando o valor **mudou** em relação ao gravado, para quem tem chave antiga inválida poder trocar o nome sem ser barrado, enquanto `POST /api/user/pix` sempre valida (P2).

### 2.4 O perfil escolhe o tipo, mascara e reabre com o tipo certo

Um seletor "Tipo da chave" acima do campo define a máscara e a validação na tela. Não dá para adivinhar o tipo pelo que foi digitado, porque 11 dígitos são CPF ou celular com DDD.

```
Tipo da chave  [ Celular          v]
Chave Pix      [ (71) 99999-9999   ]
```

Ao abrir o perfil, o tipo é deduzido da forma guardada. Chave guardada que não bate com nenhum tipo válido (legado) abre como **tipo não reconhecido**: um aviso junto do campo pede para escolher o tipo e digitar a chave de novo, e o salvamento só é aceito com uma chave válida.

### 2.5 O gerador de Pix recusa chave inválida com mensagem clara

`GET /api/pix/generate` valida a chave guardada com a mesma regra de 2.2 antes de montar o código. Se for inválida, responde `422` com uma mensagem do tipo "A chave Pix de Fulana parece inválida. Peça para ela revisar a chave no perfil." O `PixPaymentDialog` já mostra a mensagem que a API devolve ([PixPaymentDialog.tsx:81](../../../../../frontend/src/components/PixPaymentDialog.tsx)), então quem paga vê o motivo em vez de um QR que o banco rejeita sem explicar. O `400` "Usuário não tem chave Pix." continua como está.

### 2.6 Alerta para quem tem chave inválida

`GET /api/me` ganha um campo **aditivo** (`pix_status`: `ok`, `invalid` ou `none`; o nome fecha no plan), calculado com a mesma regra de 2.2 ([AuthController.php:53-59](../../../../../backend/app/Http/Controllers/AuthController.php)), e a resposta de `PUT /api/user/profile` traz o mesmo campo para o aviso sumir ao salvar, sem recarregar (P6). Os dois shells já chamam `/me` (`GroupShellLayout.tsx:38` e `SimpleShellLayout.tsx:21`), então não há requisição nova. Quando o status é `invalid`, aparece um aviso no topo das telas logadas, com um botão que leva ao perfil:

```
⚠ Sua chave Pix precisa de revisão: do jeito que está, o pagamento por QR Code pode falhar.  [Atualizar chave]
```

Quem não tem chave (`none`) não vê nada. O aviso some assim que a chave é corrigida. Na tela `/profile` vale o aviso junto do campo (2.4), não o do topo. Sem migração, este aviso e o do perfil são o caminho para limpar os dados atuais; quem nunca abre o perfil continua protegido pela mensagem de 2.5.

### 2.7 Chaves já gravadas: sem migração

Decisão do dono, com base na contagem de produção: poucas pessoas têm chave, a migração rodaria sozinha na promoção para `main` e sobrescreveria o texto digitado sem como desfazer, e a faixa maior (11 dígitos puros) é ambígua, então a migração não a resolveria por completo. Quem decide o tipo da própria chave é a própria pessoa (2.4 e 2.6). Risco aceito: um celular que por acaso fecha os dígitos verificadores de CPF (cerca de 1 em 100) passa como CPF; não há como distinguir sem a pessoa.

### 2.8 Decisões a aprovar

Valem as recomendações se o specify for aprovado sem mexer nelas.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | Conferir dígitos verificadores de CPF e CNPJ | A) sim<br>B) só o formato | **A** | Pega erro de digitação antes de o banco recusar. É barato, e a regra é determinística. O custo é recusar um CPF digitado errado de propósito em testes. |
| D2 | O que o servidor aceita | A) só a forma canônica (o front limpa a máscara)<br>B) também com máscara, limpando no servidor | **A** | Uma forma só no contrato, e o app Flutter futuro já nasce nela. O custo é pequeno: uma aba aberta desde antes do deploy, ainda com o front antigo, leva `422` ao salvar CPF, CNPJ ou celular até recarregar a página; nada é gravado. Em B o servidor limparia a pontuação, ao custo de mais código e de duas formas aceitas para o mesmo dado. Para 11 dígitos puros, A e B se comportam igual (CPF se fechar os dígitos verificadores, senão rejeita). Mantida por ele em 2026-12-11, já sabendo disso. |
| D3 | O aviso do topo pode ser dispensado | A) fixo até corrigir<br>B) dispensável na sessão (volta no próximo login)<br>C) dispensável por vários dias | **B** | Quem não pode corrigir agora não fica com a tela ocupada, e o aviso volta até a chave ser corrigida. A é incômodo; C exige guardar a data no servidor ou no navegador. |
| D4 | Chave de e-mail acima de 56 caracteres | A) omitir a descrição `Pagamento via Pix` quando a chave não couber<br>B) recusar a chave no cadastro | **A** | A descrição não é necessária para o banco pagar. Em B uma chave de e-mail legítima, só que longa, deixaria de poder ser cadastrada. |
| D5 | Aviso por outro canal (WhatsApp ou e-mail) além do banner | A) não<br>B) sim, automático | **A** | São poucas pessoas e o dono as avisa direto. `notify_whatsapp` é um opt-in para avisos de pagamento e não deve ser usado para isso. |

## 3. Fora de escopo desta feature

- O modal do avatar e a opção de privacidade "mostrar meu Pix e WhatsApp aos membros" (frentes 2 e 3, nesta ordem): dependem desta feature, e o modal passa a mostrar uma chave já limpa.
- O nome "NOVEMAX" como destinatário que o banco mostra ao pagador ([PixController.php:31](../../../../../backend/app/Http/Controllers/PixController.php)): decisão de produto, candidato a backlog.
- Migrar ou apagar os dados já gravados (2.7).
- Mascarar o WhatsApp de outro jeito: continua guardado com a máscara `(00) 00000-0000`, e o backend já o converte ao enviar (`PhoneNumber::toApiFormat`).
- Trocar o lookup de `GET /pix/generate` de e-mail para `user_id` e enviar `has_pix` em vez da chave (item 091 do backlog, e a frente 3).
- Mostrar a chave Pix na tela de quem a recebe.

Esta feature toca Pix e rotas de usuário, então o `security-reviewer` entra antes do PR (`CLAUDE.md`). As mudanças de contrato são aditivas (campo novo em `/me`) ou restringem a entrada (`422` na escrita da chave e no gerador); a Constitution §4.1 é conferida no plan.
