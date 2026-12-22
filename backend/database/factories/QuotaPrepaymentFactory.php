<?php

namespace Database\Factories;

use App\Models\Expense;
use App\Models\Group;
use App\Models\QuotaPrepayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Um adiantamento pendente e válido: grupo, credor, devedor, despesa de R$ 100,00 dividida entre os dois e
 * a parcela paga de agosto/2026. Sem argumentos cria a cadeia inteira; para controlar o cenário passe
 * `group_id`, `expense_id`, `quota_id`, `user_id` e `creditor_id` juntos.
 *
 * @extends Factory<QuotaPrepayment>
 */
class QuotaPrepaymentFactory extends Factory
{
    protected $model = QuotaPrepayment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'creditor_id' => fn () => User::factory()->create()->id,
            'user_id' => fn () => User::factory()->create()->id,
            'group_id' => function (array $attributes) {
                $group = Group::create(['name' => 'Casa', 'created_by' => $attributes['creditor_id']]);
                $group->members()->attach([$attributes['creditor_id'], $attributes['user_id']]);

                return $group->id;
            },
            'batch_id' => null,
            'expense_id' => function (array $attributes) {
                $expense = Expense::create([
                    'create_date' => now(),
                    'date_payment' => '2026-08-10',
                    'description' => 'Despesa de teste',
                    'expense_type' => 'IN_CASH',
                    'installments' => 1,
                    'total_value' => 100,
                    'group_id' => $attributes['group_id'],
                    'user_creator_id' => $attributes['creditor_id'],
                    'user_payer_id' => $attributes['creditor_id'],
                    'deleted' => false,
                ]);
                $expense->payers()->sync([$attributes['creditor_id'], $attributes['user_id']]);

                return $expense->id;
            },
            'quota_id' => fn (array $attributes) => Expense::findOrFail($attributes['expense_id'])
                ->quotas()
                ->create(['date_expected' => '2026-08-10', 'number' => 1, 'paid' => true, 'value_quota' => 100])
                ->id,
            'sent_by' => fn (array $attributes) => $attributes['user_id'],
            'cycle_start' => '2026-08-01',
            'amount' => 50,
            'proof_path' => 'comprovantes/0/prepayment.jpg',
            'note' => null,
            'sent_at' => now(),
            'accepted_at' => null,
            'refused_at' => null,
            'withdrawn_at' => null,
            'refusal_reason' => null,
        ];
    }

    public function accepted(): static
    {
        return $this->state(fn () => ['accepted_at' => now()]);
    }

    public function refused(?string $reason = null): static
    {
        return $this->state(fn () => ['refused_at' => now(), 'refusal_reason' => $reason]);
    }

    public function withdrawn(): static
    {
        return $this->state(fn () => ['withdrawn_at' => now()]);
    }

    /** Linha de uma quitação (lote): `$batchId` é o UUID compartilhado pelas linhas do lote. */
    public function inBatch(string $batchId): static
    {
        return $this->state(fn () => ['batch_id' => $batchId]);
    }
}
