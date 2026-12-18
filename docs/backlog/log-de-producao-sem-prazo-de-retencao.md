# Log de produção sem prazo de retenção

ID: 201
Origem: conferência do mantenedor na TASK-903 da feature `docs/feature/concluidas/202611/20261116-exclusao-de-conta/`, em 2026-12-18: em produção o `.env` não define `LOG_CHANNEL`, então vale o padrão de `backend/config/logging.php` (`stack` com o canal `single`)
Criado em: 2026-12-18
Prioridade: MEDIA
Status: Aberto

## Descrição
O log de produção é um arquivo único, `storage/logs/laravel.log`, que nunca é rodado (397 KB em 2026-12-17, criado em 2026-09-01): não há prazo de retenção, ele só cresce, e uma linha antiga pode trazer o e-mail de uma tentativa de login que falhou (item 191), mesmo depois de a conta ser excluída.

Proposta: `LOG_CHANNEL=daily` em produção (o canal `daily` de `config/logging.php` guarda 14 dias) pelo `ENV_*` do `deploy-backend.yml`, e a Política de Privacidade passa a citar o prazo. Cuidar de que o `storage/logs` é excluído do deploy e criado pelo `SCRIPT_AFTER`.

## Por que importa
Sem rotação o disco enche e o dado pessoal de um log antigo nunca expira. Com `daily` o prazo passa a ser conhecido e dizível na política.

Tipo sugerido: infra (config de produção e workflow de deploy)
