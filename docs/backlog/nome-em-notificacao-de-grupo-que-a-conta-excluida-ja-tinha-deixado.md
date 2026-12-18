# Nome em notificação de grupo que a conta excluída já tinha deixado sem despesa

ID: 196
Origem: achado BAIXO-3 do `security-reviewer` na TASK-895 da feature `docs/feature/concluidas/202611/20261116-exclusao-de-conta/`; `backend/app/Services/AccountLifecycleService.php` (`trocarNomeNasNotificacoes`, `gruposDela`)
Criado em: 2026-12-17
Prioridade: BAIXA
Status: Aberto

## Descrição
A exclusão troca o nome dela (`actorName`, `debtorName`, `paidByName`) nas notificações dos grupos em que ela esteve: membro atual, ou criadora, credora ou participante de despesa. Um grupo de que ela **já tinha saído antes, sem nenhuma despesa ligada a ela**, não entra no conjunto; ali as notificações dos outros (por exemplo "aceitou o convite") ficam com o nome antigo.

É o resíduo que o specify aceita (RK12: troca por nome e só dentro dos grupos dela, para limitar o efeito de homônimo), e `AccountDeleteScrubTest::test_a_notification_of_another_group_with_the_same_name_is_untouched` o fixa de propósito. Corrigir exige decidir entre trocar também por nome nesses grupos (aumenta o risco de homônimo) ou guardar o id de quem agiu nas notificações (item 187, que é a solução de fundo).

## Por que importa
O nome de uma conta excluída ainda pode aparecer no histórico de notificações de um grupo antigo. O item 187 resolve na raiz.

Tipo sugerido: backend
