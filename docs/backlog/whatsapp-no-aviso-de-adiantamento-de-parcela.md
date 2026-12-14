# WhatsApp no aviso de adiantamento de parcela

ID: 168
Origem: docs/feature/concluidas/202611/20261129-adiantamento-de-parcela/plan.md §6 e P5 (desvio de D11, specify R15)
Criado em: 2026-11-30
Prioridade: BAIXA
Status: Aberto

## Descrição
O adiantamento de parcela avisa só pelo sino (`prepayment_submitted` ao credor e `prepayment_decided` a quem enviou e ao devedor). O specify D11 previa também o WhatsApp ao credor, como no acerto, e a feature saiu sem ele.

O WhatsApp usa um **template aprovado pela Meta** por tipo de aviso (`config('services.whatsapp.templates.*')`, `ADR-006`). Reaproveitar o do acerto (`comprovante_acerto_confirmado`) mentiria na mensagem, que fala de acerto de ciclo. Um aviso novo exige um template novo, aprovado fora do código.

## Por que importa
O credor só vê que há um adiantamento a decidir se abrir o app ou o sino. Quem usa o WhatsApp como canal principal pode demorar a decidir, e o adiantamento só vale depois do aceite (R5), o que deixa o devedor com a parte "não paga" por mais tempo.

## Como seria
1. Submeter o template novo à Meta (texto sem dado sensível: quem enviou e o valor; nada de comprovante, nota ou motivo).
2. Chave nova em `config/services.php` (`templates.prepayment_submitted`) com default, e a secret no deploy (atenção ao item 047: secret ausente vira string vazia e anula o default).
3. `WhatsAppNotifier` e chamada junto de `Notifier::prepaymentSubmitted`, respeitando a mesma janela de 24 h por parcela e devedor.
4. Decidir se `prepayment_decided` também vai (hoje só o credor era previsto).

## Gatilho
Quando houver o template aprovado pela Meta, ou quando o uso mostrar que o credor demora a decidir por não ver o sino.
