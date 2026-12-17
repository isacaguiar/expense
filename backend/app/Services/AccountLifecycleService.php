<?php

namespace App\Services;

use App\Mail\AccountDeactivatedMail;
use App\Models\Group;
use App\Models\GroupInvitation;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserPreCreate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * O único lugar que altera o estado de uma conta (feature 20261116-exclusao-de-conta, plan §3):
 * desativar, reativar e anonimizar. Esta classe cresce nas tasks seguintes; por ora `deactivate`, `reactivate` e a fase 1 do `anonymize`.
 */
class AccountLifecycleService
{
    /**
     * Desativa a conta (R1, RD1): uma escrita só, sem lock de grupo e sem tocar em mais nada. Despesas, parcelas,
     * participações, "Meus gastos" e o adiantamento ficam como estão (R17, CA-42). O aviso único por e-mail
     * sai depois da escrita; se falhar, vira `Log::error` só com o `user_id` e a desativação continua valendo.
     */
    public function deactivate(User $user): void
    {
        $user->forceFill(['deactivated_at' => now()])->save();

        Log::info('Conta desativada', ['user_id' => $user->id]);

        try {
            Mail::to($user->email)->send(new AccountDeactivatedMail($user->name));
        } catch (Throwable $e) {
            Log::error('Falha ao enviar o aviso de conta desativada', [
                'user_id' => $user->id,
                'exception' => $e::class,
            ]);
        }
    }

    /**
     * Reativa a conta: limpa `deactivated_at` e grava `sessions_valid_after` numa escrita só (plan C5).
     *
     * O middleware `account.active` recusa o token cujo `iat` é estritamente menor que `sessions_valid_after`,
     * então um token emitido antes da desativação nunca volta a valer e o emitido a partir daqui vale. A coluna
     * é `timestamp` sem fração (o MySQL arredonda): `startOfSecond()` evita que o arredondamento suba 1 s e
     * deixe um token emitido no mesmo instante antes da marca.
     */
    public function reactivate(User $user): void
    {
        $user->forceFill([
            'deactivated_at' => null,
            'sessions_valid_after' => now()->startOfSecond(),
        ])->save();
    }

    /**
     * Exclusão definitiva, em duas fases na mesma transação (plan §3). **Esta task entrega só a fase 1**: levanta
     * os bloqueios nos grupos dela e devolve o relatório; a fase 2 (gravar) entra nas tasks 873 a 877, então por
     * ora nada é alterado, nem com `dryRun: false`.
     *
     * Fase 1: reúne os grupos ativos de que ela é membro e, para cada um, os bloqueios de saída
     * (`MemberExitBlockers`), de **todos** os grupos, para devolver a lista completa. Sem `dryRun`, trava cada
     * grupo (`lockForUpdate`) em ordem **crescente** de `id`, a mesma ordem da saída, para não dar deadlock com
     * quem sai de dois grupos ao mesmo tempo. Com `dryRun` lê sem travar e sem abrir transação.
     *
     * @return array{
     *     groups_count: int,
     *     blocking: list<array{group_id: int, group_name: string, expense_id: int, description: string, reason: string}>,
     *     counts: array<string, int>
     * }
     */
    public function anonymize(User $user, bool $dryRun = false): array
    {
        if ($dryRun) {
            return $this->levantar($user, lock: false);
        }

        return DB::transaction(fn () => $this->levantar($user, lock: true));
    }

    /** @return array{groups_count: int, blocking: list<array<string, mixed>>, counts: array<string, int>} */
    private function levantar(User $user, bool $lock): array
    {
        $groupIds = DB::table('ex_groups_members')
            ->join('ex_groups', 'ex_groups.id', '=', 'ex_groups_members.group_id')
            ->where('ex_groups_members.user_id', $user->id)
            ->where('ex_groups.deleted', false)
            ->orderBy('ex_groups.id')
            ->pluck('ex_groups.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $blocking = [];
        foreach ($groupIds as $groupId) {
            $group = $lock ? Group::lockForUpdate()->find($groupId) : Group::find($groupId);
            if ($group === null || $group->deleted) {
                continue;
            }

            foreach (app(MemberExitBlockers::class)->for($group, $user->id) as $item) {
                $blocking[] = ['group_id' => $group->id, 'group_name' => $group->name] + $item;
            }
        }

        return [
            'groups_count' => count($groupIds),
            'blocking' => $blocking,
            'counts' => [
                'groups_created' => Group::where('created_by', $user->id)->count(),
                'notifications' => Notification::where('user_id', $user->id)->count(),
                'pending_invitations' => GroupInvitation::where('user_id', $user->id)
                    ->where('status', GroupInvitation::STATUS_PENDING)->count(),
                'pre_registrations' => UserPreCreate::where('email', $user->email)->count(),
            ] + app(PersonalSpendingPurger::class)->countForUser($user->id),
        ];
    }
}
