<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountLifecycleService;
use Illuminate\Console\Command;

/**
 * Exclusão de conta pelo operador (feature 20261116-exclusao-de-conta, plan §7, R14, D5-A): atende o pedido feito
 * fora do app, depois de o operador confirmar a identidade (runbook em `docs/tutorials/EXCLUSAO-DE-CONTA-OPERADOR.md`).
 *
 * Usa `AccountLifecycleService::anonymize`, o mesmo caminho da API, e aceita conta ativa **ou** desativada. Com
 * `--dry-run` só relata. A saída traz contagens e ids, **nunca** nome, e-mail nem descrição; o e-mail digitado
 * não é repetido. Código de saída diferente de 0 quando a conta não existe ou há bloqueio.
 */
class DeleteAccount extends Command
{
    protected $signature = 'account:delete {email : e-mail cadastrado da conta} {--dry-run : só mostra o que seria removido, sem gravar}';

    protected $description = 'Exclui definitivamente (anonimiza) uma conta a pedido do titular; use --dry-run primeiro';

    public function handle(AccountLifecycleService $accounts): int
    {
        $user = User::where('email', (string) $this->argument('email'))->first();

        if ($user === null) {
            $this->error('Conta não encontrada.');

            return self::FAILURE;
        }

        if ($user->isAnonymized()) {
            $this->info('Conta '.$user->id.' já está excluída: nada a fazer.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $report = $accounts->anonymize($user, dryRun: $dryRun);

        if ($report['blocking'] !== []) {
            $this->error('Conta '.$user->id.' tem pendências nos grupos; nada foi alterado:');
            foreach ($report['blocking'] as $item) {
                $this->line(sprintf('  group_id=%d expense_id=%d reason=%s', $item['group_id'], $item['expense_id'], $item['reason']));
            }

            return self::FAILURE;
        }

        $this->info(($dryRun ? 'Simulação' : 'Exclusão').' da conta '.$user->id.' ('.$report['groups_count'].' grupo(s)):');
        foreach ($report['counts'] as $table => $count) {
            $this->line('  '.$table.': '.$count);
        }

        if ($dryRun) {
            $this->comment('Nada foi gravado (--dry-run).');
        } else {
            $this->info('Conta '.$user->id.' excluída.');
        }

        return self::SUCCESS;
    }
}
