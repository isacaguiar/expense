<?php

namespace Tests\Concerns;

use App\Models\Expense;
use App\Models\Group;
use App\Models\GroupCycleSnapshot;
use App\Models\GroupMemberResponsible;
use App\Models\Quota;
use App\Models\User;
use Carbon\Carbon;

/**
 * Cenário comum dos testes do adiantamento de parcela (feature 20261129-adiantamento-de-parcela). Quem usa
 * o trait usa também `DatabaseTransactions` e desfaz o relógio no `tearDown` (`Carbon::setTestNow()`).
 *
 * "Agora" é 19/08/2026 e o grupo fecha no fim do mês: agosto/2026 está aberto (`cyclesAgo` 0), setembro é o
 * ciclo futuro (`cyclesAgo` -1) e julho já está fechado por data (`cyclesAgo` 1).
 */
trait BuildsPrepaymentScenarios
{
    /**
     * Grupo com o credor, o devedor e um terceiro (membro que não participa da despesa); uma despesa
     * parcelada de R$ 100,00 por parcela, paga pelo credor e dividida entre ele e o devedor, com uma parcela
     * **paga** (R$ 100,00) em cada data de `$dates`, numeradas a partir de 1.
     *
     * @param  list<string>  $dates
     * @return array{0: Group, 1: User, 2: User, 3: User, 4: Expense, 5: Quota} grupo, credor, devedor, terceiro, despesa, primeira parcela
     */
    protected function prepaymentScenario(array $dates = ['2026-08-10'], bool $paid = true): array
    {
        Carbon::setTestNow('2026-08-19');

        [$creditor, $debtor, $other] = User::factory()->count(3)->create()->all();
        $group = Group::create(['name' => 'Casa', 'created_by' => $creditor->id]);
        $group->members()->attach([$creditor->id, $debtor->id, $other->id]);

        $expense = Expense::create([
            'create_date' => now(),
            'date_payment' => $dates[0],
            'description' => 'Despesa de teste',
            'expense_type' => count($dates) > 1 ? 'IN_INSTALLMENTS' : 'IN_CASH',
            'installments' => count($dates),
            'total_value' => 100 * count($dates),
            'group_id' => $group->id,
            'user_creator_id' => $creditor->id,
            'user_payer_id' => $creditor->id,
            'deleted' => false,
        ]);
        $expense->payers()->sync([$creditor->id, $debtor->id]);

        $first = null;
        foreach ($dates as $index => $date) {
            $quota = $expense->quotas()->create([
                'date_expected' => $date,
                'number' => $index + 1,
                'paid' => $paid,
                'value_quota' => 100,
            ]);
            $first ??= $quota;
        }

        return [$group, $creditor, $debtor, $other, $expense, $first];
    }

    /** `$responsible` passa a poder pagar por `$debtor` no grupo. */
    protected function linkResponsible(Group $group, User $debtor, User $responsible): void
    {
        GroupMemberResponsible::create([
            'group_id' => $group->id,
            'user_id' => $debtor->id,
            'responsible_user_id' => $responsible->id,
            'created_by' => $debtor->id,
        ]);
    }

    /** Fecha manualmente o ciclo que começa em `$start` (e termina em `$end`). */
    protected function closeCycleManually(Group $group, string $start, string $end): GroupCycleSnapshot
    {
        return GroupCycleSnapshot::create([
            'group_id' => $group->id,
            'cycle_start' => $start,
            'cycle_end' => $end,
            'totals' => ['total' => 0, 'paid' => 0, 'pending' => 0],
            'expenses' => [],
            'balances' => [],
            'closed_manually_at' => now(),
        ]);
    }
}
