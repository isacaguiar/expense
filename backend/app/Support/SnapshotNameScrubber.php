<?php

namespace App\Support;

/**
 * Troca o nome de uma conta excluída nos JSON de um fechamento selado (`ex_group_cycle_snapshots`), feature
 * 20261116-exclusao-de-conta (plan §3.1, decisão D3-B). Função pura: nada de banco, nada de efeito colateral.
 *
 * As chaves são as de `CycleSummaryService::compute`:
 *  - `balances[]`: `user_id`, `name`, `avatarUrl`;
 *  - `expenses[].payerName`, `payerAvatarUrl` e `userPayerId`;
 *  - `expenses[].participantDetails[]` (`id`, `name`, `avatarUrl`) e `expenses[].participants[]` (só os nomes, na
 *    mesma ordem de `participantDetails`).
 *
 * Em snapshot **novo** a troca é pelo id, então um homônimo de outro id não é tocado. Em snapshot **antigo**
 * (sem `user_id` no saldo, sem `userPayerId`, sem `participantDetails`) só resta o nome, e a troca é por igualdade
 * de texto (o efeito de homônimo que o specify aceita, RK12). Valores, ids e `settlements` nunca mudam; campo
 * ausente não é inventado nem lança; aplicar duas vezes dá o mesmo resultado.
 */
class SnapshotNameScrubber
{
    /**
     * @param  array<string, mixed>  $snapshot  o conteúdo de um snapshot (`balances`, `expenses`, ...)
     * @return array<string, mixed>
     */
    public static function scrub(array $snapshot, int $userId, string $oldName, string $label): array
    {
        if (isset($snapshot['balances']) && is_array($snapshot['balances'])) {
            $snapshot['balances'] = array_map(
                fn ($balance) => is_array($balance) ? self::scrubBalance($balance, $userId, $oldName, $label) : $balance,
                $snapshot['balances']
            );
        }

        if (isset($snapshot['expenses']) && is_array($snapshot['expenses'])) {
            $snapshot['expenses'] = array_map(
                fn ($expense) => is_array($expense) ? self::scrubExpense($expense, $userId, $oldName, $label) : $expense,
                $snapshot['expenses']
            );
        }

        return $snapshot;
    }

    private static function scrubBalance(array $balance, int $userId, string $oldName, string $label): array
    {
        $isHim = array_key_exists('user_id', $balance)
            ? (int) $balance['user_id'] === $userId
            : (($balance['name'] ?? null) === $oldName);

        return $isHim ? self::relabel($balance, 'name', 'avatarUrl', $label) : $balance;
    }

    private static function scrubExpense(array $expense, int $userId, string $oldName, string $label): array
    {
        $isPayer = array_key_exists('userPayerId', $expense)
            ? $expense['userPayerId'] !== null && (int) $expense['userPayerId'] === $userId
            : (($expense['payerName'] ?? null) === $oldName);

        if ($isPayer) {
            $expense = self::relabel($expense, 'payerName', 'payerAvatarUrl', $label);
        }

        if (isset($expense['participantDetails']) && is_array($expense['participantDetails'])) {
            foreach ($expense['participantDetails'] as $index => $detail) {
                if (is_array($detail) && isset($detail['id']) && (int) $detail['id'] === $userId) {
                    $expense['participantDetails'][$index] = self::relabel($detail, 'name', 'avatarUrl', $label);

                    if (isset($expense['participants']) && is_array($expense['participants']) && array_key_exists($index, $expense['participants'])) {
                        $expense['participants'][$index] = $label;
                    }
                }
            }
        } elseif (isset($expense['participants']) && is_array($expense['participants'])) {
            $expense['participants'] = array_map(fn ($name) => $name === $oldName ? $label : $name, $expense['participants']);
        }

        return $expense;
    }

    /** Põe o rótulo no nome e anula o avatar, este só quando o campo já existe (o formato não ganha chave nova). */
    private static function relabel(array $row, string $nameKey, string $avatarKey, string $label): array
    {
        $row[$nameKey] = $label;
        if (array_key_exists($avatarKey, $row)) {
            $row[$avatarKey] = null;
        }

        return $row;
    }
}
