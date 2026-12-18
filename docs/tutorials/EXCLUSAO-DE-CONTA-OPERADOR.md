# Excluir uma conta a pedido do titular (operador)

Para o pedido que chega **fora do app** (e-mail ou formulário do site). Quem está dentro do app exclui sozinho, em **Perfil**. Este roteiro usa o comando `account:delete`, que faz o mesmo que o botão do app (`AccountLifecycleService::anonymize`): tira a conta dos grupos, apaga os dados pessoais e anonimiza a linha do usuário. Despesas, parcelas, acertos e comprovantes dos outros ficam, com o nome trocado por `Conta excluída #<id>`.

A exclusão **não tem volta**. Siga a ordem.

## Checklist

1. **Confirmar a identidade.** Responda o pedido **a partir do e-mail cadastrado na conta** e peça que a pessoa confirme a exclusão por resposta. Pedido vindo de outro endereço não é atendido: peça que ela use o e-mail da conta, ou que exclua pelo app.
2. **Simular (`--dry-run`).** Rode o comando abaixo e leia o resultado. Não grava nada.
3. **Conferir o resultado.**
   - Se listar pendências (`group_id`, `expense_id`, `reason`), **pare**: a exclusão está bloqueada. Explique à pessoa que ela precisa resolver as despesas indicadas no app (`creditor_open_quotas`: parcelas a receber em aberto; `active_fixed`: despesa fixa ativa) e peça um novo pedido.
   - Se a conta não for encontrada, confira o e-mail com a pessoa. O comando nunca repete o e-mail digitado.
4. **Executar** o comando sem `--dry-run`.
5. **Responder ao titular** dizendo que a conta foi excluída. O sistema também envia um aviso ao e-mail da conta.
6. **Registrar** só o **`id`** da conta e a **data** da exclusão. Não registre nome, e-mail, Pix nem WhatsApp.

## Comandos

No diretório do Laravel em produção (`/home1/isacag00/novemax/expense/api/`):

```bash
php artisan account:delete pessoa@exemplo.com --dry-run
```

Mostra os números do que seria removido (grupos, notificações, convites pendentes, pré-cadastro e "Meus gastos") ou as pendências. Código de saída `0` quando pode excluir e `1` quando há pendência ou a conta não existe.

```bash
php artisan account:delete pessoa@exemplo.com
```

Exclui de verdade. Funciona com conta ativa **ou** desativada. Saída `Conta <id> excluída.`

Depois da exclusão o e-mail antigo deixa de existir: repetir o comando com ele responde `Conta não encontrada.` (saída `1`). Uma conta excluída aparece como `excluida-<id>@excluida.invalid`; com esse endereço o comando responde `nada a fazer` e não altera nada.

## O que o comando nunca mostra

Nome, e-mail, descrição de despesa ou nome de grupo. A saída traz só números e ids; o log traz só o `user_id`.

## Depois

- Os arquivos de log do servidor **não** são limpos pela exclusão; o prazo em que o e-mail ainda aparece neles é o da política de privacidade.
- O e-mail liberado pode ser usado para abrir uma conta nova, sem ligação com a antiga.
