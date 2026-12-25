<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountLifecycleService;
use App\Support\DeletionLedger;
use Illuminate\Console\Command;

/**
 * Reaplica as exclusões de conta depois de restaurar um backup (feature 20261225-politica-backup-banco-producao,
 * plan §3.2, R8, D5): o dump restaurado tem as contas excluídas depois dele como ativas, e esta rotina lê o registro
 * `storage/app/ledger/exclusoes.jsonl` (`DeletionLedger`) e refaz a anonimização de cada uma, pelo mesmo
 * `AccountLifecycleService::anonymize` da API e do `account:delete`.
 *
 * Idempotente: conta já anonimizada ou ausente do banco restaurado é pulada. Não reenvia o aviso por e-mail nem
 * regrava o registro. A saída traz contagens e ids, **nunca** nome, e-mail nem descrição. Código de saída diferente
 * de 0 quando alguma conta fica bloqueada por pendência num grupo (o operador trata à mão).
 */
class ReapplyDeletions extends Command
{
    protected $signature = 'account:reapply-deletions {--dry-run : só mostra o que seria reaplicado, sem gravar}';

    protected $description = 'Refaz a exclusão das contas registradas depois de restaurar um backup; use --dry-run primeiro';

    public function handle(AccountLifecycleService $accounts): int
    {
        $dryRun = (bool) $this->option('dry-run');
        ['ids' => $ids, 'ignored' => $ignored] = DeletionLedger::read();

        if ($ids === []) {
            $this->info('Registro de exclusões vazio ou ausente: nada a reaplicar.');
            if ($ignored > 0) {
                $this->warn($ignored.' linha(s) malformada(s) ignorada(s).');
            }

            return self::SUCCESS;
        }

        $applied = 0;
        $already = 0;
        $missing = 0;
        $blocked = 0;

        foreach ($ids as $id) {
            $user = User::find($id);

            if ($user === null) {
                $missing++;

                continue;
            }

            if ($user->isAnonymized()) {
                $already++;

                continue;
            }

            $report = $accounts->anonymize($user, dryRun: $dryRun, replay: true);

            if ($report['blocking'] !== []) {
                $blocked++;
                $this->error('Conta '.$id.' tem pendências nos grupos; nada foi alterado:');
                foreach ($report['blocking'] as $item) {
                    $this->line(sprintf('  group_id=%d expense_id=%d reason=%s', $item['group_id'], $item['expense_id'], $item['reason']));
                }

                continue;
            }

            $applied++;
            $this->line('Conta '.$id.($dryRun ? ' seria excluída.' : ' excluída.'));
        }

        $this->info(sprintf(
            '%s: %d reaplicada(s), %d já excluída(s), %d ausente(s) no banco, %d bloqueada(s), %d linha(s) ignorada(s).',
            $dryRun ? 'Simulação' : 'Reaplicação', $applied, $already, $missing, $blocked, $ignored,
        ));

        if ($dryRun) {
            $this->comment('Nada foi gravado (--dry-run).');
        }

        return $blocked > 0 ? self::FAILURE : self::SUCCESS;
    }
}
