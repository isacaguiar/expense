<?php

namespace App\Models;

use Database\Factories\PersonalExpenseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lançamento privado de "Meus gastos" (feature 20261206-controle-de-gastos-pessoais, plan §3.1): um gasto
 * do próprio usuário, sem grupo, credor nem acerto. Só o titular lê e altera (toda consulta filtra por
 * `user_id`). A exclusão pelo usuário é lógica (`deleted`); a remoção física só ocorre na exclusão de
 * conta, por `PersonalSpendingPurger`.
 */
class PersonalExpense extends Model
{
    use HasFactory;

    protected $table = 'ex_personal_expenses';

    protected $fillable = [
        'user_id',
        'description',
        'date',
        'amount',
        'category',
        'expense_type',
        'installments',
        'recurrence_ends_at',
        'deleted',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'date' => 'date',
        'amount' => 'decimal:2',
        'installments' => 'integer',
        'recurrence_ends_at' => 'date',
        'deleted' => 'boolean',
    ];

    protected static function newFactory(): PersonalExpenseFactory
    {
        return PersonalExpenseFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
