# Política de backup do banco de produção

ID: 200
Origem: conferência do mantenedor na TASK-903 da feature `docs/feature/concluidas/202611/20261116-exclusao-de-conta/`, em 2026-12-18: a tela Backup do cPanel diz que não há backups automáticos na conta, e o mantenedor confirmou que não faz backups manuais
Criado em: 2026-12-18
Prioridade: ALTA
Status: Aberto

## Descrição
Hoje o banco `isacag00_expense` (grupos, despesas, comprovantes, contas) não tem nenhuma cópia de segurança: o cPanel não gera backup automático e ninguém baixa cópias à mão. Uma falha do servidor, um `migrate` com defeito ou uma exclusão por engano perde tudo sem volta. O mantenedor registrou que, com poucos usuários, a prioridade foi estabilizar a aplicação antes; este item guarda a decisão de voltar ao assunto.

A política precisa decidir: frequência (por exemplo diária), onde a cópia fica (fora do servidor), quantas cópias e por quantos dias, quem testa a restauração e com que frequência, e como isso convive com a exclusão de conta (uma cópia antiga ainda tem os dados de quem pediu para sair; o prazo máximo da cópia passa a ser o prazo máximo dessa retenção e entra na Política de Privacidade).

## Por que importa
Sem cópia, um incidente é irreversível. E a Política de Privacidade hoje precisa dizer que não há cópias; quando houver, ela tem de informar o prazo, e uma restauração tem de reaplicar as exclusões já feitas (a conta excluída não pode voltar).

Tipo sugerido: infra e documentação (ADR se mexer na arquitetura de deploy)
