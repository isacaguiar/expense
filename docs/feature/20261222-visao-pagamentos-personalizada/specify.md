# Specify — Visão personalizada na tela de Pagamentos

> Feature: na tela de Pagamentos, o painel de acertos passa a mostrar, por padrão, só os acertos que o usuário **tem de pagar**, os de **quem ele paga** ("quem paga por quem") e os que os outros membros **devem a ele**, com a **Visão do grupo** a um toque. Sem mudar nenhum cálculo. Desmembrada da feature `20261222-visao-financeira-personalizada` (BL-209) por decisão do usuário em 2026-12-22. Item de backlog: BL-210.

Versão: 1.0 (conteúdo aprovado na conversa de 2026-12-22; documento aguardando aprovação) · Criado em: 20261222 · Issue: BL-210

**Depende de** `20261222-visao-financeira-personalizada`, TASK-990 (`utils/personalScope.ts`) e TASK-991 (`usePersonalView` e `PersonalViewToggle`). Não começa antes de essas duas estarem em `dev`.

**Vocabulário.** Na interface, "Quem paga por você"; nunca "dependente" nem "Responsável". **"Meu conjunto"** = o usuário logado + os membros que o indicaram como quem paga por eles, no grupo aberto (definição da feature-mãe).

---

## 1. Problema

Hoje o painel de acertos da Pagamentos (`PaymentSettlementsPanel`, abas "Valores a pagar (N)" e "Valores pagos (N)") mostra os acertos de **todos** os integrantes, com os do usuário e de quem ele paga primeiro (`orderSettlementsForViewer`, `payForUserIds`). O usuário quer ver só o que lhe diz respeito: o que ele e quem ele paga devem, e o que lhe devem.

## 2. Requisitos

- **R1 — Minha visão (padrão).** Só os acertos em que o devedor (`from_user_id`) está no meu conjunto **ou** o credor (`to_user_id`) é o próprio usuário. É a R2 da feature-mãe, reaproveitando `filterSettlementsToScope`.
- **R2 — Visão do grupo.** Como hoje, sem recorte.
- **R3 — Só o painel de acertos.** A lista "Despesas do ciclo" e a barra de filtros não mudam, em nenhuma visão.
- **R4 — Contagens.** "Valores a pagar (N)" e "Valores pagos (N)" contam só o que a visão atual mostra. A repartição entre as abas segue por `confirmedAt` (`splitSettlementsByConfirmation`), aplicada **depois** do recorte.
- **R5 — Ações intactas.** Pix, comprovante, aceite, recusa, exclusão e complemento seguem as regras de `PayableSettlementList`; o recorte só decide quais linhas existem. O credor continua vendo "Deve pagar a você" e suas ações.
- **R6 — Mesma preferência.** A visão escolhida é a mesma da Despesas (mesma chave por grupo, D1 aprovada). O vínculo vem do `GET /members` que `Payments.tsx` já lê.
- **R7 — Sem vínculo carregado.** Visão do grupo e seletor desabilitado, como na Despesas.
- **R8 — Vazio.** Sem acerto na visão: "Nenhum acerto seu neste ciclo."; a mensagem de "sem acertos no grupo" segue para o ciclo sem nenhum.
- **R9 — Nenhum cálculo muda.** Nem totais, nem compensação, nem API. A omissão é de apresentação, não barreira de segurança (a Visão do grupo continua mostrando tudo).

## 3. Decisões

| ID | Decisão | Resposta |
|---|---|---|
| D1 | Preferência da visão | Uma só por grupo, valendo para Despesas e Pagamentos (aprovada) |
| D2 | Escopo do recorte | Só o painel de acertos (aprovada) |
| D3 | Feature própria, e não extensão da BL-209 | Aprovada em 2026-12-22 |

## 4. Fora de escopo

- A lista "Despesas do ciclo" e os filtros da Pagamentos.
- "Meu total a pagar" e o atalho da Despesas (BL-209).
- Avatares nos cartões (BL-208), pagamento parcial, mudança de API, rota ou campo, endurecer a API para esconder valores (RK1 da feature-mãe).

## 5. Riscos

- **RK1.** Depender da TASK-991 da feature-mãe: se o hook mudar de assinatura, esta feature ajusta junto. Mitigação: começar só com a 991 em `dev`.
- **RK2.** Numeração de TASK: faixa 996–998; conferir contra `origin/dev` e outras branches antes do merge (a quitação antecipada usa 977–982).

## 6. Critérios de aceite

- **CA-1 (o que devo).** Devo a B e alguém por quem pago deve a C: na Minha visão vejo os dois acertos em "Valores a pagar".
- **CA-2 (o que me devem).** D me deve: "D deve pagar a você" aparece e as ações do credor continuam disponíveis.
- **CA-3 (terceiros).** Acerto entre dois membros fora do meu conjunto não aparece na Minha visão e aparece na Visão do grupo.
- **CA-4 (contagem).** As contagens das abas refletem a visão escolhida.
- **CA-5 (preferência).** A escolha feita na Despesas vale na Pagamentos, e o inverso.
- **CA-6 (sem regressão).** Na Visão do grupo e sem vínculo carregado, a tela é idêntica à de hoje; os testes atuais de `PaymentSettlementsPanel` e `Payments` passam sem edição.
- **CA-7 (celular e teclado).** Em 375 px sem rolagem horizontal; o seletor opera por teclado e diz o estado em texto.
