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
 * Quem chama é só o `AccountLifecycleService::anonymize` (exclusão de conta, item 072), dentro da transação da
 * exclusão (guarda: `PersonalSpendingPurgerTest`). O hard delete é um gate humano (Constitution §5.2) e foi
 * aprovado para este caminho (D9-A). As tabelas também têm `ON DELETE CASCADE` no `user_id`, mas a linha do
 * usuário não é apagada (vira anonimizada); este serviço é o caminho explícito e contável, para a rotina de
 * exclusão relatar o que apagou. A desativação **não** o chama.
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
