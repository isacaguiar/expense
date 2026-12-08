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
            'deleted' => false,
        ];
    }
}
