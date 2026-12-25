<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Registro permanente de contas excluídas, fora do banco (feature 20261225-politica-backup-banco-producao,
 * plan §3.1, R8, D5): uma linha JSON por exclusão, só com `user_id` e `at`, nunca nome, e-mail nem outro dado pessoal.
 *
 * Fica em arquivo, no disco privado `local`, e não em tabela: uma tabela voltaria ao estado antigo junto com o dump
 * numa restauração. `account:reapply-deletions` lê o arquivo e refaz a anonimização do que o banco restaurado
 * ainda mostra como ativo. O arquivo entra no pacote de backup (`backend/scripts/backup/`).
 */
class DeletionLedger
{
    public const PATH = 'ledger/exclusoes.jsonl';

    /**
     * Acrescenta a exclusão ao registro. Roda depois do commit da exclusão: falhar aqui nunca a desfaz, vira
     * `Log::error` só com o `user_id` e a classe da exceção (nunca a mensagem, como o `Notifier::guard`).
     */
    public static function record(int $userId): void
    {
        try {
            $file = Storage::disk('local')->path(self::PATH);
            $dir = dirname($file);

            if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                throw new \RuntimeException('ledger-dir');
            }

            $line = json_encode(['user_id' => $userId, 'at' => now()->utc()->format('Y-m-d\TH:i:s\Z')]).PHP_EOL;

            // Append com trava exclusiva: duas exclusões ao mesmo tempo não misturam as linhas.
            if (@file_put_contents($file, $line, FILE_APPEND | LOCK_EX) === false) {
                throw new \RuntimeException('ledger-write');
            }
        } catch (Throwable $e) {
            Log::error('Falha ao gravar o registro de conta excluída', ['user_id' => $userId, 'exception' => $e::class]);
        }
    }

    /**
     * Os ids registrados, sem repetição e em ordem de aparição, mais quantas linhas foram ignoradas por estarem
     * malformadas. Arquivo ausente ou vazio devolve lista vazia.
     *
     * @return array{ids: list<int>, ignored: int}
     */
    public static function read(): array
    {
        $disk = Storage::disk('local');

        if (! $disk->exists(self::PATH)) {
            return ['ids' => [], 'ignored' => 0];
        }

        $ids = [];
        $ignored = 0;

        foreach (preg_split('/\R/', (string) $disk->get(self::PATH)) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }

            $data = json_decode($line, true);
            $id = is_array($data) ? ($data['user_id'] ?? null) : null;

            if (! is_int($id) || $id < 1) {
                $ignored++;

                continue;
            }

            $ids[$id] = $id;
        }

        return ['ids' => array_values($ids), 'ignored' => $ignored];
    }
}
