# Exclusão automática de conta desativada depois de N meses (e o agendador que isso exige)

ID: 188
Origem: feature `docs/feature/concluidas/202611/20261116-exclusao-de-conta/` (D8-B do specify, conversa de 2026-11-16); item 072
Criado em: 2026-11-16
Prioridade: BAIXA
Status: Aberto

## Descrição
A 072 entrega a **desativação sem prazo** (D8-A): a conta pode ficar pausada para sempre, com os dados dela intactos. Esta é a alternativa descartada por enquanto (D8-B): depois de N meses sem reativar, a conta é **anonimizada sozinha**, pelo mesmo `AccountLifecycleService::anonymize` da 072, com um aviso por e-mail antes.

O que bloqueia hoje é o agendador. `backend/app/Console/Kernel.php` não agenda nada (a linha de exemplo está comentada), não há `schedule:run` em nenhum workflow, e o ADR-006 registra que a hospedagem (cPanel) não tem processo persistente nem `schedule:run` confiável; a saída que ele cita é um cron do cPanel. O projeto vem fugindo do cron: o item 110 resolve o lembrete da carência com um gatilho na leitura, não por data.

Escopo a definir no specify:

- **N** e o texto da política de privacidade (a retenção de conta desativada passa a ter prazo).
- **O agendador:** uma linha de cron no cPanel chamando `php artisan schedule:run` por minuto (ação do mantenedor, documentada no deploy), ou a alternativa sem cron, uma varredura preguiçosa disparada por um acesso qualquer (o padrão do 110), que é mais frágil.
- Um comando agendado (por exemplo `account:purge-deactivated`) e um **aviso por e-mail antes** da exclusão (por exemplo 30 dias), que ainda permite reativar.
- O mesmo agendador serviria ao expurgo de `ex_user_pre_create` (item 044).

## Por que importa
Conta desativada para sempre é dado pessoal retido sem prazo. Com a base pequena de hoje não pesa; passa a pesar se as desativações crescerem. Depende da 072 em produção.

Tipo sugerido: backend (com infra: cron do cPanel)
