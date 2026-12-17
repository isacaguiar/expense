<?php

namespace App\Services;

use App\Models\ExpenseClassification;
use App\Models\PersonalExpense;
use Illuminate\Support\Facades\DB;

/**
 * Apaga de vez os dados de "Meus gastos" de um usuário: os lançamentos privados (inclusive os excluídos
 * logicamente) e as classificações que ele deu a despesas de grupo (feature
 * 20261206-controle-de-gastos-pessoais, plan §3.4 e D7, TASK-717).
 *
 * Existe para a exclusão de conta (item 072) chamar. **Nada chama este serviço nesta feature**: nenhuma
 * rota, comando ou job. O hard delete é um gate humano (Constitution §5.2) e a decisão de quando e como
 * excluir a conta é do item 072. As tabelas também têm `ON DELETE CASCADE` no `user_id`, então a remoção do
 * usuário já as limparia; este serviço é o caminho explícito e contável, para a rotina de exclusão relatar o
 * que apagou.
 *
 * Só toca as duas tabelas e só as linhas do usuário informado: despesas, cotas, participantes e grupos
 * ficam intactos. É idempotente: a segunda chamada devolve zeros.
 */
class PersonalSpendingPurger
{
    /**
     * Conta o que `forUser` apagaria, **sem apagar** e sem abrir transação (feature 20261116-exclusao-de-conta,
     * plan C7): é o que o dry-run da exclusão de conta relata. As chaves são as mesmas de `forUser`, e as
     * linhas excluídas logicamente entram, como em `forUser`.
     *
     * @return array{personal_expenses: int, classifications: int}
     */
    public function countForUser(int $userId): array
    {
        return [
            'personal_expenses' => PersonalExpense::where('user_id', $userId)->count(),
            'classifications' => ExpenseClassification::where('user_id', $userId)->count(),
        ];
    }

    /**
     * @return array{personal_expenses: int, classifications: int}
     */
    public function forUser(int $userId): array
    {
        return DB::transaction(fn () => [
            'personal_expenses' => PersonalExpense::where('user_id', $userId)->delete(),
            'classifications' => ExpenseClassification::where('user_id', $userId)->delete(),
        ]);
    }
}
