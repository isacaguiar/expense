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
 * O √∫nico lugar que altera o estado de uma conta (feature 20261116-exclusao-de-conta, plan ¬ß3):
 * desativar, reativar e anonimizar. Esta classe cresce nas tasks seguintes; por ora `deactivate`, `reactivate` e a fase 1 do `anonymize`.
 */
class AccountLifecycleService
{
    /**
     * Desativa a conta (R1, RD1): uma escrita s√≥, sem lock de grupo e sem tocar em mais nada. Despesas, parcelas,
     * participa√ß√µes, "Meus gastos" e o adiantamento ficam como est√£o (R17, CA-42). O aviso √∫nico por e-mail
     * sai depois da escrita; se falhar, vira `Log::error` s√≥ com o `user_id` e a desativa√ß√£o continua valendo.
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
     * Reativa a conta: limpa `deactivated_at` e grava `sessions_valid_after` numa escrita s√≥ (plan C5).
     *
     * O middleware `account.active` recusa o token cujo `iat` √© estritamente menor que `sessions_valid_after`,
     * ent√£o um token emitido antes da desativa√ß√£o nunca volta a valer e o emitido a partir daqui vale. A coluna
     * √© `timestamp` sem fra√ß√£o (o MySQL arredonda): `startOfSecond()` evita que o arredondamento suba 1 s e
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
     * Exclus√£o definitiva, em duas fases na mesma transa√ß√£o (plan ¬ß3). **Esta task entrega s√≥ a fase 1**: levanta
     * os bloqueios nos grupos dela e devolve o relat√≥rio; a fase 2 (gravar) entra nas tasks 873 a 877, ent√£o por
     * ora nada √© alterado, nem com `dryRun: false`.
     *
     * Fase 1: re√∫ne os grupos ativos de que ela √© membro e, para cada um, os bloqueios de sa√≠da
     * (`MemberExitBlockers`), de **todos** os grupos, para devolver a lista completa. Sem `dryRun`, trava cada
     * grupo (`lockForUpdate`) em ordem **crescente** de `id`, a mesma ordem da sa√≠da, para n√£o dar deadlock com
     * quem sai de dois grupos ao mesmo tempo. Com `dryRun` l√™ sem travar e sem abrir transa√ß√£o.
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
            return $this->levantar($user, lock: false)['report'];
        }

        return DB::transaction(function () use ($user) {
            ['report' => $report, 'groupIds' => $groupIds] = $this->levantar($user, lock: true);

            if ($report['blocking'] !== []) {
                return $report;
            }

            $this->sairDosGrupos($user, $groupIds);
            $this->apagarDadosPessoais($user);

            // "Meus gastos" na mesma transaÁ„o (R17, D9-A): se algo falhar depois, volta tudo. O retorno passa a
            // trazer o que foi de fato apagado. O adiantamento (`ex_quota_prepayments`) n„o È tocado (CA-40).
            $report['counts'] = array_merge(
                $report['counts'],
                app(PersonalSpendingPurger::class)->forUser($user->id),
            );

            return $report;
        });
    }

    /**
     * Fase 2, parte dos grupos (R2, R3): tira a conta de cada grupo (j· travado na fase 1) pela saÌda do 086 (que apaga os
     * vÌnculos "quem paga por quem" e marca `deleted` o grupo que ficou sem membros) e solta `created_by` de todo
     * grupo que ela criou. Despesas, parcelas, acertos e o adiantamento n„o s„o tocados.
     *
     * @param  list<int>  $groupIds
     */
    private function sairDosGrupos(User $user, array $groupIds): void
    {
        foreach ($groupIds as $groupId) {
            // J· travado pela fase 1, na mesma transaÁ„o: reler sem novo `FOR UPDATE` (uma trava por grupo).
            $locked = Group::find($groupId);
            if ($locked === null) {
                continue;
            }

            app(MemberExitService::class)->exit($locked, $user->id);
        }

        Group::where('created_by', $user->id)->update(['created_by' => null]);
    }

    /**
     * Fase 2, dados pessoais soltos (R4): notificaÁıes dela, convites **pendentes** em que ela È a convidada e as
     * linhas de prÈ-cadastro com o e-mail dela. Convites j· respondidos ou que ela enviou ficam como est„o.
     */
    private function apagarDadosPessoais(User $user): void
    {
        Notification::where('user_id', $user->id)->delete();
        GroupInvitation::where('user_id', $user->id)->where('status', GroupInvitation::STATUS_PENDING)->delete();
        UserPreCreate::where('email', $user->email)->delete();
    }

    /** @return array{report: array{groups_count: int, blocking: list<array<string, mixed>>, counts: array<string, int>}, groupIds: list<int>} */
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

        return ['groupIds' => $groupIds, 'report' => [
            'groups_count' => count($groupIds),
            'blocking' => $blocking,
            'counts' => [
                'groups_created' => Group::where('created_by', $user->id)->count(),
                'notifications' => Notification::where('user_id', $user->id)->count(),
                'pending_invitations' => GroupInvitation::where('user_id', $user->id)
                    ->where('status', GroupInvitation::STATUS_PENDING)->count(),
                'pre_registrations' => UserPreCreate::where('email', $user->email)->count(),
            ] + app(PersonalSpendingPurger::class)->countForUser($user->id),
        ]];
    }
}
