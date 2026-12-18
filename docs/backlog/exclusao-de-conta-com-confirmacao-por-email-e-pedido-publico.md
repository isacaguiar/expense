# Exclusão de conta com confirmação por e-mail e pedido público no site

ID: 190
Origem: feature `docs/feature/concluidas/202611/20261116-exclusao-de-conta/` (D1-B e D5-B do specify, RK4 e RK8, conversa de 2026-11-16); item 072
Criado em: 2026-11-16
Prioridade: MEDIA
Status: Aberto

## Descrição
A 072 entrega a versão enxuta de duas decisões, e esta é a versão forte das duas:

- **D1-B, código por e-mail na confirmação.** Hoje, para a conta **sem senha** (criada pelo Google), a confirmação é digitar o e-mail da conta (D1-A), o que não protege contra um token roubado (vale 60 minutos). A alternativa é enviar um código ao e-mail e pedi-lo na tela, para a desativação e para a exclusão.
- **D5-B, pedido público no site.** Hoje a página `excluir-conta.php` só informa o caminho e manda o pedido por e-mail ao operador, que atende com `account:delete --dry-run` (D5-A). A alternativa é um formulário público: a pessoa informa o e-mail, recebe um link ou código e a exclusão roda sozinha, sem o operador.

Pontos a decidir no specify: endpoint público com `throttle`, **resposta única que não revela se o e-mail existe** (o item 119 mostra como o `forgotPassword` falha nisso hoje); reaproveitar o fluxo de código por e-mail do `PreRegistrationService` (hash do código, tentativas, reenvio) em vez de criar outro; anti-abuso; e o que acontece quando há bloqueio (a pessoa precisa entrar na conta para resolver). Conferir então a **exigência vigente da Play** para a URL de exclusão (a Play aceita link de exclusão, e-mail de atendimento ou formulário; https://support.google.com/googleplay/android-developer/answer/13327111).

## Por que importa
Fecha o buraco do token roubado na ação irreversível e tira o operador do caminho do pedido público. **Reabrir junto do item 074** (app na Play), quando o pedido público passa a ser exigência verificada pela loja. Depende da 072 em produção.

Tipo sugerido: backend, frontend e site
