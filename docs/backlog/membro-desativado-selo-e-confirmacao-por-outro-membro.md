# Membro com a conta desativada: selo no grupo e confirmação de parcelas por outro membro

ID: 189
Origem: feature `docs/feature/concluidas/202611/20261116-exclusao-de-conta/` (D6-B e D7-C do specify, RK10, conversa de 2026-11-16); item 072
Criado em: 2026-11-16
Prioridade: BAIXA
Status: Aberto

## Descrição
A 072 escolheu, para a conta **desativada**, que os outros membros **não vejam nada de diferente** (D6-A) e que o credor possa desativar com parcelas a receber, apenas **avisado** no diálogo (D7-A). O custo conhecido (RK10): o credor desativado parece ativo e as parcelas dele ficam **sem confirmação por ninguém** até ele reativar, porque só o credor confirma o pagamento (`pay()`).

Duas melhorias descartadas por enquanto, a reabrir **se isso virar um problema real**:

- **Selo "desativada"** ao lado do nome nas telas do grupo (lista de membros, resumo, acertos), para os devedores entenderem por que a parcela não é confirmada. Cria uma tela nova e expõe um estado privado, então precisa de uma decisão de privacidade.
- **Liberar outro membro a confirmar** as parcelas de um credor desativado. Muda uma **regra de dinheiro** ("só o credor confirma"), então exige specify próprio e provável decisão humana sobre quem pode confirmar e como se evita abuso (a feature `docs/feature/concluidas/202611/20261110-quem-paga-se-declara-e-credor-recusa/` já tem o desenho do credor aceitar ou recusar comprovante).

## Por que importa
Sem isso, o grupo de um credor desativado fica com acertos pendentes sem explicação. Hoje a pausa é rara e reversível a qualquer hora. Depende da 072 em produção.

Tipo sugerido: backend e frontend
