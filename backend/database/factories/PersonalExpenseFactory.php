<?php

namespace Database\Factories;

use App\Models\PersonalExpense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Um lançamento privado válido: R$ 50,00, sem categoria, de um usuário novo.
 *
 * @extends Factory<PersonalExpense>
 */
class PersonalExpenseFactory extends Factory
{
    protected $model = PersonalExpense::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => fn () => User::factory()->create()->id,
            'description' => 'Lançamento de teste',
            'date' => '2026-12-05',
            'amount' => 50.00,
            'category' => null,
            'expense_type' => 'IN_CASH',
            'installments' => 1,
            'recurrence_ends_at' => null,
            'deleted' => false,
        ];
    }

    /** Parcelada em `$count` parcelas; `amount` é o total. */
    public function installments(int $count): static
    {
        return $this->state(fn () => ['expense_type' => 'IN_INSTALLMENTS', 'installments' => $count]);
    }

    /** Fixa: `amount` é o valor mensal. */
    public function fixed(): static
    {
        return $this->state(fn () => ['expense_type' => 'FIXED', 'installments' => 1]);
    }
}
