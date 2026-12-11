<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Categoria que um usuário deu a uma despesa de grupo (feature 20261206-controle-de-gastos-pessoais, plan
 * §3.1, D5). É privada e por usuário: duas pessoas podem classificar a mesma despesa de formas diferentes,
 * e a despesa, o rateio e o grupo não mudam. Uma linha por (usuário, despesa); vale para todas as parcelas
 * e ocorrências da despesa.
 */
class ExpenseClassification extends Model
{
    protected $table = 'ex_expense_classifications';

    protected $fillable = [
        'user_id',
        'expense_id',
        'category',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'expense_id' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'expense_id');
    }
}
