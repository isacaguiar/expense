<?php

namespace App\Services;

use App\Mail\AccountDeactivatedMail;
use App\Mail\AccountDeletedMail;
use App\Models\Group;
use App\Models\GroupCycleSnapshot;
use App\Models\GroupInvitation;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserPreCreate;
use App\Support\AvatarStorage;
use App\Support\DeletionLedger;
use App\Support\SnapshotNameScrubber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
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
     * `$replay` é só do `account:reapply-deletions` (feature 20261225-politica-backup-banco-producao, TASK-1036).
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
    public function anonymize(User $user, bool $dryRun = false, bool $replay = false): array
    {
        if ($dryRun) {
            return $this->levantar($user, lock: false)['report'];
        }

        // Capturados antes da fase 2: depois dela a linha já não os tem (a foto sai do disco só após o commit).
        $photoPath = $user->photo_path;
        $email = $user->email;
        $name = $user->name;
        $blocked = false;

        $report = DB::transaction(function () use ($user, &$blocked) {
            // Trava a linha da conta: duas exclusões ao mesmo tempo não passam as duas (a segunda vê `anonymized_at`).
            if (User::lockForUpdate()->find($user->id)?->isAnonymized()) {
                $blocked = true;

                return ['groups_count' => 0, 'blocking' => [], 'counts' => [], 'already_anonymized' => true];
            }

            ['report' => $report, 'groupIds' => $groupIds] = $this->levantar($user, lock: true);

            if ($report['blocking'] !== []) {
                $blocked = true;

                return $report;
            }

            // Antes de sair: o conjunto de grupos dela depende da participação e da autoria que a saída apaga.
            $this->trocarNomeNosFechamentos($user);
            $this->trocarNomeNasNotificacoes($user);
            $this->sairDosGrupos($user, $groupIds);
            $this->apagarDadosPessoais($user);

            // "Meus gastos" na mesma transação (R17, D9-A): se algo falhar depois, volta tudo. O retorno passa a
            // trazer o que foi de fato apagado. O adiantamento (`ex_quota_prepayments`) não é tocado (CA-40).
            $report['counts'] = array_merge(
                $report['counts'],
                app(PersonalSpendingPurger::class)->forUser($user->id),
            );

            $this->anonimizarLinha($user);

            return $report;
        });

        if (! $blocked) {
            Log::info('Conta excluída', ['user_id' => $user->id]);
            $this->apagarFoto($user->id, $photoPath);
            $this->esquecerTokensDoCache($email);

            // Reaplicação depois de uma restauração (`account:reapply-deletions`): a exclusão já consta do registro
            // e a pessoa já foi avisada, então não grava de novo nem reenvia o e-mail.
            if (! $replay) {
                DeletionLedger::record($user->id);
                $this->avisarExclusao($user->id, $email, $name);
            }
        }

        return $report;
    }

    /** O rótulo único da conta excluída (R1), o mesmo da troca de nome nas notificações e nos fechamentos. */
    public static function rotulo(int $userId): string
    {
        return 'Conta excluída #'.$userId;
    }

    /**
     * Último passo da fase 2 (R1, R7, C1, C2): a linha de `ex_users` fica só para os registros dos outros. Rótulo
     * único, e-mail `.invalid` único por `id` (libera o e-mail real e o `google_id`), hash bcrypt de custo 4 de
     * uma senha aleatória descartada (nunca nulo, para `Auth::attempt` não lançar) e todo dado pessoal nulo.
     */
    private function anonimizarLinha(User $user): void
    {
        $user->forceFill([
            'name' => self::rotulo($user->id),
            'email' => 'excluida-'.$user->id.'@excluida.invalid',
            'password' => Hash::driver('bcrypt')->make(Str::random(64), ['rounds' => 4]),
            'pix' => null,
            'whatsapp' => null,
            'google_id' => null,
            'avatar_url' => null,
            'photo_path' => null,
            'notify_whatsapp' => false,
            'anonymized_at' => now(),
        ])->save();
    }

    /**
     * Os tokens de recuperação de senha e de convite vivem no cache, presos ao e-mail (`InvitationController`,
     * `GroupInvitationService`). A exclusão libera esse e-mail; sem isto, quem ainda tem o link antigo
     * redefiniria a senha de uma conta nova aberta com o mesmo e-mail (achado MÉDIO-1 do `security-reviewer`).
     */
    private function esquecerTokensDoCache(string $email): void
    {
        foreach (['password-reset-token:', 'invitation-token:', 'password-reset-rate:'] as $prefix) {
            Cache::forget($prefix.$email);
        }
    }

    /** Aviso único (R13) ao endereço de antes da anonimização; falha vira log só com `user_id` e não desfaz. */
    private function avisarExclusao(int $userId, string $email, string $name): void
    {
        try {
            Mail::to($email)->send(new AccountDeletedMail($name));
        } catch (Throwable $e) {
            Log::error('Falha ao enviar o aviso de conta excluída', ['user_id' => $userId, 'exception' => $e::class]);
        }
    }

    /** Depois do commit: falha vira log só com o `user_id` e não desfaz a exclusão. */
    private function apagarFoto(int $userId, ?string $photoPath): void
    {
        try {
            AvatarStorage::delete($photoPath);
        } catch (Throwable $e) {
            Log::error('Falha ao apagar a foto da conta excluída', ['user_id' => $userId, 'exception' => $e::class]);
        }
    }

    /**
     * Fase 2, parte dos grupos (R2, R3): tira a conta de cada grupo (já travado na fase 1) pela saída do 086 (que apaga os
     * vínculos "quem paga por quem" e marca `deleted` o grupo que ficou sem membros) e solta `created_by` de todo
     * grupo que ela criou. Despesas, parcelas, acertos e o adiantamento não são tocados.
     *
     * @param  list<int>  $groupIds
     */
    private function sairDosGrupos(User $user, array $groupIds): void
    {
        foreach ($groupIds as $groupId) {
            // Já travado pela fase 1, na mesma transação: reler sem novo `FOR UPDATE` (uma trava por grupo).
            $locked = Group::find($groupId);
            if ($locked === null) {
                continue;
            }

            app(MemberExitService::class)->exit($locked, $user->id);
        }

        Group::where('created_by', $user->id)->update(['created_by' => null]);
    }

    /**
     * Os grupos em que ela esteve: membro atual, ou criadora, credora ou participante de uma despesa. Precisa ser
     * lido antes de ela sair, porque a saída apaga a participação.
     *
     * @return \Illuminate\Support\Collection<int, int>
     */
    private function gruposDela(User $user): \Illuminate\Support\Collection
    {
        return collect()
            ->merge(DB::table('ex_groups_members')->where('user_id', $user->id)->pluck('group_id'))
            ->merge(DB::table('ex_expenses')->where(fn ($q) => $q
                ->where('user_creator_id', $user->id)->orWhere('user_payer_id', $user->id))->pluck('group_id'))
            ->merge(DB::table('ex_expenses_payers')
                ->join('ex_expenses', 'ex_expenses.id', '=', 'ex_expenses_payers.expense_id')
                ->where('ex_expenses_payers.user_id', $user->id)->pluck('ex_expenses.group_id'))
            ->unique()->values();
    }

    /**
     * D3-B: troca o nome dela pelo rótulo nos JSON de `ex_group_cycle_snapshots` dos grupos em que ela esteve
     * (membro atual, ou criadora, credora ou participante de uma despesa). Só `balances` e `expenses` mudam, pelo
     * `SnapshotNameScrubber`; valores, ids e `settlements` ficam. Atrás de `config('account.scrub_snapshots')`
     * (a sonda da TASK-875 fixou `true`); com `false` (D3-A) nenhum snapshot é tocado. Precisa rodar com o nome
     * ainda antigo em `$user`, antes de `anonimizarLinha`.
     */
    private function trocarNomeNosFechamentos(User $user): void
    {
        if (! config('account.scrub_snapshots')) {
            return;
        }

        $groupIds = $this->gruposDela($user);

        if ($groupIds->isEmpty()) {
            return;
        }

        $label = self::rotulo($user->id);

        GroupCycleSnapshot::whereIn('group_id', $groupIds)->each(function (GroupCycleSnapshot $snapshot) use ($user, $label) {
            $content = ['balances' => $snapshot->balances, 'expenses' => $snapshot->expenses];
            $scrubbed = SnapshotNameScrubber::scrub($content, $user->id, $user->name, $label);

            if ($scrubbed !== $content) {
                $snapshot->forceFill($scrubbed)->save();
            }
        });
    }

    /**
     * R12: nas notificações dos grupos dela, `data.actorName`, `data.debtorName` e `data.paidByName` **iguais ao nome
     * antigo** viram o rótulo. Não há id nessas chaves, então a troca é por nome (comparação exata, `BINARY`) dentro
     * dos grupos dela: um homônimo no mesmo grupo também seria trocado (RK12). Não depende da D3.
     */
    private function trocarNomeNasNotificacoes(User $user): void
    {
        $groupIds = $this->gruposDela($user)->all();
        if ($groupIds === []) {
            return;
        }

        $label = self::rotulo($user->id);
        $in = implode(',', array_fill(0, count($groupIds), '?'));

        foreach (['actorName', 'debtorName', 'paidByName'] as $key) {
            DB::update(
                "UPDATE ex_notifications SET data = JSON_SET(data, '$.{$key}', ?) "
                ."WHERE group_id IN ({$in}) AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.{$key}')) = BINARY ?",
                [$label, ...$groupIds, $user->name],
            );
        }
    }

    /**
     * Fase 2, dados pessoais soltos (R4): notificações dela, convites **pendentes** em que ela é a convidada e as
     * linhas de pré-cadastro com o e-mail dela. Convites já respondidos ou que ela enviou ficam como estão.
     */
    private function apagarDadosPessoais(User $user): void
    {
        Notification::where('user_id', $user->id)->delete();
        GroupInvitation::where('user_id', $user->id)->where('status', GroupInvitation::STATUS_PENDING)->delete();
        UserPreCreate::where('email', $user->email)->delete();
        DB::table('ex_password_reset_tokens')->where('email', $user->email)->delete();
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
