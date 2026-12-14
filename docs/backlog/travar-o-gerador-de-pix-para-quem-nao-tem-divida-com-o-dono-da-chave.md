# Travar o gerador de Pix para quem não tem dívida com o dono da chave

ID: 182
Origem: revisão de segurança da TASK-800 da feature `docs/feature/concluidas/202612/20261212-privacidade-do-pix-e-whatsapp-aos-membros/` (achado 1, médio, consequência da D2-A) e decisão C dele em 2026-12-13; `backend/app/Http/Controllers/PixController.php` (`gerarPix` e `compartilhaGrupo`).
Criado em: 2026-12-13
Prioridade: MEDIA
Status: Aberto

## Descrição
O `GET /api/pix/generate?email=…&valor=…` gera o QR Code e o "copia e cola" da chave de qualquer pessoa que **divida um grupo** com quem pede, sem exigir dívida, e a chave vai dentro do código (o campo da conta do BR Code é texto legível). Por isso a opção do perfil "Mostrar meu Pix e WhatsApp aos membros dos meus grupos" não impede que um membro leia a chave de quem escolheu Não: basta chamar o gerador com o e-mail da pessoa (o e-mail segue visível a todo membro) e decodificar o `copiacola`. A feature do item 175 manteve assim (D2-A: quem deve pagar precisa conseguir gerar o código) e fez o texto da opção dizer a verdade; este item é o travamento que falta.

Proposta: o gerador só atende quem tem **dívida em aberto com o dono da chave** (ou paga por quem tem, pelo "Eu pago por…"), e ignora grupo apagado (`deleted = 1`, que `compartilhaGrupo` hoje conta como grupo em comum; é o D2 do item 178).

## Por que importa
Sem o travamento, a opção é só "não mostrar na tela": a chave segue obtível por quem divide qualquer grupo, até um já apagado. Com ele, a chave só chega a quem vai pagar, que era a promessa original da D2.

## Decisões em aberto
A fechar no specify, se o item for promovido.

| # | Decisão | Opções | Recomendação | Por quê |
|---|---|---|---|---|
| D1 | O que autoriza gerar o código | A) dívida em aberto do solicitante (ou de quem ele paga) com o dono da chave, em grupo vivo<br>B) A mais os fluxos sem dívida formal que já geram Pix hoje (adiantamento de parcela, complemento, "pagar por…")<br>C) manter como está e ficar só com o texto do perfil | **B** | A sozinha quebra pagamento legítimo; B exige mapear cada chamador antes de apertar a regra. |
| D2 | Se o mapeamento do D1 mostrar muitos fluxos sem dívida | A) seguir com B do D1 mesmo assim<br>B) voltar à D2 original da feature 175: quem escolheu Não não recebe Pix pelo app | **A**, e B só se o custo explodir | Bloquear de vez tira o sentido de cadastrar a chave: o motivo de ter Pix no app é receber. |
| D3 | Resposta quando não autorizado | A) o mesmo `403` e o mesmo corpo de hoje (sem grupo em comum)<br>B) um `403` novo, com motivo | **A** | Um corpo novo seria mais um sinal de quem tem ou não dívida; coordenar com o 178 (D1) e o 091. |

## Riscos a vigiar
- **Pode quebrar pagamento sem dívida formal.** Adiantamento de parcela (item 075), complemento do pagamento e pagamento por responsável geram Pix sem uma dívida "em aberto" do solicitante com o credor. Mapear todo uso de `PixPaymentDialog` e de `GET /pix/generate` no frontend (`GroupGrossDebtsPanel`, `GroupPositionCard`, `Payments`) e no futuro app antes de apertar.
- Um teste por fluxo que gera Pix hoje (tem de continuar passando), mais os negativos: sem dívida, grupo apagado, dívida já quitada.
- O texto do perfil (a frase "Qualquer pessoa dos seus grupos ainda consegue gerar um código de pagamento Pix para você, e esse código contém a sua chave", em `Profile.tsx`) e o tópico "O que a opção não protege" de `docs/sdd/01-specify.md` §3.6 saem ou mudam junto com o travamento.
- Mesmo trecho de código dos itens 178 (grupo apagado, e-mail inexistente) e 091 (lookup por `user_id`): fazer juntos ou numa ordem combinada, para não mexer em `compartilhaGrupo` três vezes.

## Fora deste item
- O `valor` do gerador (item 177).
- A enumeração de e-mail (178, D1, e 091).
- A opção de privacidade em si (item 175).

Tipo sugerido: backend (com ajuste de texto no frontend)
